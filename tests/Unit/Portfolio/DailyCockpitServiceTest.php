<?php

namespace Tests\Unit\Portfolio;

use App\Services\Portfolio\DailyCockpitService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class DailyCockpitServiceTest extends TestCase
{
    public function test_level_progress_starts_at_level_one_with_zero_exp(): void
    {
        $info = DailyCockpitService::calculateLevelProgress(0);

        $this->assertSame(1, $info['level']);
        $this->assertSame(0, $info['current_exp']);
        $this->assertSame(200, $info['next_level_exp']);
        $this->assertSame(0, $info['progress_percent']);
        $this->assertSame('Awakened Builder', $info['title']);
    }

    public function test_level_progress_rolls_over_correctly_across_tiers(): void
    {
        $info = DailyCockpitService::calculateLevelProgress(1950);

        $this->assertSame(10, $info['level']);
        $this->assertSame(150, $info['current_exp']);
        $this->assertSame(75, $info['progress_percent']);
        $this->assertSame('Shadow Tactician', $info['title']);
    }

    public function test_streak_counts_consecutive_days_including_today(): void
    {
        $today = Carbon::parse('2026-11-19', 'Asia/Bangkok');
        $streak = DailyCockpitService::calculateStreak([
            '2026-11-19',
            '2026-11-18',
            '2026-11-17',
            '2026-11-15',
        ], $today);

        $this->assertSame(3, $streak);
    }

    public function test_streak_preserves_yesterday_when_today_not_logged_yet(): void
    {
        $today = Carbon::parse('2026-11-19', 'Asia/Bangkok');
        $streak = DailyCockpitService::calculateStreak([
            '2026-11-18',
            '2026-11-17',
        ], $today);

        $this->assertSame(2, $streak);
    }

    public function test_streak_resets_to_zero_after_gap(): void
    {
        $today = Carbon::parse('2026-11-19', 'Asia/Bangkok');
        $streak = DailyCockpitService::calculateStreak([
            '2026-11-16',
            '2026-11-15',
        ], $today);

        $this->assertSame(0, $streak);
    }

    public function test_seven_day_pulse_builds_seven_chronological_days(): void
    {
        $today = Carbon::parse('2026-11-19', 'Asia/Bangkok');
        $pulse = DailyCockpitService::buildSevenDayPulse(
            ['2026-11-19' => 5, '2026-11-18' => 3],
            ['2026-11-19' => 2, '2026-11-18' => 4],
            4,
            $today
        );

        $this->assertCount(7, $pulse);
        $this->assertSame('2026-11-13', $pulse[0]['date']);
        $this->assertSame('2026-11-19', $pulse[6]['date']);
        $this->assertTrue($pulse[6]['is_today']);
        $this->assertSame('🤩', $pulse[6]['mood_emoji']);
        $this->assertSame(50, $pulse[6]['habit_pct']);
        $this->assertSame(100, $pulse[5]['habit_pct']);
    }
}
