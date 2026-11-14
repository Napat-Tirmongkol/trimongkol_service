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
}
