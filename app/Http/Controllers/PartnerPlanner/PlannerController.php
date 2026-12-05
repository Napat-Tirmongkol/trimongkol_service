<?php

namespace App\Http\Controllers\PartnerPlanner;

use App\Http\Controllers\Controller;
use App\Models\PartnerPlanner\PlannerDailyLog;
use App\Models\PartnerPlanner\PlannerExpense;
use App\Models\PartnerPlanner\PlannerHabit;
use App\Models\PartnerPlanner\PlannerHabitLog;
use App\Models\PartnerPlanner\PlannerItem;
use App\Models\PartnerPlanner\PlannerProfile;
use App\Models\Portfolio\CoupleItem;
use App\Services\PartnerPlanner\CoupleScheduleMatcher;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PlannerController extends Controller
{
    private const TZ = 'Asia/Bangkok';

    private function profile(Request $request): PlannerProfile
    {
        $cached = $request->attributes->get('partner_planner_profile');

        return $cached instanceof PlannerProfile
            ? $cached
            : PlannerProfile::resolveOrCreateForOwner();
    }

    public function index(Request $request, CoupleScheduleMatcher $matcher): View
    {
        $profile = $this->profile($request);
        $now = Carbon::now(self::TZ);

        $dateParam = (string) $request->query('date', $now->toDateString());
        try {
            $selectedDate = Carbon::parse($dateParam, self::TZ)->startOfDay();
        } catch (\Throwable) {
            $selectedDate = $now->copy()->startOfDay();
        }
        $dateStr = $selectedDate->toDateString();

        $monthParam = (string) $request->query('month', $selectedDate->format('Y-m'));
        try {
            $activeMonth = Carbon::createFromFormat('Y-m', $monthParam, self::TZ)->startOfMonth();
        } catch (\Throwable) {
            $activeMonth = $selectedDate->copy()->startOfMonth();
        }

        $activeTab = (string) $request->query('tab', 'today');
        if (! in_array($activeTab, ['today', 'calendar', 'wellness', 'money', 'settings'], true)) {
            $activeTab = 'today';
        }

        // Day items
        $dayItems = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->whereDate('plan_date', $dateStr)
            ->orderBy('is_done')
            ->orderByRaw('CASE WHEN start_time IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_time')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $topPriorities = $dayItems->where('is_top_priority', true)->values();
        $timeBlocks = $dayItems->filter(fn (PlannerItem $i) => $i->start_time !== null || $i->item_type === 'timeblock')->values();
        $todos = $dayItems->filter(fn (PlannerItem $i) => $i->start_time === null && $i->item_type !== 'timeblock')->values();

        // Backlog (undated todos)
        $backlogTodos = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->whereNull('plan_date')
            ->where('is_done', false)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        // Month calendar items (including week around selectedDate if month boundary crosses)
        $calStart = $activeMonth->copy()->startOfWeek(Carbon::SUNDAY);
        $calEnd = $activeMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $weekStart = $selectedDate->copy()->startOfWeek(Carbon::SUNDAY);
        $weekEnd = $selectedDate->copy()->endOfWeek(Carbon::SATURDAY);

        $rangeStart = $calStart->lt($weekStart) ? $calStart : $weekStart;
        $rangeEnd = $calEnd->gt($weekEnd) ? $calEnd : $weekEnd;

        $calendarItems = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->whereBetween('plan_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()])
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PlannerItem $i) => $i->plan_date?->toDateString());

        // Upcoming appointments & reminders from today forward (14 days)
        $upcomingAppointments = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->whereIn('item_type', ['appointment', 'reminder'])
            ->whereDate('plan_date', '>=', $now->toDateString())
            ->whereDate('plan_date', '<=', $now->copy()->addDays(14)->toDateString())
            ->where('is_done', false)
            ->orderBy('plan_date')
            ->orderBy('start_time')
            ->get();

        // Habits & 7-day completion matrix ending at selectedDate
        $habitDays = [];
        for ($d = 6; $d >= 0; $d--) {
            $habitDays[] = $selectedDate->copy()->subDays($d);
        }
        $habits = PlannerHabit::query()
            ->where('profile_id', $profile->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $habitLogsMap = [];
        if ($habits->isNotEmpty()) {
            $logs = PlannerHabitLog::query()
                ->whereIn('habit_id', $habits->pluck('id'))
                ->whereBetween('log_date', [$habitDays[0]->toDateString(), $selectedDate->toDateString()])
                ->where('completed', true)
                ->get();
            foreach ($logs as $log) {
                $habitLogsMap[$log->habit_id][$log->log_date->toDateString()] = true;
            }
        }

        // Daily log (mood, water, diary, sleep, period)
        $dailyLog = PlannerDailyLog::query()
            ->where('profile_id', $profile->id)
            ->whereDate('log_date', $dateStr)
            ->first();

        $monthDailyLogs = PlannerDailyLog::query()
            ->where('profile_id', $profile->id)
            ->whereBetween('log_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()])
            ->get()
            ->keyBy(fn (PlannerDailyLog $l) => $l->log_date->toDateString());

        $recentDiaryLogs = PlannerDailyLog::query()
            ->where('profile_id', $profile->id)
            ->where(function ($q) {
                $q->whereNotNull('diary_text')
                    ->orWhereNotNull('gratitude_text')
                    ->orWhereNotNull('mood');
            })
            ->orderByDesc('log_date')
            ->limit(10)
            ->get();

        $cycleSummary = $profile->cycleSummary($selectedDate);

        // Personal Expenses for activeMonth
        $monthExpenses = PlannerExpense::query()
            ->where('profile_id', $profile->id)
            ->whereBetween('entry_date', [$activeMonth->toDateString(), $activeMonth->copy()->endOfMonth()->toDateString()])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();

        $totalIncome = (float) $monthExpenses->where('type', 'income')->sum('amount');
        $totalExpense = (float) $monthExpenses->where('type', 'expense')->sum('amount');
        $expenseByCategory = $monthExpenses->where('type', 'expense')
            ->groupBy('category')
            ->map(fn ($rows, $cat) => [
                'category' => $cat,
                'meta' => PlannerExpense::EXPENSE_CATEGORIES[$cat] ?? PlannerExpense::EXPENSE_CATEGORIES['other'],
                'total' => (float) $rows->sum('amount'),
                'count' => $rows->count(),
            ])
            ->sortByDesc('total')
            ->values();

        // Couple Schedule Match (Folk's SOC shifts + upcoming Couple Space dates)
        $coupleMatch = $profile->share_folk_shifts
            ? $matcher->buildMatchWindow($profile, $selectedDate, 7)
            : null;

        $coupleUpcoming = collect();
        if ($profile->share_folk_shifts && Schema::hasTable('portfolio_couple_items')) {
            $coupleUpcoming = CoupleItem::forUser($profile->user_id)
                ->where('is_done', false)
                ->whereNotNull('target_date')
                ->whereDate('target_date', '>=', $now->toDateString())
                ->orderBy('target_date')
                ->limit(5)
                ->get();
        }

        // Today's reminders for browser notification scheduler
        $todayReminders = $dayItems->filter(function (PlannerItem $item) {
            return ! $item->is_done && $item->start_time !== null && ($item->reminder_minutes !== null || $item->item_type === 'reminder' || $item->item_type === 'appointment');
        })->map(fn (PlannerItem $item) => [
            'id' => $item->id,
            'title' => $item->title,
            'date' => $item->plan_date?->toDateString(),
            'start_time' => $item->start_time,
            'reminder_minutes' => $item->reminder_minutes ?? 15,
            'location' => $item->location,
        ])->values();

        return view('partner-planner.index', compact(
            'profile',
            'now',
            'selectedDate',
            'dateStr',
            'activeMonth',
            'activeTab',
            'dayItems',
            'topPriorities',
            'timeBlocks',
            'todos',
            'backlogTodos',
            'calStart',
            'calEnd',
            'weekStart',
            'weekEnd',
            'calendarItems',
            'upcomingAppointments',
            'habitDays',
            'habits',
            'habitLogsMap',
            'dailyLog',
            'monthDailyLogs',
            'recentDiaryLogs',
            'cycleSummary',
            'monthExpenses',
            'totalIncome',
            'totalExpense',
            'expenseByCategory',
            'coupleMatch',
            'coupleUpcoming',
            'todayReminders'
        ));
    }

    public function storeItem(Request $request): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'plan_date' => ['nullable', 'date'],
            'item_type' => ['required', 'in:todo,timeblock,appointment,reminder'],
            'title' => ['required', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'in:personal,work,selfcare,health,errand,date'],
            'color_tag' => ['nullable', 'in:rose,lavender,mint,peach,sky,lemon'],
            'start_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'location' => ['nullable', 'string', 'max:180'],
            'is_top_priority' => ['nullable', 'boolean'],
            'share_with_folk' => ['nullable', 'boolean'],
            'reminder_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'redirect_tab' => ['nullable', 'string'],
        ]);

        $planDate = $data['plan_date'] ?? Carbon::now(self::TZ)->toDateString();
        $isPriority = $request->boolean('is_top_priority');

        if ($isPriority && $planDate) {
            $currentCount = PlannerItem::where('profile_id', $profile->id)
                ->whereDate('plan_date', $planDate)
                ->where('is_top_priority', true)
                ->count();
            if ($currentCount >= 3) {
                $msg = 'Top 3 Priorities วันนี้ครบ 3 ข้อแล้วนะ ลองติ๊กอันเดิมออกก่อนค่อยเลือกใหม่ 💕';
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }

                return back()->with('error', $msg);
            }
        }

        if (! empty($data['start_time']) && ! empty($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            $msg = 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้นนะ';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $item = PlannerItem::create([
            'profile_id' => $profile->id,
            'plan_date' => $planDate,
            'item_type' => $data['item_type'],
            'title' => trim($data['title']),
            'notes' => $data['notes'] ?? null,
            'category' => $data['category'] ?? 'personal',
            'color_tag' => $data['color_tag'] ?? 'rose',
            'start_time' => $data['start_time'] ?: null,
            'end_time' => $data['end_time'] ?: null,
            'location' => $data['location'] ?? null,
            'is_top_priority' => $isPriority,
            'priority_rank' => $isPriority ? (PlannerItem::where('profile_id', $profile->id)->whereDate('plan_date', $planDate)->where('is_top_priority', true)->count() + 1) : null,
            'share_with_folk' => $request->boolean('share_with_folk'),
            'reminder_minutes' => $data['reminder_minutes'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'item' => $item, 'message' => 'เพิ่มลงแพลนเนอร์เรียบร้อย ✨']);
        }

        return redirect()->route('partner-planner.index', [
            'date' => $planDate,
            'tab' => $data['redirect_tab'] ?? 'today',
        ])->with('status', 'เพิ่มลงแพลนเนอร์เรียบร้อย ✨');
    }

    public function updateItem(Request $request, PlannerItem $item): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($item->profile_id, $profile->id);

        $data = $request->validate([
            'plan_date' => ['nullable', 'date'],
            'item_type' => ['required', 'in:todo,timeblock,appointment,reminder'],
            'title' => ['required', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'in:personal,work,selfcare,health,errand,date'],
            'color_tag' => ['nullable', 'in:rose,lavender,mint,peach,sky,lemon'],
            'start_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'location' => ['nullable', 'string', 'max:180'],
            'is_top_priority' => ['nullable', 'boolean'],
            'share_with_folk' => ['nullable', 'boolean'],
            'reminder_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'redirect_tab' => ['nullable', 'string'],
        ]);

        if (! empty($data['start_time']) && ! empty($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            return back()->with('error', 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้นนะ');
        }

        $planDate = $data['plan_date'] ?? $item->plan_date?->toDateString() ?? Carbon::now(self::TZ)->toDateString();
        $isPriority = $request->boolean('is_top_priority');

        if ($isPriority && ! $item->is_top_priority) {
            $count = PlannerItem::where('profile_id', $profile->id)
                ->whereDate('plan_date', $planDate)
                ->where('is_top_priority', true)
                ->count();
            if ($count >= 3) {
                return back()->with('error', 'Top 3 Priorities วันนี้ครบ 3 ข้อแล้วนะ 💕');
            }
        }

        $item->update([
            'plan_date' => $planDate,
            'item_type' => $data['item_type'],
            'title' => trim($data['title']),
            'notes' => $data['notes'] ?? null,
            'category' => $data['category'] ?? $item->category,
            'color_tag' => $data['color_tag'] ?? $item->color_tag,
            'start_time' => $data['start_time'] ?: null,
            'end_time' => $data['end_time'] ?: null,
            'location' => $data['location'] ?? null,
            'is_top_priority' => $isPriority,
            'share_with_folk' => $request->boolean('share_with_folk'),
            'reminder_minutes' => $data['reminder_minutes'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'item' => $item]);
        }

        return redirect()->route('partner-planner.index', [
            'date' => $planDate,
            'tab' => $data['redirect_tab'] ?? 'today',
        ])->with('status', 'อัปเดตรายการเรียบร้อย 💕');
    }

    public function toggleItem(Request $request, PlannerItem $item): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($item->profile_id, $profile->id);

        if ($request->input('field') === 'share_with_folk') {
            $item->share_with_folk = ! $item->share_with_folk;
            $item->save();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'share_with_folk' => $item->share_with_folk,
                    'message' => $item->share_with_folk ? 'แชร์ให้โฟล์คเห็นแล้ว 💕' : 'ตั้งเป็นส่วนตัวแล้ว 🔒',
                ]);
            }

            return back()->with('status', $item->share_with_folk ? 'แชร์ให้โฟล์คเห็นแล้ว 💕' : 'ตั้งเป็นส่วนตัวแล้ว 🔒');
        }

        $done = ! $item->is_done;
        $item->is_done = $done;
        $item->done_at = $done ? Carbon::now(self::TZ) : null;
        $item->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_done' => $item->is_done,
                'message' => $done ? 'เก่งมาก! ทำเสร็จแล้ว 1 อย่าง 🎉' : 'ย้ายกลับมาทำต่อนะ',
            ]);
        }

        return back()->with('status', $done ? 'เก่งมาก! ทำเสร็จแล้ว 1 อย่าง 🎉' : 'ย้ายกลับมาทำต่อนะ');
    }

    public function destroyItem(Request $request, PlannerItem $item): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($item->profile_id, $profile->id);

        $item->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'ลบรายการแล้ว']);
        }

        return back()->with('status', 'ลบรายการแล้ว');
    }

    public function storeHabit(Request $request): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:16'],
            'color_tag' => ['nullable', 'in:rose,lavender,mint,peach,sky,lemon'],
            'target_days_per_week' => ['nullable', 'integer', 'min:1', 'max:7'],
        ]);

        $habit = PlannerHabit::create([
            'profile_id' => $profile->id,
            'title' => trim($data['title']),
            'icon' => $data['icon'] ?: '✨',
            'color_tag' => $data['color_tag'] ?? 'lavender',
            'target_days_per_week' => $data['target_days_per_week'] ?? 7,
            'is_active' => true,
            'sort_order' => (int) $profile->habits()->max('sort_order') + 1,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'habit' => $habit]);
        }

        return redirect()->route('partner-planner.index', ['tab' => 'wellness'])
            ->with('status', 'เพิ่ม Habit ใหม่แล้ว ✨');
    }

    public function toggleHabit(Request $request, PlannerHabit $habit): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($habit->profile_id, $profile->id);

        $data = $request->validate([
            'log_date' => ['required', 'date'],
        ]);
        $date = Carbon::parse($data['log_date'], self::TZ)->toDateString();

        $existing = PlannerHabitLog::where('habit_id', $habit->id)
            ->whereDate('log_date', $date)
            ->first();

        if ($existing) {
            $existing->completed = ! $existing->completed;
            $existing->save();
            $completed = $existing->completed;
        } else {
            PlannerHabitLog::create([
                'habit_id' => $habit->id,
                'log_date' => $date,
                'completed' => true,
            ]);
            $completed = true;
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'completed' => $completed,
                'message' => $completed ? "{$habit->icon} เช็กอินเรียบร้อย!" : 'ยกเลิกเช็กอินแล้ว',
            ]);
        }

        return back()->with('status', $completed ? "{$habit->icon} เช็กอินเรียบร้อย!" : 'ยกเลิกเช็กอินแล้ว');
    }

    public function destroyHabit(Request $request, PlannerHabit $habit): RedirectResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($habit->profile_id, $profile->id);

        $habit->delete();

        return redirect()->route('partner-planner.index', ['tab' => 'wellness'])
            ->with('status', 'ลบ Habit แล้ว');
    }

    public function saveDailyLog(Request $request): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'log_date' => ['required', 'date'],
            'mood' => ['nullable', 'in:happy,loved,calm,energetic,tired,anxious,sad'],
            'energy_level' => ['nullable', 'integer', 'min:1', 'max:5'],
            'water_ml' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'sleep_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'diary_text' => ['nullable', 'string', 'max:5000'],
            'gratitude_text' => ['nullable', 'string', 'max:255'],
            'period_flow' => ['nullable', 'in:none,spotting,light,medium,heavy'],
            'symptoms' => ['nullable', 'array'],
            'symptoms.*' => ['string', 'max:40'],
            'mark_period_start' => ['nullable', 'boolean'],
            'redirect_tab' => ['nullable', 'string'],
        ]);

        $date = Carbon::parse($data['log_date'], self::TZ)->toDateString();

        $log = PlannerDailyLog::firstOrNew([
            'profile_id' => $profile->id,
            'log_date' => $date,
        ]);

        foreach (['mood', 'energy_level', 'sleep_hours', 'diary_text', 'gratitude_text', 'period_flow'] as $field) {
            if ($request->exists($field)) {
                $log->{$field} = $data[$field] ?? null;
            }
        }
        if ($request->exists('water_ml')) {
            $log->water_ml = (int) ($data['water_ml'] ?? 0);
        }
        if ($request->exists('symptoms')) {
            $log->symptoms = array_values($data['symptoms'] ?? []);
        } elseif ($request->boolean('symptoms_submitted')) {
            $log->symptoms = [];
        }

        $log->save();

        // Update last_period_start when explicitly requested or when starting a new period
        $flow = $data['period_flow'] ?? null;
        if ($request->boolean('mark_period_start')) {
            $profile->last_period_start = $date;
            $profile->save();
        } elseif ($flow && $flow !== 'none') {
            $prevDay = Carbon::parse($date, self::TZ)->subDay()->toDateString();
            $prevHadFlow = PlannerDailyLog::where('profile_id', $profile->id)
                ->whereDate('log_date', $prevDay)
                ->whereIn('period_flow', ['spotting', 'light', 'medium', 'heavy'])
                ->exists();
            if (! $prevHadFlow && (! $profile->last_period_start || $date > $profile->last_period_start->toDateString())) {
                $profile->last_period_start = $date;
                $profile->save();
            }
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'log' => $log, 'message' => 'บันทึกเรียบร้อย 🌸']);
        }

        return redirect()->route('partner-planner.index', [
            'date' => $date,
            'tab' => $data['redirect_tab'] ?? 'wellness',
        ])->with('status', 'บันทึกประจำวันเรียบร้อย 🌸');
    }

    public function adjustWater(Request $request): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'log_date' => ['required', 'date'],
            'delta_ml' => ['required', 'integer', 'min:-2000', 'max:2000'],
        ]);

        $date = Carbon::parse($data['log_date'], self::TZ)->toDateString();
        $log = PlannerDailyLog::firstOrCreate(
            ['profile_id' => $profile->id, 'log_date' => $date],
            ['water_ml' => 0]
        );

        $log->water_ml = max(0, min(8000, (int) $log->water_ml + (int) $data['delta_ml']));
        $log->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'water_ml' => $log->water_ml,
                'goal_ml' => $profile->water_goal_ml,
                'message' => "ดื่มน้ำสะสม {$log->water_ml} ml 💧",
            ]);
        }

        return back()->with('status', "ดื่มน้ำสะสม {$log->water_ml} ml 💧");
    }

    public function storeExpense(Request $request): RedirectResponse|JsonResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'type' => ['required', 'in:expense,income'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'category' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $allowedCats = $data['type'] === 'income'
            ? array_keys(PlannerExpense::INCOME_CATEGORIES)
            : array_keys(PlannerExpense::EXPENSE_CATEGORIES);
        $category = in_array($data['category'], $allowedCats, true) ? $data['category'] : 'other';

        $entryDate = Carbon::parse($data['entry_date'], self::TZ)->toDateString();

        $expense = PlannerExpense::create([
            'profile_id' => $profile->id,
            'entry_date' => $entryDate,
            'type' => $data['type'],
            'amount' => round((float) $data['amount'], 2),
            'category' => $category,
            'title' => trim($data['title']),
            'note' => $data['note'] ?? null,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'expense' => $expense]);
        }

        return redirect()->route('partner-planner.index', [
            'date' => $entryDate,
            'month' => substr($entryDate, 0, 7),
            'tab' => 'money',
        ])->with('status', $data['type'] === 'income' ? 'บันทึกรายรับแล้ว ✨' : 'บันทึกรายจ่ายแล้ว 🧋');
    }

    public function destroyExpense(Request $request, PlannerExpense $expense): RedirectResponse
    {
        $profile = $this->profile($request);
        $this->authorizeProfile($expense->profile_id, $profile->id);

        $month = $expense->entry_date->format('Y-m');
        $expense->delete();

        return redirect()->route('partner-planner.index', [
            'month' => $month,
            'tab' => 'money',
        ])->with('status', 'ลบรายการแล้ว');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validate([
            'partner_name' => ['required', 'string', 'max:80'],
            'planner_title' => ['required', 'string', 'max:120'],
            'theme_preset' => ['required', 'in:blossom,lavender,matcha,peach'],
            'water_goal_ml' => ['required', 'integer', 'min:500', 'max:6000'],
            'monthly_budget_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'cycle_length_days' => ['required', 'integer', 'min:20', 'max:45'],
            'period_length_days' => ['required', 'integer', 'min:2', 'max:10'],
            'last_period_start' => ['nullable', 'date'],
            'new_pin' => ['nullable', 'string', 'min:4', 'max:16'],
        ]);

        $profile->partner_name = trim($data['partner_name']);
        $profile->planner_title = trim($data['planner_title']);
        $profile->theme_preset = $data['theme_preset'];
        $profile->water_goal_ml = (int) $data['water_goal_ml'];
        $profile->monthly_budget_limit = $data['monthly_budget_limit'] !== null && $data['monthly_budget_limit'] !== ''
            ? round((float) $data['monthly_budget_limit'], 2)
            : null;
        $profile->cycle_length_days = (int) $data['cycle_length_days'];
        $profile->period_length_days = (int) $data['period_length_days'];
        $profile->last_period_start = $data['last_period_start'] ?: null;
        $profile->share_folk_shifts = $request->boolean('share_folk_shifts');
        $profile->share_cycle_care_hint = $request->boolean('share_cycle_care_hint');

        if (! empty($data['new_pin'])) {
            $profile->pin_hash = Hash::make(trim($data['new_pin']));
            $profile->auth_version = (int) $profile->auth_version + 1;
            $request->session()->put('partner_planner_auth_version', $profile->auth_version);
        }

        $profile->save();

        return redirect()->route('partner-planner.index', ['tab' => 'settings'])
            ->with('status', 'บันทึกการตั้งค่าเรียบร้อย 🌸');
    }

    public function manifest(): Response
    {
        $profile = Schema::hasTable('partner_planner_profiles')
            ? PlannerProfile::resolveOrCreateForOwner()
            : null;

        $theme = $profile ? $profile->themeTokens() : PlannerProfile::THEMES['blossom'];
        $name = $profile ? $profile->planner_title : 'My Sweet Daily Planner';

        $payload = [
            'name' => $name,
            'short_name' => 'Planner',
            'description' => 'แพลนเนอร์ประจำวัน นัดหมาย สุขภาพ และรายจ่ายส่วนตัว',
            'start_url' => '/daily-planner',
            'scope' => '/daily-planner',
            'display' => 'standalone',
            'background_color' => $theme['bg'],
            'theme_color' => $theme['accent'],
            'orientation' => 'portrait-primary',
            'icons' => [
                [
                    'src' => '/planner-icon-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
                [
                    'src' => '/planner-icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ],
        ];

        return response(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 200, [
            'Content-Type' => 'application/manifest+json',
        ]);
    }

    public function serviceWorker(): Response
    {
        $js = <<<'JS'
const PLANNER_CACHE = 'partner-planner-v1';
const STATIC_ASSETS = [
  '/daily-planner/manifest.webmanifest',
  '/planner-icon-192.png',
  '/planner-icon-512.png',
  '/planner-apple-touch-icon.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(PLANNER_CACHE).then((cache) => cache.addAll(STATIC_ASSETS)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys.filter((k) => k.startsWith('partner-planner-') && k !== PLANNER_CACHE).map((k) => caches.delete(k))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.pathname.match(/planner-.*\.png$|manifest\.webmanifest$/)) {
    event.respondWith(
      caches.match(event.request).then((cached) => cached || fetch(event.request).then((res) => {
        if (res.status === 200) {
          const clone = res.clone();
          caches.open(PLANNER_CACHE).then((c) => c.put(event.request, clone));
        }
        return res;
      }))
    );
    return;
  }
  event.respondWith(fetch(event.request).catch(() => caches.match(event.request)));
});
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);
    }

    private function authorizeProfile(int $itemProfileId, int $activeProfileId): void
    {
        abort_unless($itemProfileId === $activeProfileId, 403);
    }
}
