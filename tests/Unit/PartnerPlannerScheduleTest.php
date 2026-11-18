<?php

namespace Tests\Unit;

use App\Models\PartnerPlanner\PlannerProfile;
use App\Services\PartnerPlanner\CoupleScheduleMatcher;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PartnerPlannerScheduleTest extends TestCase
{
    public function test_pin_magic_and_device_tokens_verify_and_revoke_by_auth_version(): void
    {
        $profile = new PlannerProfile([
            'user_id' => 1,
            'auth_version' => 1,
            'pin_hash' => Hash::make('2512'),
            'magic_token_hash' => hash('sha256', 'secret-magic-token'),
        ]);
        $profile->id = 10;

        $this->assertTrue($profile->verifyPin('2512'));
        $this->assertFalse($profile->verifyPin('9999'));

        $this->assertTrue($profile->verifyMagicToken('secret-magic-token'));
        $this->assertFalse($profile->verifyMagicToken('wrong-token'));

        $cookie = $profile->makeDeviceToken(30);
        $this->assertTrue($profile->verifyDeviceToken($cookie));

        // Rotating auth_version invalidates all previously issued device tokens
        $profile->auth_version = 2;
        $this->assertFalse($profile->verifyDeviceToken($cookie));
    }

    public function test_cycle_summary_detects_period_fertile_and_pms_phases(): void
    {
        $profile = new PlannerProfile([
            'cycle_length_days' => 28,
            'period_length_days' => 5,
            'last_period_start' => '2026-11-01',
        ]);

        $day2 = $profile->cycleSummary(Carbon::parse('2026-11-02', 'Asia/Bangkok'));
        $this->assertTrue($day2['configured']);
        $this->assertSame('period', $day2['phase']);
        $this->assertTrue($day2['is_period_today']);
        $this->assertSame(2, $day2['cycle_day']);

        $day14 = $profile->cycleSummary(Carbon::parse('2026-11-14', 'Asia/Bangkok'));
        $this->assertSame('fertile', $day14['phase']);
        $this->assertTrue($day14['is_fertile_today']);

        $day26 = $profile->cycleSummary(Carbon::parse('2026-11-26', 'Asia/Bangkok'));
        $this->assertSame('pms', $day26['phase']);
        $this->assertSame('2026-11-29', $day26['next_start']);
    }

    public function test_interval_subtraction_and_intersection_find_overlapping_free_windows(): void
    {
        $matcher = new CoupleScheduleMatcher();

        // Day window 09:00 (540) to 22:00 (1320)
        // Folk morning shift busy 08:00-17:30 (480..1050) -> free 17:30..22:00 (1050..1320)
        $folkFree = $matcher->subtractBusy([540, 1320], [[480, 1050]]);
        $this->assertSame([[1050, 1320]], $folkFree);

        // Partner busy 19:00-20:00 (1140..1200) -> free 09:00..19:00 and 20:00..22:00
        $partnerFree = $matcher->subtractBusy([540, 1320], [[1140, 1200]]);
        $this->assertSame([[540, 1140], [1200, 1320]], $partnerFree);

        // Overlap: 17:30..19:00 (90 min) and 20:00..22:00 (120 min)
        $overlaps = $matcher->intersectIntervals($folkFree, $partnerFree);
        $this->assertSame([[1050, 1140], [1200, 1320]], $overlaps);
    }
}
