<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Models\Portfolio\DailyCheckin;
use App\Models\Portfolio\Habit;
use App\Models\Portfolio\HabitLog;
use App\Models\Portfolio\HealthMetric;
use App\Models\Portfolio\LifeGoal;
use App\Models\Task;
use App\Models\TaskProject;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Portfolio\DailyCockpitService;
use App\Services\Portfolio\SocShiftHealthAdvisor;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class TodayCockpitController extends Controller
{
    private function resolvePortfolioUserId(): int
    {
        $allowed = (array) config('portfolio.allowed_emails', []);
        $primaryEmail = ! empty($allowed) ? strtolower($allowed[0]) : null;
        if ($primaryEmail) {
            $owner = User::where('email', $primaryEmail)->first();
            if ($owner) {
                return $owner->id;
            }
        }

        return (int) (auth()->id() ?? 1);
    }

    private function ensureTablesExist(int $userId): void
    {
        if (! Schema::hasTable('portfolio_habits')) {
            Schema::create('portfolio_habits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('title', 160);
                $table->string('icon', 16)->default('✨');
                $table->string('category', 32)->default('personal');
                $table->unsignedSmallInteger('exp_reward')->default(15);
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->index(['user_id', 'is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('portfolio_habit_logs')) {
            Schema::create('portfolio_habit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('habit_id')->constrained('portfolio_habits')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->date('log_date');
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->unique(['habit_id', 'log_date']);
                $table->index(['user_id', 'log_date']);
            });
        }

        if (! Schema::hasTable('portfolio_daily_checkins')) {
            Schema::create('portfolio_daily_checkins', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('checkin_date');
                $table->unsignedTinyInteger('mood_score')->nullable();
                $table->unsignedTinyInteger('energy_score')->nullable();
                $table->json('context_tags')->nullable();
                $table->string('top_focus', 255)->nullable();
                $table->text('gratitude')->nullable();
                $table->text('on_your_mind')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'checkin_date']);
                $table->index(['user_id', 'checkin_date']);
            });
        }

        // Warm-start starter habits if user has never created any habit yet
        if (! Habit::query()->forUser($userId)->exists()) {
            foreach (DailyCockpitService::STARTER_HABITS as $starter) {
                Habit::create(array_merge($starter, [
                    'user_id'   => $userId,
                    'is_active' => true,
                ]));
            }
        }
    }

    public function index(): View
    {
        $userId = $this->resolvePortfolioUserId();
        $this->ensureTablesExist($userId);

        $now = Carbon::now(DailyCockpitService::TZ);
        $todayStr = $now->toDateString();
        $todayStart = $now->copy()->startOfDay();
        $weekStartStr = $now->copy()->subDays(6)->toDateString();

        // 1. Habits & today's completion map
        $habits = Habit::query()
            ->forUser($userId)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $todayHabitLogIds = HabitLog::query()
            ->forUser($userId)
            ->whereDate('log_date', $todayStr)
            ->pluck('habit_id')
            ->all();
        $todayHabitDoneMap = array_fill_keys($todayHabitLogIds, true);

        $habitsDoneCount = $habits->filter(fn (Habit $h) => isset($todayHabitDoneMap[$h->id]))->count();
        $habitsTotalCount = $habits->count();

        // 2. Tasks Today (open due today/overdue/in_progress/no-date + completed today)
        $tasks = collect();
        if (Schema::hasTable('tasks')) {
            $tasks = Task::query()
                ->with('project')
                ->where(function ($q) use ($userId) {
                    $q->where('user_id', $userId)->orWhere('assignee_id', $userId);
                })
                ->where(function ($q) use ($todayStr, $todayStart) {
                    $q->where(function ($open) use ($todayStr) {
                        $open->where('status', '!=', 'done')
                            ->where(function ($due) use ($todayStr) {
                                $due->whereDate('due_date', '<=', $todayStr)
                                    ->orWhere('status', 'in_progress')
                                    ->orWhereNull('due_date');
                            });
                    })->orWhere(function ($doneToday) use ($todayStart) {
                        $doneToday->where('status', 'done')
                            ->where('completed_at', '>=', $todayStart);
                    });
                })
                ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END ASC")
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC")
                ->orderBy('due_date')
                ->orderByDesc('id')
                ->limit(15)
                ->get();
        }
        $tasksDoneCount = $tasks->where('status', 'done')->count();
        $tasksTotalCount = $tasks->count();

        // 3. Daily Mood & Reflection Check-in
        $todayCheckin = DailyCheckin::query()
            ->forUser($userId)
            ->whereDate('checkin_date', $todayStr)
            ->first();

        // 4. 7-Day Mood & Habit Pulse
        $weekMoods = DailyCheckin::query()
            ->forUser($userId)
            ->whereDate('checkin_date', '>=', $weekStartStr)
            ->get(['checkin_date', 'mood_score'])
            ->mapWithKeys(fn (DailyCheckin $c) => [$c->checkin_date->toDateString() => $c->mood_score])
            ->all();

        $weekHabitCounts = HabitLog::query()
            ->forUser($userId)
            ->whereDate('log_date', '>=', $weekStartStr)
            ->get(['log_date'])
            ->groupBy(fn (HabitLog $l) => $l->log_date->toDateString())
            ->map->count()
            ->all();

        $sevenDayPulse = DailyCockpitService::buildSevenDayPulse(
            $weekMoods,
            $weekHabitCounts,
            $habitsTotalCount,
            $now
        );

        // 5. Player EXP / Level & Streak
        $player = DailyCockpitService::buildPlayerProfile($userId, $now);

        // 6. Health & SOC Shift Radar Context (best-effort, non-blocking)
        $calendarSummary = GoogleCalendarController::getShiftSummary();
        $todayShift = $calendarSummary['today_shift'] ?? null;
        $todayShifts = $calendarSummary['today_shifts'] ?? [];
        $tomorrowShift = $calendarSummary['tomorrow_shift'] ?? null;

        $latestHealth = null;
        $socEval = null;
        try {
            if (Schema::hasTable('portfolio_health_metrics')) {
                $latestHealth = HealthMetric::query()
                    ->forUser($userId)
                    ->orderByDesc('date')
                    ->first();
                $socEval = SocShiftHealthAdvisor::evaluateForUser($userId, $calendarSummary);
            }
        } catch (Throwable $e) {
            Log::warning('TodayCockpit health summary warning: ' . $e->getMessage());
        }

        // 7. Focus Life Goals (top 3 active)
        $focusGoals = collect();
        if (Schema::hasTable('portfolio_life_goals')) {
            $focusGoals = LifeGoal::query()
                ->forUser($userId)
                ->where('is_completed', false)
                ->orderBy('sort_order')
                ->orderByDesc('progress_percent')
                ->limit(3)
                ->get();
        }

        // Time-of-day greeting
        $hour = (int) $now->format('H');
        $greeting = match (true) {
            $hour < 5  => 'ดึกแล้วนะเพื่อน อย่าลืมเช็กเวลานอนด้วย',
            $hour < 12 => 'อรุณสวัสดิ์! พร้อมเปิดระบบลุยวันนี้แล้ว',
            $hour < 17 => 'บ่ายนี้โฟกัสต่อ อย่าให้หลุดจังหวะ',
            $hour < 21 => 'เย็นแล้ว มาเก็บงานค้างกับเช็กอินอารมณ์กัน',
            default    => 'ค่ำแล้ว สรุปวันนี้แล้วพักให้เต็มที่',
        };

        return view('portfolio.today', [
            'now'               => $now,
            'greeting'          => $greeting,
            'player'            => $player,
            'habits'            => $habits,
            'todayHabitDoneMap' => $todayHabitDoneMap,
            'habitsDoneCount'   => $habitsDoneCount,
            'habitsTotalCount'  => $habitsTotalCount,
            'tasks'             => $tasks,
            'tasksDoneCount'    => $tasksDoneCount,
            'tasksTotalCount'   => $tasksTotalCount,
            'todayCheckin'      => $todayCheckin,
            'sevenDayPulse'     => $sevenDayPulse,
            'todayShift'        => $todayShift,
            'todayShifts'       => $todayShifts,
            'tomorrowShift'     => $tomorrowShift,
            'calendarConnected' => (bool) ($calendarSummary['is_connected'] ?? false),
            'latestHealth'      => $latestHealth,
            'socEval'           => $socEval,
            'focusGoals'        => $focusGoals,
            'moodPresets'       => DailyCockpitService::MOODS,
            'contextTagPresets' => DailyCockpitService::CONTEXT_TAGS,
            'habitCategories'   => Habit::CATEGORIES,
        ]);
    }

    public function storeHabit(Request $request): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();
        $this->ensureTablesExist($userId);

        $data = $request->validate([
            'title'      => 'required|string|max:160',
            'icon'       => 'nullable|string|max:16',
            'category'   => 'nullable|string|in:' . implode(',', array_keys(Habit::CATEGORIES)),
            'exp_reward' => 'nullable|integer|min:5|max:100',
        ]);

        $maxOrder = (int) Habit::query()->forUser($userId)->max('sort_order');
        $habit = Habit::create([
            'user_id'    => $userId,
            'title'      => trim($data['title']),
            'icon'       => trim((string) ($data['icon'] ?? '')) ?: '✨',
            'category'   => $data['category'] ?? 'personal',
            'exp_reward' => (int) ($data['exp_reward'] ?? 15),
            'is_active'  => true,
            'sort_order' => $maxOrder + 1,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'     => true,
                'habit'  => $habit,
                'player' => DailyCockpitService::buildPlayerProfile($userId),
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', 'เพิ่มนิสัย "' . $habit->title . '" เรียบร้อยแล้ว');
    }

    public function toggleHabit(Request $request, Habit $habit): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();
        abort_unless((int) $habit->user_id === $userId, 403);

        $now = Carbon::now(DailyCockpitService::TZ);
        $todayStr = $now->toDateString();

        $existing = HabitLog::query()
            ->where('habit_id', $habit->id)
            ->whereDate('log_date', $todayStr)
            ->first();

        if ($existing) {
            $existing->delete();
            $completed = false;
        } else {
            HabitLog::create([
                'habit_id'     => $habit->id,
                'user_id'      => $userId,
                'log_date'     => $todayStr,
                'completed_at' => $now,
            ]);
            $completed = true;
        }

        $player = DailyCockpitService::buildPlayerProfile($userId, $now);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'        => true,
                'habit_id'  => $habit->id,
                'completed' => $completed,
                'player'    => $player,
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', $completed ? 'ติ๊กสำเร็จ +' . $habit->exp_reward . ' EXP!' : 'ยกเลิกการติ๊กนิสัยแล้ว');
    }

    public function destroyHabit(Request $request, Habit $habit): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();
        abort_unless((int) $habit->user_id === $userId, 403);

        $title = $habit->title;
        $habit->update(['is_active' => false]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'     => true,
                'player' => DailyCockpitService::buildPlayerProfile($userId),
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', 'ซ่อนนิสัย "' . $title . '" แล้ว (ประวัติ EXP เดิมยังอยู่ครบ)');
    }

    public function saveCheckin(Request $request): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();
        $this->ensureTablesExist($userId);

        $data = $request->validate([
            'mood_score'   => 'nullable|integer|min:1|max:5',
            'energy_score' => 'nullable|integer|min:1|max:5',
            'context_tags' => 'nullable|array|max:12',
            'context_tags.*' => 'string|max:40',
            'top_focus'    => 'nullable|string|max:255',
            'gratitude'    => 'nullable|string|max:1000',
            'on_your_mind' => 'nullable|string|max:1000',
        ]);

        $now = Carbon::now(DailyCockpitService::TZ);
        $todayStr = $now->toDateString();

        $checkin = DailyCheckin::query()
            ->forUser($userId)
            ->whereDate('checkin_date', $todayStr)
            ->first();

        $payload = [];
        foreach (['mood_score', 'energy_score', 'context_tags', 'top_focus', 'gratitude', 'on_your_mind'] as $field) {
            if ($request->exists($field)) {
                $val = $data[$field] ?? null;
                if (is_string($val)) {
                    $val = trim($val);
                    $val = $val === '' ? null : $val;
                }
                $payload[$field] = $val;
            }
        }

        if ($checkin) {
            $checkin->update($payload);
        } else {
            $checkin = DailyCheckin::create(array_merge([
                'user_id'      => $userId,
                'checkin_date' => $todayStr,
            ], $payload));
        }

        $player = DailyCockpitService::buildPlayerProfile($userId, $now);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'      => true,
                'checkin' => $checkin,
                'player'  => $player,
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', 'บันทึก Check-in วันนี้เรียบร้อยแล้ว (+' . DailyCockpitService::EXP_CHECKIN . ' EXP)');
    }

    public function storeTask(Request $request): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();

        $data = $request->validate([
            'title'    => 'required|string|max:200',
            'priority' => 'nullable|string|in:low,normal,high,urgent',
            'due_date' => 'nullable|date',
        ]);

        $workspaceId = WorkspaceMember::query()
            ->where('user_id', $userId)
            ->value('workspace_id');

        if (! $workspaceId) {
            $workspaceId = Workspace::query()->value('id');
        }

        if (! $workspaceId) {
            $workspace = Workspace::create([
                'name' => 'Personal OS',
                'slug' => 'personal-os-' . Str::lower(Str::random(6)),
            ]);
            $workspaceId = $workspace->id;
            WorkspaceMember::create([
                'workspace_id' => $workspaceId,
                'user_id'      => $userId,
                'role'         => 'owner',
                'joined_at'    => now(),
            ]);
        }

        $project = TaskProject::query()
            ->where('workspace_id', $workspaceId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if (! $project) {
            $project = TaskProject::create([
                'workspace_id' => $workspaceId,
                'user_id'      => $userId,
                'name'         => 'Personal Today',
                'color'        => 'brand',
                'sort_order'   => 0,
            ]);
        }

        $todayStr = Carbon::now(DailyCockpitService::TZ)->toDateString();
        $task = Task::create([
            'task_project_id' => $project->id,
            'workspace_id'    => $workspaceId,
            'user_id'         => $userId,
            'assignee_id'     => $userId,
            'title'           => trim($data['title']),
            'status'          => 'todo',
            'priority'        => $data['priority'] ?? 'normal',
            'due_date'        => $data['due_date'] ?? $todayStr,
            'sort_order'      => 0,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'     => true,
                'task'   => $task->load('project'),
                'player' => DailyCockpitService::buildPlayerProfile($userId),
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', 'เพิ่มงาน "' . $task->title . '" เข้าคิววันนี้แล้ว');
    }

    public function toggleTask(Request $request, Task $task): RedirectResponse|JsonResponse
    {
        $userId = $this->resolvePortfolioUserId();
        $owner = User::find($userId);

        $canAccess = (int) $task->user_id === $userId
            || (int) $task->assignee_id === $userId
            || ($owner && $task->canBeAccessedBy($owner));

        abort_unless($canAccess, 403);

        $now = Carbon::now(DailyCockpitService::TZ);
        if ($task->status === 'done') {
            $task->update([
                'status'       => 'todo',
                'completed_at' => null,
            ]);
            $completed = false;
        } else {
            $task->update([
                'status'       => 'done',
                'completed_at' => $now,
            ]);
            $completed = true;
        }

        $player = DailyCockpitService::buildPlayerProfile($userId, $now);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'        => true,
                'task_id'   => $task->id,
                'completed' => $completed,
                'player'    => $player,
            ]);
        }

        return redirect()->route('portfolio.today.index')
            ->with('status', $completed ? 'ปิดจ็อบสำเร็จ +' . DailyCockpitService::EXP_TASK_DONE . ' EXP!' : 'เปิดงานกลับมาทำต่อแล้ว');
    }
}
