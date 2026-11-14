<?php

namespace Tests\Unit\Portfolio;

use App\Http\Controllers\Portfolio\GoogleCalendarController;
use App\Services\Portfolio\KqlSnippetExtractor;
use App\Services\Portfolio\SocShiftHealthAdvisor;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class SocIntelligenceHubTest extends TestCase
{
    public function test_kql_extractor_parses_master_kql_comments_fenced_blocks_and_ignores_prose(): void
    {
        $kqlNote = (object) [
            'id'      => 10,
            'title'   => '⚡ Master KQL Threat Hunting Playbook',
            'type'    => 'resource',
            'tags'    => ['#kql', '#microsoft-sentinel'],
            'content' => "รวม KQL:\n\n"
                . "// 1. User Logon\n"
                . "IdentityLogonEvents\n"
                . "| where AccountUpn contains \"<user_email>\"\n"
                . "| where IPAddress == \"<target_ip>\"\n"
                . "| project Timestamp, IPAddress\n\n"
                . "// 2. Account Enumeration\n"
                . "IdentityLogonEvents\n"
                . "| where Timestamp >= ago(7d)\n"
                . "| summarize eventCount=count(),\n"
                . "            resolvedIPs=make_set_if(IPAddress, IPAddress != \"\")\n"
                . "  by AccountName\n\n"
                . "// 3. Process Hunting\n"
                . "```kql\n"
                . "DeviceProcessEvents\n"
                . "| where FileName == \"powershell.exe\"\n"
                . "```",
        ];

        $proseNote = (object) [
            'id'      => 11,
            'title'   => '✉️ ServiceDesk Playbook',
            'type'    => 'resource',
            'tags'    => ['#servicedesk'],
            'content' => "1. Dear ServiceDesk,\nCould you please create a ticket.",
        ];

        $result = KqlSnippetExtractor::extractAll([$kqlNote, $proseNote]);

        $this->assertCount(3, $result['snippets']);
        $this->assertArrayHasKey(10, $result['by_note']);
        $this->assertArrayNotHasKey(11, $result['by_note']);
        $this->assertSame(['IdentityLogonEvents', 'DeviceProcessEvents'], $result['tables']);

        $this->assertSame('1. User Logon', $result['snippets'][0]['title']);
        $this->assertSame(['IdentityLogonEvents'], $result['snippets'][0]['tables']);
        $this->assertSame(['<user_email>', '<target_ip>'], $result['snippets'][0]['placeholders']);

        // Ensure multi-line indented summarize args are NOT misclassified as KQL tables
        $this->assertSame(['IdentityLogonEvents'], $result['snippets'][1]['tables']);
        $this->assertSame('3. Process Hunting', $result['snippets'][2]['title']);
        $this->assertSame(['DeviceProcessEvents'], $result['snippets'][2]['tables']);
    }

    public function test_shift_advisor_flags_critical_sleep_deficit_before_tonight_night_shift(): void
    {
        $now = Carbon::parse('2026-11-13 09:00:00', 'Asia/Bangkok');
        $shiftSummary = [
            'today_shift' => [
                'type'            => 'night',
                'title'           => 'SOC Night Shift',
                'start_time'      => '2026-11-13T23:00:00+07:00',
                'end_time'        => '2026-11-14T07:00:00+07:00',
                'start_formatted' => '23:00',
                'end_formatted'   => '07:00',
            ],
        ];

        $eval = SocShiftHealthAdvisor::evaluate(
            $shiftSummary,
            [['date' => '2026-11-13', 'sleep_minutes' => 270, 'resting_heart_rate' => 64]],
            $now
        );

        $this->assertSame('danger', $eval['alert']['level']);
        $this->assertTrue($eval['should_notify']);
        $this->assertSame(1, $eval['shift_score']);
    }

    public function test_shift_advisor_warns_early_in_morning_when_tomorrow_is_night_shift(): void
    {
        $nowMorning = Carbon::parse('2026-11-13 08:00:00', 'Asia/Bangkok');
        $shiftSummary = [
            'today_shift' => ['type' => 'off', 'title' => 'Day Off'],
            'tomorrow_shift' => [
                'type'            => 'night',
                'title'           => 'SOC Night Shift',
                'start_time'      => '2026-11-14T23:00:00+07:00',
                'end_time'        => '2026-11-15T07:00:00+07:00',
                'start_formatted' => '23:00',
                'end_formatted'   => '07:00',
            ],
        ];

        $eval = SocShiftHealthAdvisor::evaluate(
            $shiftSummary,
            [['date' => '2026-11-13', 'sleep_minutes' => 300]],
            $nowMorning
        );

        $this->assertSame('warning', $eval['alert']['level']);
        $this->assertTrue($eval['should_notify']);
        $this->assertStringContainsString('พรุ่งนี้', $eval['alert']['message']);
    }

    public function test_shift_advisor_avoids_false_positive_on_sufficient_or_stale_sleep(): void
    {
        $now = Carbon::parse('2026-11-13 09:00:00', 'Asia/Bangkok');
        $shiftSummary = [
            'today_shift' => [
                'type'            => 'night',
                'title'           => 'SOC Night Shift',
                'start_time'      => '2026-11-13T23:00:00+07:00',
                'end_time'        => '2026-11-14T07:00:00+07:00',
                'start_formatted' => '23:00',
                'end_formatted'   => '07:00',
            ],
        ];

        $ready = SocShiftHealthAdvisor::evaluate(
            $shiftSummary,
            [['date' => '2026-11-13', 'sleep_minutes' => 450]],
            $now
        );
        $this->assertSame('success', $ready['alert']['level']);
        $this->assertFalse($ready['should_notify']);
        $this->assertSame(10, $ready['shift_score']);

        $stale = SocShiftHealthAdvisor::evaluate(
            $shiftSummary,
            [['date' => '2026-11-08', 'sleep_minutes' => 240]],
            $now
        );
        $this->assertSame('info', $stale['alert']['level']);
        $this->assertFalse($stale['should_notify']);
        $this->assertTrue($stale['sleep_summary']['is_sleep_stale']);
    }

    public function test_all_day_morning_or_off_shifts_are_not_misclassified_as_night_shifts(): void
    {
        $morningAllDay = GoogleCalendarController::classifyShiftType(
            'แทนพี่เบลกะเช้า',
            '2026-11-14T00:00:00+07:00',
            '2026-11-14T23:59:59+07:00',
            true
        );
        $this->assertSame('morning', $morningAllDay['type']);

        $offAllDay = GoogleCalendarController::classifyShiftType(
            'หยุด',
            '2026-11-14T00:00:00+07:00',
            '2026-11-14T23:59:59+07:00',
            true
        );
        $this->assertSame('off', $offAllDay['type']);

        $genericAllDay = GoogleCalendarController::classifyShiftType(
            'ประชุมประจำสัปดาห์',
            '2026-11-14T00:00:00+07:00',
            '2026-11-14T23:59:59+07:00',
            true
        );
        $this->assertSame('event', $genericAllDay['type']);

        $explicitNightAllDay = GoogleCalendarController::classifyShiftType(
            'กะดึก (แทนเวร)',
            '2026-11-14T00:00:00+07:00',
            '2026-11-14T23:59:59+07:00',
            true
        );
        $this->assertSame('night', $explicitNightAllDay['type']);

        // Defense in depth: even if a legacy cached payload still carries type='night' on แทนพี่เบลกะเช้า,
        // SocShiftHealthAdvisor refuses to raise a night-shift alert or request push notification.
        $nowMorning = Carbon::parse('2026-11-14 08:22:00', 'Asia/Bangkok');
        $legacyBuggyShiftSummary = [
            'today_shift' => [
                'title'           => 'แทนพี่เบลกะเช้า',
                'type'            => 'night',
                'is_all_day'      => true,
                'start_time'      => '2026-11-14T00:00:00+00:00',
                'end_time'        => '2026-11-14T23:59:59+00:00',
                'start_formatted' => 'ทั้งวัน',
                'end_formatted'   => 'ทั้งวัน',
            ],
        ];
        $eval = SocShiftHealthAdvisor::evaluate(
            $legacyBuggyShiftSummary,
            [
                ['date' => '2026-11-13', 'sleep_minutes' => 366],
                ['date' => '2026-11-12', 'sleep_minutes' => 240],
            ],
            $nowMorning
        );
        $this->assertNull($eval['target_night_shift']);
        $this->assertFalse($eval['should_notify']);
    }

    public function test_bedtime_plan_calculates_post_shift_recovery_window_and_cycles(): void
    {
        $now = Carbon::parse('2026-11-14 10:45:00', 'Asia/Bangkok');

        // 08:00-20:00 morning shift today + tomorrow off + sleep debt => 6 cycles (22:00-22:15 -> 07:15)
        $evalRecovery = SocShiftHealthAdvisor::evaluate(
            [
                'today_shift' => [
                    'title'           => 'แทนพี่เบลกะเช้า',
                    'type'            => 'morning',
                    'is_all_day'      => false,
                    'start_time'      => '2026-11-14T08:00:00+07:00',
                    'end_time'        => '2026-11-14T20:00:00+07:00',
                    'start_formatted' => '08:00',
                    'end_formatted'   => '20:00',
                ],
                'tomorrow_shift' => [
                    'title'           => 'หยุด',
                    'type'            => 'off',
                    'is_all_day'      => true,
                    'start_time'      => '2026-11-15T00:00:00+07:00',
                    'end_time'        => '2026-11-15T23:59:59+07:00',
                    'start_formatted' => 'ทั้งวัน',
                    'end_formatted'   => 'ทั้งวัน',
                ],
                'upcoming' => [
                    [
                        'title'           => 'แทนพี่เบลกะเช้า',
                        'type'            => 'morning',
                        'is_all_day'      => false,
                        'start_time'      => '2026-11-16T08:00:00+07:00',
                        'end_time'        => '2026-11-16T20:00:00+07:00',
                        'start_formatted' => '08:00',
                        'end_formatted'   => '20:00',
                    ],
                ],
            ],
            [
                ['date' => '2026-11-14', 'sleep_minutes' => 367],
                ['date' => '2026-11-13', 'sleep_minutes' => 240],
                ['date' => '2026-11-12', 'sleep_minutes' => 240],
            ],
            $now
        );

        $plan = $evalRecovery['bedtime_plan'] ?? null;
        $this->assertIsArray($plan);
        $this->assertSame('post_shift_recovery', $plan['mode']);
        $this->assertSame('22:00–22:15 น.', $plan['bedtime_window']);
        $this->assertStringContainsString('07:15 น.', $plan['wake_time']);
        $this->assertSame('23:30 น.', $plan['cutoff_time']);
        $this->assertStringContainsString('22:00–22:15 น.', $plan['short_line']);

        // Morning shift today + tomorrow 08:00 morning shift => 5 cycles capped before tomorrow start
        $planWorkTomorrow = SocShiftHealthAdvisor::calculateBedtimePlan(
            [
                'today_shift' => [
                    'title'           => 'Day',
                    'type'            => 'morning',
                    'is_all_day'      => false,
                    'start_time'      => '2026-11-14T08:00:00+07:00',
                    'end_time'        => '2026-11-14T20:00:00+07:00',
                    'start_formatted' => '08:00',
                    'end_formatted'   => '20:00',
                ],
                'tomorrow_shift' => [
                    'title'           => 'Day',
                    'type'            => 'morning',
                    'is_all_day'      => false,
                    'start_time'      => '2026-11-15T08:00:00+07:00',
                    'end_time'        => '2026-11-15T20:00:00+07:00',
                    'start_formatted' => '08:00',
                    'end_formatted'   => '20:00',
                ],
            ],
            ['fresh_sleep_minutes' => 360, 'avg_3d_sleep_minutes' => 360],
            $now
        );
        $this->assertSame('post_shift_work_tomorrow', $planWorkTomorrow['mode']);
        $this->assertSame('22:00–22:15 น.', $planWorkTomorrow['bedtime_window']);
        $this->assertSame('05:45 น.', $planWorkTomorrow['wake_time']);

        // Post-night-shift morning window (checked 10:45 after 20:00-08:00 shift)
        $planPostNight = SocShiftHealthAdvisor::calculateBedtimePlan(
            [
                'today_shift' => [
                    'title'           => 'Night',
                    'type'            => 'night',
                    'is_all_day'      => false,
                    'start_time'      => '2026-11-18T20:00:00+07:00',
                    'end_time'        => '2026-11-21T08:00:00+07:00',
                    'start_formatted' => '20:00',
                    'end_formatted'   => '08:00',
                ],
            ],
            ['fresh_sleep_minutes' => 330, 'avg_3d_sleep_minutes' => 330],
            Carbon::parse('2026-11-19 10:45:00', 'Asia/Bangkok')
        );
        $this->assertSame('post_night', $planPostNight['mode']);
        $this->assertSame('09:00–09:30 น.', $planPostNight['bedtime_window']);
    }

    public function test_lifestyle_plan_tailors_meals_and_exercise_for_day_night_and_off_shifts(): void
    {
        $nowMorning = Carbon::parse('2026-11-14 10:30:00', 'Asia/Bangkok');
        $morningShiftSummary = [
            'today_shift' => [
                'title'           => 'แทนพี่เบลกะเช้า',
                'type'            => 'morning',
                'is_all_day'      => false,
                'start_time'      => '2026-11-14T08:00:00+07:00',
                'end_time'        => '2026-11-14T20:00:00+07:00',
                'start_formatted' => '08:00',
                'end_formatted'   => '20:00',
            ],
        ];
        $fatiguedSleep = ['fresh_sleep_minutes' => 367, 'avg_3d_sleep_minutes' => 282];
        $restedSleep = ['fresh_sleep_minutes' => 450, 'avg_3d_sleep_minutes' => 440];

        $fatiguedMorning = SocShiftHealthAdvisor::buildDailyLifestylePlan($morningShiftSummary, $fatiguedSleep, 3200, 58, $nowMorning);
        $this->assertSame('morning', $fatiguedMorning['shift_type']);
        $this->assertTrue($fatiguedMorning['is_fatigued']);
        $this->assertCount(3, $fatiguedMorning['meals']);
        $this->assertStringContainsString('07:00–07:30', $fatiguedMorning['meals_line']);
        $this->assertStringContainsString('20:15–20:45', $fatiguedMorning['meals_line']);
        $this->assertStringContainsString('งดกาแฟหลัง 14:00', $fatiguedMorning['meals_line']);
        $this->assertStringContainsString('Recovery', $fatiguedMorning['exercise_badge']);
        $this->assertStringContainsString('3,200 ก้าว', $fatiguedMorning['activity_tip']);

        $restedMorning = SocShiftHealthAdvisor::buildDailyLifestylePlan($morningShiftSummary, $restedSleep, 8200, 82, $nowMorning);
        $this->assertFalse($restedMorning['is_fatigued']);
        $this->assertStringContainsString('15–20 นาที', $restedMorning['exercise_badge']);
        $this->assertStringContainsString('8,200 ก้าว', $restedMorning['activity_tip']);

        $nightShiftSummary = [
            'today_shift' => [
                'title'           => 'กะดึก SOC',
                'type'            => 'night',
                'is_all_day'      => false,
                'start_time'      => '2026-11-18T20:00:00+07:00',
                'end_time'        => '2026-11-19T08:00:00+07:00',
                'start_formatted' => '20:00',
                'end_formatted'   => '08:00',
            ],
        ];
        $nightPlan = SocShiftHealthAdvisor::buildDailyLifestylePlan($nightShiftSummary, $restedSleep, 5000, 74, $nowMorning);
        $this->assertSame('night', $nightPlan['shift_type']);
        $this->assertStringContainsString('18:30–19:15', $nightPlan['meals_line']);
        $this->assertStringContainsString('งดกาแฟหลัง 02:00', $nightPlan['meals_line']);
        $this->assertStringContainsString('08:15–08:45', $nightPlan['meals_line']);

        $offPlan = SocShiftHealthAdvisor::buildDailyLifestylePlan(['today_shift' => null], $fatiguedSleep, 2500, 60, $nowMorning);
        $this->assertSame('off', $offPlan['shift_type']);
        $this->assertStringContainsString('Active Recovery', $offPlan['exercise_badge']);
        $this->assertStringContainsString('18:00–19:00', $offPlan['meals_line']);

        $fields = SocShiftHealthAdvisor::formatLifestyleEmbedFields($fatiguedMorning);
        $this->assertCount(2, $fields);
        $this->assertStringContainsString('**07:00–07:30 น.**', $fields[0]['value']);
        $this->assertStringContainsString('**ระหว่างกะ:**', $fields[1]['value']);

        $alertEmbed = SocShiftHealthAdvisor::buildAlertDiscordEmbed(
            [
                'title'              => 'เตือนนอนน้อยก่อนเข้ากะดึก',
                'level'              => 'critical',
                'message'            => 'นอนได้ 4.5 ชม.',
                'recommended_action' => 'งีบ 90 นาทีก่อนเข้าเวร',
                'target_shift'       => $nightShiftSummary['today_shift'],
            ],
            ['bedtime_window' => '17:00–18:30 น.', 'wake_time' => '18:30 น.', 'cutoff_time' => '18:30 น.'],
            $nightPlan
        );
        $this->assertSame(0xEF4444, $alertEmbed['color']);
        $this->assertTrue(count($alertEmbed['fields']) >= 5);
    }
}
