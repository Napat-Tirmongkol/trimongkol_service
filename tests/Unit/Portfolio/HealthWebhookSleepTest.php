<?php

namespace Tests\Unit\Portfolio;

use App\Http\Controllers\Portfolio\HealthWebhookController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class HealthWebhookSleepTest extends TestCase
{
    private function normalize(array $payload): array
    {
        $controller = new HealthWebhookController();
        $method = new ReflectionMethod($controller, 'normalizeBucketedPayload');
        $method->setAccessible(true);

        return $method->invoke($controller, $payload);
    }

    public function test_overlapping_consolidated_and_split_sleep_sessions_are_not_double_counted(): void
    {
        $splitMorningEarly = [
            'session_end_time' => '2026-11-13T01:09:00+07:00',
            'duration_seconds' => 5400,
            'metadata'         => [
                'id'                 => 'split-1',
                'last_modified_time' => '2026-11-13T06:45:01.631+07:00',
            ],
            'stages'           => [
                ['stage' => '4', 'start_time' => '2026-11-12T23:39:00+07:00', 'end_time' => '2026-11-13T00:36:30+07:00', 'duration_seconds' => 3450],
                ['stage' => '5', 'start_time' => '2026-11-13T00:36:30+07:00', 'end_time' => '2026-11-13T00:50:30+07:00', 'duration_seconds' => 840],
                ['stage' => '6', 'start_time' => '2026-11-13T00:50:30+07:00', 'end_time' => '2026-11-13T01:04:00+07:00', 'duration_seconds' => 810],
                ['stage' => '1', 'start_time' => '2026-11-13T01:04:00+07:00', 'end_time' => '2026-11-13T01:09:00+07:00', 'duration_seconds' => 300],
            ],
        ];

        $consolidatedNight = [
            'session_end_time' => '2026-11-13T06:38:00+07:00',
            'duration_seconds' => 25140,
            'metadata'         => [
                'id'                 => 'merged-night',
                'last_modified_time' => '2026-11-13T06:45:01.591+07:00',
            ],
            'stages'           => [
                ['stage' => '4', 'start_time' => '2026-11-12T23:39:00+07:00', 'end_time' => '2026-11-13T02:40:00+07:00', 'duration_seconds' => 10860],
                ['stage' => '5', 'start_time' => '2026-11-13T02:40:00+07:00', 'end_time' => '2026-11-13T03:46:30+07:00', 'duration_seconds' => 3990],
                ['stage' => '6', 'start_time' => '2026-11-13T03:46:30+07:00', 'end_time' => '2026-11-13T06:16:30+07:00', 'duration_seconds' => 9000],
                ['stage' => '1', 'start_time' => '2026-11-13T06:16:30+07:00', 'end_time' => '2026-11-13T06:38:00+07:00', 'duration_seconds' => 1290],
            ],
        ];

        $splitMorningLate = [
            'session_end_time' => '2026-11-13T06:38:00+07:00',
            'duration_seconds' => 19740,
            'metadata'         => [
                'id'                 => 'split-2',
                'last_modified_time' => '2026-11-13T06:45:01.591+07:00',
            ],
            'stages'           => [
                ['stage' => '4', 'start_time' => '2026-11-13T01:09:00+07:00', 'end_time' => '2026-11-13T04:11:00+07:00', 'duration_seconds' => 10920],
                ['stage' => '5', 'start_time' => '2026-11-13T04:11:00+07:00', 'end_time' => '2026-11-13T04:33:00+07:00', 'duration_seconds' => 1320],
                ['stage' => '6', 'start_time' => '2026-11-13T04:33:00+07:00', 'end_time' => '2026-11-13T06:07:00+07:00', 'duration_seconds' => 5640],
                ['stage' => '1', 'start_time' => '2026-11-13T06:07:00+07:00', 'end_time' => '2026-11-13T06:38:00+07:00', 'duration_seconds' => 1860],
            ],
        ];

        $records = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$splitMorningEarly, $consolidatedNight, $splitMorningLate],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame('2026-11-13', $records[0]['date']);
        $this->assertSame(419, $records[0]['sleep_minutes']);
        $this->assertSame(181, $records[0]['light_sleep_minutes']);
        $this->assertSame(67, $records[0]['deep_sleep_minutes']);
        $this->assertSame(150, $records[0]['rem_sleep_minutes']);

        // Ensure ordering independence (consolidated last)
        $reordered = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$splitMorningLate, $splitMorningEarly, $consolidatedNight],
        ]);
        $this->assertSame(419, $reordered[0]['sleep_minutes']);
        $this->assertSame(67, $reordered[0]['deep_sleep_minutes']);
    }

    public function test_identical_interval_duplicates_prefer_richer_or_newer_record_once(): void
    {
        $stubWithoutStages = [
            'session_end_time' => '2026-11-13T06:30:00+07:00',
            'duration_seconds' => 25200,
            'metadata'         => [
                'id'                 => 'dup-stub',
                'last_modified_time' => '2026-11-13T06:35:00+07:00',
            ],
            'stages'           => [],
        ];

        $detailedRecord = [
            'session_end_time' => '2026-11-13T06:30:00+07:00',
            'duration_seconds' => 25200,
            'metadata'         => [
                'id'                 => 'dup-rich',
                'last_modified_time' => '2026-11-13T06:31:00+07:00',
            ],
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 14400],
                ['stage' => '5', 'duration_seconds' => 5400],
                ['stage' => '6', 'duration_seconds' => 5400],
            ],
        ];

        $records = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$stubWithoutStages, $detailedRecord, $detailedRecord],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame(420, $records[0]['sleep_minutes']);
        $this->assertSame(240, $records[0]['light_sleep_minutes']);
        $this->assertSame(90, $records[0]['deep_sleep_minutes']);
        $this->assertSame(90, $records[0]['rem_sleep_minutes']);
    }

    public function test_disjoint_and_adjacent_same_day_sleep_sessions_still_sum_cleanly(): void
    {
        $nightPart1 = [
            'session_end_time' => '2026-11-13T01:09:00+07:00',
            'duration_seconds' => 5400, // 23:39 -> 01:09
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 3600],
                ['stage' => '5', 'duration_seconds' => 1800],
            ],
        ];
        $nightPart2 = [
            'session_end_time' => '2026-11-13T06:38:00+07:00',
            'duration_seconds' => 19740, // 01:09 -> 06:38 (touches boundary 01:09 with zero overlap)
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 10800],
                ['stage' => '6', 'duration_seconds' => 8940],
            ],
        ];
        $afternoonNap = [
            'session_end_time' => '2026-11-13T15:00:00+07:00',
            'duration_seconds' => 3600, // 14:00 -> 15:00
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 3600],
            ],
        ];

        $records = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$nightPart1, $nightPart2, $afternoonNap],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame(479, $records[0]['sleep_minutes']); // 90 + 329 + 60
        $this->assertSame(300, $records[0]['light_sleep_minutes']); // 60 + 180 + 60
        $this->assertSame(30, $records[0]['deep_sleep_minutes']);
        $this->assertSame(149, $records[0]['rem_sleep_minutes']);
    }

    public function test_partially_overlapping_sessions_merge_union_and_clip_stages(): void
    {
        // Session A: 23:00 -> 04:00 (300m)
        // Session B: 03:00 -> 07:00 (240m) -> overlaps [03:00, 04:00], adds uncovered [04:00, 07:00] (180m)
        // Expected union = 480m
        $sessionA = [
            'start_time'       => '2026-11-12T23:00:00+07:00',
            'session_end_time' => '2026-11-13T04:00:00+07:00',
            'duration_seconds' => 18000,
            'stages'           => [
                ['stage' => '4', 'start_time' => '2026-11-12T23:00:00+07:00', 'end_time' => '2026-11-13T03:00:00+07:00', 'duration_seconds' => 14400],
                ['stage' => '5', 'start_time' => '2026-11-13T03:00:00+07:00', 'end_time' => '2026-11-13T04:00:00+07:00', 'duration_seconds' => 3600],
            ],
        ];

        $sessionB = [
            'start_time'       => '2026-11-13T03:00:00+07:00',
            'session_end_time' => '2026-11-13T07:00:00+07:00',
            'duration_seconds' => 14400,
            'stages'           => [
                // 03:00-04:00 overlaps sessionA so should be excluded; 04:00-07:00 is uncovered
                ['stage' => '5', 'start_time' => '2026-11-13T03:00:00+07:00', 'end_time' => '2026-11-13T04:00:00+07:00', 'duration_seconds' => 3600],
                ['stage' => '6', 'start_time' => '2026-11-13T04:00:00+07:00', 'end_time' => '2026-11-13T07:00:00+07:00', 'duration_seconds' => 10800],
            ],
        ];

        $records = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$sessionA, $sessionB],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame(480, $records[0]['sleep_minutes']);
        $this->assertSame(240, $records[0]['light_sleep_minutes']);
        $this->assertSame(60, $records[0]['deep_sleep_minutes']);
        $this->assertSame(180, $records[0]['rem_sleep_minutes']);
    }

    public function test_cross_midnight_sub_segment_contained_in_consolidated_session_does_not_leak_to_prior_day(): void
    {
        $subSegmentBeforeMidnight = [
            'session_end_time' => '2026-11-12T23:55:00+07:00',
            'duration_seconds' => 1500, // 23:30 -> 23:55 on Nov 12
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 1500],
            ],
        ];

        $fullOvernight = [
            'session_end_time' => '2026-11-13T06:30:00+07:00',
            'duration_seconds' => 25200, // 23:30 Nov 12 -> 06:30 Nov 13
            'stages'           => [
                ['stage' => '4', 'duration_seconds' => 18000],
                ['stage' => '5', 'duration_seconds' => 7200],
            ],
        ];

        $records = $this->normalize([
            'timezone' => 'Asia/Bangkok',
            'sleep'    => [$subSegmentBeforeMidnight, $fullOvernight],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame('2026-11-13', $records[0]['date']);
        $this->assertSame(420, $records[0]['sleep_minutes']);
    }
}
