<?php

namespace App\Services\Portfolio;

use App\Models\Portfolio\DailyCheckin;
use App\Models\Portfolio\Habit;
use App\Models\Portfolio\HabitLog;
use App\Models\Portfolio\LifeGoal;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class DailyCockpitService
{
    public const TZ = 'Asia/Bangkok';
    public const EXP_PER_LEVEL = 200;
    public const EXP_CHECKIN = 20;
    public const EXP_TASK_DONE = 25;
    public const EXP_GOAL_DONE = 100;

    /** Preset mood scale (1 = lowest, 5 = peak). */
    public const MOODS = [
        1 => ['emoji' => '😫', 'label' => 'หมดแรง',    'color' => 'rose'],
        2 => ['emoji' => '😕', 'label' => 'หน่วงๆ',    'color' => 'amber'],
        3 => ['emoji' => '😐', 'label' => 'เฉยๆ',      'color' => 'slate'],
        4 => ['emoji' => '🙂', 'label' => 'ดีมาก',     'color' => 'sky'],
        5 => ['emoji' => '🤩', 'label' => 'พีคสุด!',   'color' => 'emerald'],
    ];

    /** Preset "What happened" context tags inspired by Pheel OS + Folk's lifestyle. */
    public const CONTEXT_TAGS = [
        'งานสำเร็จ'   => '✅',
        'ออกกำลังกาย' => '🏋️',
        'นอนดี'       => '😴',
        'สมาธิ'       => '🧘',
        'เรียนรู้'     => '📚',
        'พักผ่อน'     => '☕',
        'เงินออม'     => '💰',
        'ขี่มอไซค์'    => '🏍️',
        'เวร SOC'     => '🛡️',
    ];

    /** Starter habits seeded once when a user opens Today Cockpit with zero habits. */
    public const STARTER_HABITS = [
        ['title' => 'ดื่มน้ำครบ 2 ลิตร',              'icon' => '💧', 'category' => 'health',   'exp_reward' => 15, 'sort_order' => 1],
        ['title' => 'ขยับร่างกาย / ยืดเหยียด 15 นาที', 'icon' => '🏃', 'category' => 'health',   'exp_reward' => 20, 'sort_order' => 2],
        ['title' => 'เรียนรู้ / อ่านสรุป 15 นาที',      'icon' => '📚', 'category' => 'learning', 'exp_reward' => 20, 'sort_order' => 3],
        ['title' => 'จดรายรับ-รายจ่ายวันนี้',           'icon' => '💰', 'category' => 'finance',  'exp_reward' => 15, 'sort_order' => 4],
    ];

    /**
     * Pure EXP → Level progress math.
     *
     * @return array{level: int, total_exp: int, current_exp: int, next_level_exp: int, progress_percent: int, title: string}
     */
    public static function calculateLevelProgress(int $totalExp): array
    {
        $safeExp = max(0, $totalExp);
        $level = (int) floor($safeExp / self::EXP_PER_LEVEL) + 1;
        $currentExp = $safeExp % self::EXP_PER_LEVEL;
        $progressPercent = (int) round(($currentExp / self::EXP_PER_LEVEL) * 100);

        $title = match (true) {
            $level >= 50 => 'Mythic Architect',
            $level >= 30 => 'Grand Commander',
            $level >= 20 => 'System Architect',
            $level >= 10 => 'Shadow Tactician',
            $level >= 5  => 'Field Operator',
            default      => 'Awakened Builder',
        };

        return [
            'level'            => $level,
            'total_exp'        => $safeExp,
            'current_exp'      => $currentExp,
            'next_level_exp'   => self::EXP_PER_LEVEL,
            'progress_percent' => $progressPercent,
            'title'            => $title,
        ];
    }

    /**
     * Pure streak calculation from a list of YYYY-MM-DD date strings.
     * Counts consecutive days ending on today (or yesterday if today hasn't been logged yet).
     *
     * @param list<string> $dates
     */
    public static function calculateStreak(array $dates, ?Carbon $today = null): int
    {
        if (empty($dates)) {
            return 0;
        }

        $today = ($today ? $today->copy() : Carbon::now(self::TZ))->startOfDay();
        $dateSet = array_fill_keys(array_unique($dates), true);

        $cursor = $today->copy();
        if (! isset($dateSet[$cursor->toDateString()])) {
            $cursor->subDay();
            if (! isset($dateSet[$cursor->toDateString()])) {
                return 0;
            }
        }

        $streak = 0;
        while (isset($dateSet[$cursor->toDateString()])) {
            $streak++;
            $cursor->subDay();
        }

        return $streak;
    }

    /**
     * Build a 7-day strip combining Mood Check-ins and Habit completion counts.
     *
     * @param array<string, int|null> $moodByDate  date => mood_score
     * @param array<string, int>      $habitCounts date => completed habits count
     * @return list<array{date: string, label: string, short_day: string, is_today: bool, mood: ?int, mood_emoji: string, mood_color: string, habits_done: int, habits_total: int, habit_pct: int}>
     */
    public static function buildSevenDayPulse(
        array $moodByDate,
        array $habitCounts,
        int $activeHabitCount,
        ?Carbon $today = null
    ): array {
        $today = ($today ? $today->copy() : Carbon::now(self::TZ))->startOfDay();
        $thaiDays = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
        $pulse = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $key = $day->toDateString();
            $mood = $moodByDate[$key] ?? null;
            $moodMeta = ($mood !== null && isset(self::MOODS[$mood])) ? self::MOODS[$mood] : null;
            $done = (int) ($habitCounts[$key] ?? 0);
            $pct = $activeHabitCount > 0 ? (int) min(100, round(($done / $activeHabitCount) * 100)) : 0;

            $pulse[] = [
                'date'         => $key,
                'label'        => $day->format('d/m'),
                'short_day'    => $thaiDays[$day->dayOfWeek],
                'is_today'     => $i === 0,
                'mood'         => $mood,
                'mood_emoji'   => $moodMeta['emoji'] ?? '·',
                'mood_color'   => $moodMeta['color'] ?? 'slate',
                'habits_done'  => $done,
                'habits_total' => $activeHabitCount,
                'habit_pct'    => $pct,
            ];
        }

        return $pulse;
    }

    /**
     * Aggregate total EXP and today's EXP for a user across Habits, Check-ins, Tasks, and Life Goals.
     *
     * @return array{level: int, total_exp: int, current_exp: int, next_level_exp: int, progress_percent: int, title: string, today_exp: int, streak: int}
     */
    public static function buildPlayerProfile(int $userId, ?Carbon $today = null): array
    {
        $today = ($today ? $today->copy() : Carbon::now(self::TZ))->timezone(self::TZ);
        $todayStr = $today->toDateString();
        $todayStart = $today->copy()->startOfDay();

        $totalExp = 0;
        $todayExp = 0;
        $activeDates = [];

        if (Schema::hasTable('portfolio_habit_logs') && Schema::hasTable('portfolio_habits')) {
            $habitRewards = Habit::query()
                ->forUser($userId)
                ->pluck('exp_reward', 'id')
                ->all();

            $logs = HabitLog::query()
                ->forUser($userId)
                ->get(['habit_id', 'log_date']);

            foreach ($logs as $log) {
                $reward = (int) ($habitRewards[$log->habit_id] ?? 15);
                $totalExp += $reward;
                $dateStr = $log->log_date?->toDateString();
                if ($dateStr) {
                    $activeDates[] = $dateStr;
                    if ($dateStr === $todayStr) {
                        $todayExp += $reward;
                    }
                }
            }
        }

        if (Schema::hasTable('portfolio_daily_checkins')) {
            $checkins = DailyCheckin::query()
                ->forUser($userId)
                ->where(function ($q) {
                    $q->whereNotNull('mood_score')
                        ->orWhereNotNull('gratitude')
                        ->orWhereNotNull('top_focus');
                })
                ->get(['checkin_date']);

            foreach ($checkins as $c) {
                $totalExp += self::EXP_CHECKIN;
                $dateStr = $c->checkin_date?->toDateString();
                if ($dateStr) {
                    $activeDates[] = $dateStr;
                    if ($dateStr === $todayStr) {
                        $todayExp += self::EXP_CHECKIN;
                    }
                }
            }
        }

        if (Schema::hasTable('tasks')) {
            $doneTasks = Task::query()
                ->where(function ($q) use ($userId) {
                    $q->where('user_id', $userId)->orWhere('assignee_id', $userId);
                })
                ->where('status', 'done')
                ->get(['completed_at', 'updated_at']);

            $totalExp += $doneTasks->count() * self::EXP_TASK_DONE;

            foreach ($doneTasks as $task) {
                $doneAt = $task->completed_at ?? $task->updated_at;
                if ($doneAt && $doneAt->timezone(self::TZ)->gte($todayStart)) {
                    $todayExp += self::EXP_TASK_DONE;
                }
            }
        }

        if (Schema::hasTable('portfolio_life_goals')) {
            $completedGoals = LifeGoal::query()
                ->forUser($userId)
                ->where('is_completed', true)
                ->count();
            $totalExp += $completedGoals * self::EXP_GOAL_DONE;
        }

        $levelInfo = self::calculateLevelProgress($totalExp);
        $levelInfo['today_exp'] = $todayExp;
        $levelInfo['streak'] = self::calculateStreak($activeDates, $today);

        return $levelInfo;
    }
}
