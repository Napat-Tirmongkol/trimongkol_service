<?php

namespace App\Services\Portfolio;

use App\Http\Controllers\Portfolio\GoogleCalendarController;
use App\Models\Portfolio\HealthMetric;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\LineNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Correlates Galaxy Watch 7 sleep/recovery metrics with the Google Calendar SOC
 * shift schedule to surface rest readiness alerts and dispatch proactive pre-shift warnings.
 */
class SocShiftHealthAdvisor
{
    private const TZ = 'Asia/Bangkok';
    private const ALERT_SNAPSHOT_FILE = 'soc_shift_health_alert.json';
    private const ALERT_DISPATCH_FILE = 'soc_shift_health_alert_dispatch.json';
    private const THROTTLE_HOURS = 8;

    /**
     * Evaluate shift readiness and fatigue alert for a given user using stored metrics and cached shifts.
     */
    public static function evaluateForUser(int $userId, ?array $shiftSummary = null): array
    {
        $shiftSummary ??= GoogleCalendarController::getShiftSummary();

        $metrics = HealthMetric::query()
            ->where('user_id', $userId)
            ->orderByDesc('date')
            ->take(14)
            ->get()
            ->map(fn (HealthMetric $m): array => [
                'date'               => $m->date?->format('Y-m-d'),
                'sleep_minutes'      => (int) ($m->sleep_minutes ?? 0),
                'deep_sleep_minutes' => (int) ($m->deep_sleep_minutes ?? 0),
                'rem_sleep_minutes'  => (int) ($m->rem_sleep_minutes ?? 0),
                'resting_heart_rate' => (int) ($m->resting_heart_rate ?? 0),
            ])
            ->all();

        return self::evaluate($shiftSummary, $metrics);
    }

    /**
     * Pure evaluation routine separating domain logic from database/storage I/O.
     *
     * @param array<string, mixed> $shiftSummary Output of GoogleCalendarController::getShiftSummary()
     * @param list<array<string, mixed>> $recentMetrics Metrics ordered newest date first
     * @return array{
     *     alert: ?array<string, mixed>,
     *     shift_score: int,
     *     should_notify: bool,
     *     target_night_shift: ?array<string, mixed>,
     *     sleep_summary: array<string, mixed>,
     * }
     */
    public static function evaluate(array $shiftSummary, array $recentMetrics, ?Carbon $now = null): array
    {
        $now = ($now ? $now->copy() : Carbon::now(self::TZ))->timezone(self::TZ);
        $sleepSummary = self::summarizeSleepAndRecovery($recentMetrics, $now);

        $todayShift = $shiftSummary['today_shift'] ?? null;
        $nextNightShift = self::findUpcomingNightShift($shiftSummary, $now);

        $recentSleep = $sleepSummary['fresh_sleep_minutes'];
        $avg3dSleep = $sleepSummary['avg_3d_sleep_minutes'];
        $hrDelta = $sleepSummary['resting_hr_delta'];

        if ($nextNightShift !== null) {
            return self::evaluateWithUpcomingNightShift(
                $nextNightShift,
                $recentSleep,
                $avg3dSleep,
                $hrDelta,
                $sleepSummary
            );
        }

        // No upcoming night shift within 36 hours: check today's general shift context
        if ($todayShift !== null && ($todayShift['type'] ?? '') === 'off') {
            $message = ($recentSleep !== null && $recentSleep < 360)
                ? sprintf(
                    'วันนี้เป็นวันหยุดพักเวร แต่เมื่อคืน Watch 7 วัดการนอนได้ %s — ใช้โอกาสนี้ชดเชยการนอนให้กลับมา ≥ 7 ชม.!',
                    self::formatHours($recentSleep)
                )
                : 'วันนี้เป็นวันพักผ่อน ฟื้นฟูสมดุลของร่างกาย (Circadian Rhythm) และชาร์จพลังงานให้เต็มหลอด!';

            return [
                'alert' => [
                    'level'              => ($recentSleep !== null && $recentSleep < 360) ? 'warning' : 'info',
                    'title'              => '🏖️ Recovery & Rest Day',
                    'message'            => $message,
                    'recommended_action' => ($recentSleep !== null && $recentSleep < 360)
                        ? 'นอนพักผ่อนให้ครบ 7–8 ชม. ในวันนี้เพื่อฟื้นฟูระบบประสาท'
                        : null,
                    'hours_to_shift'     => null,
                    'sleep_hours'        => $recentSleep !== null ? round($recentSleep / 60, 1) : null,
                    'target_shift'       => $todayShift,
                ],
                'shift_score'        => ($recentSleep !== null && $recentSleep < 360) ? 7 : 10,
                'should_notify'      => false,
                'target_night_shift' => null,
                'sleep_summary'      => $sleepSummary,
            ];
        }

        if ($todayShift !== null && $recentSleep !== null && $recentSleep < 330) {
            $shiftLabel = $todayShift['label'] ?? 'กะทำงาน';
            $hoursText = self::formatHours($recentSleep);

            return [
                'alert' => [
                    'level'              => 'warning',
                    'title'              => '⚠️ Low Sleep on Active Shift',
                    'message'            => "วันนี้มี{$shiftLabel} ({$todayShift['start_formatted']}–{$todayShift['end_formatted']} น.) แต่นอนล่าสุดแค่ {$hoursText} — ระวังอาการล้าสะสมและเข้านอนเร็วขึ้นคืนนี้",
                    'recommended_action' => 'จัด Power Nap 20 นาทีช่วงพัก และเข้านอนไวขึ้นอย่างน้อย 1–2 ชม. คืนนี้',
                    'hours_to_shift'     => null,
                    'sleep_hours'        => round($recentSleep / 60, 1),
                    'target_shift'       => $todayShift,
                ],
                'shift_score'        => 4,
                'should_notify'      => false,
                'target_night_shift' => null,
                'sleep_summary'      => $sleepSummary,
            ];
        }

        return [
            'alert'              => null,
            'shift_score'        => 8,
            'should_notify'      => false,
            'target_night_shift' => null,
            'sleep_summary'      => $sleepSummary,
        ];
    }

    /**
     * Run after a Health Connect webhook sync, persist snapshot, and dispatch throttled push alerts.
     *
     * @return array<string, mixed> Structured shift rest alert payload for the JSON webhook response
     */
    public static function handleWebhookSync(int $userId, bool $sleepSynced): array
    {
        $shiftSummary = GoogleCalendarController::getShiftSummary();
        $evaluation = self::evaluateForUser($userId, $shiftSummary);

        $snapshot = [
            'evaluated_at'       => Carbon::now(self::TZ)->toIso8601String(),
            'sleep_synced'       => $sleepSynced,
            'calendar_connected' => (bool) ($shiftSummary['is_connected'] ?? false),
            'should_notify'      => $evaluation['should_notify'],
            'shift_score'        => $evaluation['shift_score'],
            'alert'              => $evaluation['alert'],
            'sleep_summary'      => $evaluation['sleep_summary'],
            'dispatched'         => false,
            'dispatch_status'    => 'skipped',
        ];

        if ($sleepSynced && $evaluation['should_notify'] && $evaluation['alert'] !== null) {
            $dispatchResult = self::dispatchThrottledNotification($evaluation['alert']);
            $snapshot['dispatched'] = $dispatchResult['sent'];
            $snapshot['dispatch_status'] = $dispatchResult['status'];
            $snapshot['channels'] = $dispatchResult['channels'];
        } elseif (! $sleepSynced) {
            $snapshot['dispatch_status'] = 'no_sleep_in_payload';
        } elseif (! $evaluation['should_notify']) {
            $snapshot['dispatch_status'] = 'rest_sufficient_or_no_night_shift';
        }

        self::writeJsonStorage(self::ALERT_SNAPSHOT_FILE, $snapshot);

        return $snapshot;
    }

    /** Read the latest persisted webhook evaluation snapshot for UI telemetry. */
    public static function getLatestSnapshot(): ?array
    {
        $path = storage_path('app/' . self::ALERT_SNAPSHOT_FILE);
        if (! file_exists($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /** Whether at least one outbound push channel (LINE or dedicated Health Discord) is active. */
    public static function hasOutboundChannels(): bool
    {
        try {
            return LineNotifier::enabled() || DiscordNotifier::healthEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Return active outbound channel labels for cockpit visibility. */
    public static function activeChannelNames(): array
    {
        $channels = [];
        try {
            if (LineNotifier::enabled()) {
                $channels[] = 'LINE';
            }
            if (DiscordNotifier::healthEnabled()) {
                $channels[] = 'Discord';
            }
        } catch (\Throwable) {
            // Safe fallback when running without settings DB
        }

        return $channels;
    }

    /** Format a shift's display time range consistently without duplicating all-day guards. */
    public static function formatShiftWindow(array $shift, string $defaultStart = '23:00', string $defaultEnd = '07:00'): string
    {
        $startFmt = (string) ($shift['start_formatted'] ?? $defaultStart);
        $endFmt = (string) ($shift['end_formatted'] ?? $defaultEnd);
        $isAllDay = $startFmt === 'ทั้งวัน' || $endFmt === 'ทั้งวัน' || ! empty($shift['is_all_day']);

        return $isAllDay ? 'ตลอดวัน' : "{$startFmt}–{$endFmt} น.";
    }

    private static function evaluateWithUpcomingNightShift(
        array $nightShift,
        ?int $recentSleep,
        ?int $avg3dSleep,
        ?int $hrDelta,
        array $sleepSummary
    ): array {
        $hoursToShift = $nightShift['hours_to_start'] ?? 0.0;
        $whenText = $nightShift['when_label'] ?? 'คืนนี้';
        $sleepHoursText = $recentSleep !== null ? self::formatHours($recentSleep) : null;
        $avgText = $avg3dSleep !== null ? self::formatHours($avg3dSleep) : null;
        $countdownText = $hoursToShift > 0.5 ? ' (อีก ~' . self::formatHourDecimal($hoursToShift) . ' ชม.)' : '';
        $windowHoursLabel = self::formatShiftWindow($nightShift);
        $shiftWindowText = "{$whenText}มีเวรดึก ({$windowHoursLabel}){$countdownText}";

        if ($recentSleep === null) {
            return [
                'alert' => [
                    'level'              => 'info',
                    'title'              => '⌚ Night Shift Upcoming (รอข้อมูลนอน Watch 7)',
                    'message'            => "{$shiftWindowText} — ยังไม่มีบันทึกการนอนจาก Watch 7 ใน 48 ชม. ล่าสุด แนะนำซิงก์ Health Connect หรือเตรียมพักผ่อนก่อนเข้ากะ",
                    'recommended_action' => self::buildRecommendedRestAction($nightShift, 360),
                    'hours_to_shift'     => $hoursToShift,
                    'sleep_hours'        => null,
                    'target_shift'       => $nightShift,
                ],
                'shift_score'        => 6,
                'should_notify'      => false,
                'target_night_shift' => $nightShift,
                'sleep_summary'      => $sleepSummary,
            ];
        }

        // Critical sleep deficit (< 5 hours) before a night shift within 36 hours
        if ($recentSleep < 300) {
            $debtNote = $avgText !== null ? " · เฉลี่ย 3 วัน {$avgText}" : '';
            $action = self::buildRecommendedRestAction($nightShift, $recentSleep);

            return [
                'alert' => [
                    'level'              => 'danger',
                    'title'              => '🚨 Night Shift Critical Sleep Deficit',
                    'message'            => "{$shiftWindowText} แต่ Watch 7 บันทึกการนอนล่าสุดแค่ {$sleepHoursText}{$debtNote} — เสี่ยงล้าเฉียบพลันระหว่างเฝ้าระวัง Incident Alert! {$action}",
                    'recommended_action' => $action,
                    'hours_to_shift'     => $hoursToShift,
                    'sleep_hours'        => round($recentSleep / 60, 1),
                    'target_shift'       => $nightShift,
                ],
                'shift_score'        => 1,
                'should_notify'      => true,
                'target_night_shift' => $nightShift,
                'sleep_summary'      => $sleepSummary,
            ];
        }

        // Insufficient sleep (< 6 hours) or multi-day sleep debt with elevated stress/suboptimal sleep
        $hasMultiDayDebt = $avg3dSleep !== null && $avg3dSleep < 360 && $recentSleep < 420;
        $hasHrFatigueSignal = $hrDelta !== null && $hrDelta >= 6 && $recentSleep < 390;

        if ($recentSleep < 360 || $hasMultiDayDebt || $hasHrFatigueSignal) {
            $reason = $recentSleep < 360
                ? "นอนล่าสุดเพียง {$sleepHoursText} (ต่ำกว่าเกณฑ์ขั้นต่ำ 6 ชม.)"
                : ($hasHrFatigueSignal
                    ? "นอนล่าสุด {$sleepHoursText} และ RHR พุ่ง +{$hrDelta} bpm"
                    : "หนี้การนอนสะสม 3 วันเฉลี่ย {$avgText} (ล่าสุด {$sleepHoursText})");

            $action = self::buildRecommendedRestAction($nightShift, $recentSleep);

            return [
                'alert' => [
                    'level'              => 'warning',
                    'title'              => $hasMultiDayDebt && $recentSleep >= 360
                        ? '⚠️ Night Shift Sleep Debt Warning'
                        : '⚠️ Night Shift Fatigue Risk',
                    'message'            => "{$shiftWindowText} — {$reason} — {$action}",
                    'recommended_action' => $action,
                    'hours_to_shift'     => $hoursToShift,
                    'sleep_hours'        => round($recentSleep / 60, 1),
                    'target_shift'       => $nightShift,
                ],
                'shift_score'        => $recentSleep < 360 ? 3 : 5,
                'should_notify'      => true,
                'target_night_shift' => $nightShift,
                'sleep_summary'      => $sleepSummary,
            ];
        }

        // Ready for Night Shift (>= 6h without cumulative deficit)
        return [
            'alert' => [
                'level'              => 'success',
                'title'              => '⚡ Night Shift Ready',
                'message'            => "{$shiftWindowText} — Watch 7 บันทึกการนอน {$sleepHoursText} พักผ่อนเพียงพอ ร่างกายพร้อมเฝ้าระวังภัยคุกคามตลอดกะ",
                'recommended_action' => $recentSleep < 420
                    ? 'ควรเสริม Power Nap สั้นๆ 20 นาทีช่วงเย็นเพื่อความคมตลอด 8 ชม.'
                    : 'รักษาจังหวะดื่มน้ำและพักสายตาทุก 90 นาทีระหว่างกะดึก',
                'hours_to_shift'     => $hoursToShift,
                'sleep_hours'        => round($recentSleep / 60, 1),
                'target_shift'       => $nightShift,
            ],
            'shift_score'        => $recentSleep >= 420 ? 10 : 8,
            'should_notify'      => false,
            'target_night_shift' => $nightShift,
            'sleep_summary'      => $sleepSummary,
        ];
    }

    private static function buildRecommendedRestAction(array $nightShift, int $recentSleep): string
    {
        $hoursToShift = (float) ($nightShift['hours_to_start'] ?? 0);
        $neededMinutes = max(60, 420 - $recentSleep);
        $neededHoursText = self::formatHourDecimal($neededMinutes / 60);
        $startFmt = (string) ($nightShift['start_formatted'] ?? '');
        $startSuffix = ($startFmt !== '' && $startFmt !== 'ทั้งวัน' && empty($nightShift['is_all_day']))
            ? " ({$startFmt} น.)"
            : '';

        if ($hoursToShift <= 16.0) {
            return "แนะนำนอนตุนเพิ่ม ~{$neededHoursText} ชม. หรือจัด Power Nap 20–30 นาทีก่อนเข้ากะ{$startSuffix}";
        }

        return "คืนนี้ควรรีบเข้านอนให้ครบ 7–8 ชม. และเผื่อ Anchor Sleep ช่วงเย็นพรุ่งนี้ก่อนเข้ากะ{$startSuffix}";
    }

    private static function findUpcomingNightShift(array $shiftSummary, Carbon $now): ?array
    {
        $candidates = [];

        foreach ($shiftSummary['today_shifts'] ?? [] as $s) {
            $candidates[] = ['shift' => $s, 'fallback_day' => $now->copy()->startOfDay()];
        }
        if (empty($shiftSummary['today_shifts']) && ! empty($shiftSummary['today_shift'])) {
            $candidates[] = ['shift' => $shiftSummary['today_shift'], 'fallback_day' => $now->copy()->startOfDay()];
        }

        foreach ($shiftSummary['tomorrow_shifts'] ?? [] as $s) {
            $candidates[] = ['shift' => $s, 'fallback_day' => $now->copy()->addDay()->startOfDay()];
        }
        if (empty($shiftSummary['tomorrow_shifts']) && ! empty($shiftSummary['tomorrow_shift'])) {
            $candidates[] = ['shift' => $shiftSummary['tomorrow_shift'], 'fallback_day' => $now->copy()->addDay()->startOfDay()];
        }

        foreach ($shiftSummary['upcoming'] ?? [] as $s) {
            $candidates[] = ['shift' => $s, 'fallback_day' => $now->copy()->addDay()->startOfDay()];
        }

        // Cover all remaining shifts starting today through end of tomorrow so morning Watch syncs warn in time
        $windowEnd = $now->copy()->addDay()->endOfDay();
        $earliest = null;
        $earliestTs = PHP_INT_MAX;

        foreach ($candidates as $entry) {
            $shift = $entry['shift'];
            if (! is_array($shift) || ($shift['type'] ?? '') !== 'night') {
                continue;
            }

            $lowerTitle = mb_strtolower((string) ($shift['title'] ?? ''));
            $hasNightKeyword = str_contains($lowerTitle, 'ดึก') || str_contains($lowerTitle, 'night');
            $hasNonNightKeyword = str_contains($lowerTitle, 'เช้า')
                || str_contains($lowerTitle, 'morning')
                || str_contains($lowerTitle, 'day')
                || str_contains($lowerTitle, 'บ่าย')
                || str_contains($lowerTitle, 'afternoon')
                || str_contains($lowerTitle, 'หยุด')
                || str_contains($lowerTitle, 'off')
                || str_contains($lowerTitle, 'พัก')
                || str_contains($lowerTitle, 'wfh');
            if (($hasNonNightKeyword && ! $hasNightKeyword) || (! empty($shift['is_all_day']) && ! $hasNightKeyword)) {
                continue;
            }

            $start = self::parseShiftCarbon($shift['start_time'] ?? null, $shift['start_formatted'] ?? '23:00', $entry['fallback_day']);
            $end = self::parseShiftCarbon($shift['end_time'] ?? null, $shift['end_formatted'] ?? '07:00', $start->copy()->addDay()->startOfDay());
            if ($end->lte($start)) {
                $end = $start->copy()->addHours(8);
            }

            // Skip shifts already finished or more than 36h away
            if ($end->lte($now) || $start->gt($windowEnd)) {
                continue;
            }

            $ts = $start->timestamp;
            if ($ts < $earliestTs) {
                $earliestTs = $ts;
                $isTomorrow = $start->isSameDay($now->copy()->addDay());
                $hoursToStart = max(0.0, round($now->diffInMinutes($start, false) / 60, 1));

                $shift['hours_to_start'] = $hoursToStart;
                $shift['when_label'] = $start->lte($now)
                    ? 'กะคืนนี้กำลังเริ่ม'
                    : ($isTomorrow ? 'พรุ่งนี้' : 'คืนนี้');
                $earliest = $shift;
            }
        }

        return $earliest;
    }

    private static function parseShiftCarbon(?string $iso, string $hhmm, Carbon $fallbackDay): Carbon
    {
        if (is_string($iso) && trim($iso) !== '') {
            try {
                return Carbon::parse($iso)->timezone(self::TZ);
            } catch (\Throwable) {
                // Fall through to time reconstruction
            }
        }

        $time = preg_match('/^\d{1,2}:\d{2}$/', trim($hhmm)) ? trim($hhmm) : '23:00';

        return Carbon::parse($fallbackDay->toDateString() . ' ' . $time, self::TZ);
    }

    /**
     * Extract fresh sleep (< 48h old), 3-day average sleep, and RHR delta vs baseline.
     *
     * @param list<array<string, mixed>> $recentMetrics
     * @return array<string, mixed>
     */
    private static function summarizeSleepAndRecovery(array $recentMetrics, Carbon $now): array
    {
        $cutoff = $now->copy()->subDays(2)->startOfDay();
        $freshSleepMinutes = null;
        $latestSleepMinutes = null;
        $latestSleepDate = null;
        $sleepPool = [];
        $rhrValues = [];

        foreach ($recentMetrics as $row) {
            $sleep = (int) ($row['sleep_minutes'] ?? 0);
            $dateStr = $row['date'] ?? null;
            $rhr = (int) ($row['resting_heart_rate'] ?? 0);

            if ($rhr > 0) {
                $rhrValues[] = $rhr;
            }

            if ($sleep <= 0) {
                continue;
            }

            $sleepPool[] = $sleep;

            if ($latestSleepMinutes === null) {
                $latestSleepMinutes = $sleep;
                $latestSleepDate = $dateStr;
            }

            if ($freshSleepMinutes === null) {
                if ($dateStr === null) {
                    $freshSleepMinutes = $sleep;
                } else {
                    try {
                        $metricDay = Carbon::parse($dateStr, self::TZ)->startOfDay();
                        if ($metricDay->gte($cutoff)) {
                            $freshSleepMinutes = $sleep;
                        }
                    } catch (\Throwable) {
                        $freshSleepMinutes = $sleep;
                    }
                }
            }
        }

        $top3 = array_slice($sleepPool, 0, 3);
        $avg3dSleep = count($top3) >= 2 ? (int) round(array_sum($top3) / count($top3)) : null;

        $hrDelta = null;
        if (count($rhrValues) >= 4) {
            $latestHr = $rhrValues[0];
            $baseline = array_sum(array_slice($rhrValues, 1)) / (count($rhrValues) - 1);
            $hrDelta = (int) round($latestHr - $baseline);
        }

        return [
            'fresh_sleep_minutes'  => $freshSleepMinutes,
            'latest_sleep_minutes' => $latestSleepMinutes,
            'latest_sleep_date'    => $latestSleepDate,
            'avg_3d_sleep_minutes' => $avg3dSleep,
            'resting_hr_delta'     => $hrDelta,
            'is_sleep_stale'       => $latestSleepMinutes !== null && $freshSleepMinutes === null,
        ];
    }

    private static function dispatchThrottledNotification(array $alert): array
    {
        $channels = self::activeChannelNames();
        if ($channels === []) {
            return ['sent' => false, 'status' => 'no_outbound_channel_configured', 'channels' => []];
        }

        $shiftKey = ($alert['target_shift']['start_time'] ?? date('Y-m-d')) . '|' . ($alert['level'] ?? 'warning');
        $dedupeHash = md5($shiftKey);

        $dispatchPath = storage_path('app/' . self::ALERT_DISPATCH_FILE);
        if (file_exists($dispatchPath)) {
            $prev = json_decode((string) file_get_contents($dispatchPath), true);
            if (
                is_array($prev)
                && ($prev['hash'] ?? '') === $dedupeHash
                && ! empty($prev['sent_at'])
            ) {
                try {
                    if (Carbon::parse($prev['sent_at'])->gt(Carbon::now(self::TZ)->subHours(self::THROTTLE_HOURS))) {
                        return ['sent' => false, 'status' => 'throttled_already_alerted', 'channels' => $channels];
                    }
                } catch (\Throwable) {
                    // Proceed to resend on malformed timestamp
                }
            }
        }

        $shiftTitle = $alert['target_shift']['title'] ?? 'SOC Night Shift';
        $shiftTimeLabel = self::formatShiftWindow($alert['target_shift'] ?? []);
        $healthUrl = function_exists('url') ? url('/portfolio/health') : 'https://trimongkol.com/portfolio/health';
        $message = (string) ($alert['message'] ?? '');
        $recommended = (string) ($alert['recommended_action'] ?? '');
        $text = implode("\n", array_filter([
            "🛡️ [SOC Health Radar] {$alert['title']}",
            "📅 กะงาน: {$shiftTitle} ({$shiftTimeLabel})",
            "💤 {$message}",
            ($recommended !== '' && ! str_contains($message, $recommended)) ? "✅ แนะนำ: {$recommended}" : null,
            "🔗 ดูรายละเอียด: {$healthUrl}",
        ]));

        try {
            LineNotifier::notify($text);
            DiscordNotifier::notifyHealth($text);
            self::writeJsonStorage(self::ALERT_DISPATCH_FILE, [
                'hash'      => $dedupeHash,
                'shift_key' => $shiftKey,
                'sent_at'   => Carbon::now(self::TZ)->toIso8601String(),
                'channels'  => $channels,
            ]);

            return ['sent' => true, 'status' => 'sent', 'channels' => $channels];
        } catch (\Throwable $e) {
            Log::warning('SOC shift health alert dispatch warning: ' . $e->getMessage());
            return ['sent' => false, 'status' => 'dispatch_failed', 'channels' => $channels];
        }
    }

    private static function writeJsonStorage(string $filename, array $payload): void
    {
        try {
            $dir = storage_path('app');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents(
                $dir . DIRECTORY_SEPARATOR . $filename,
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                LOCK_EX
            );
        } catch (\Throwable $e) {
            Log::warning("SOC health storage write warning ({$filename}): " . $e->getMessage());
        }
    }

    private static function formatHours(int $minutes): string
    {
        return self::formatHourDecimal($minutes / 60) . ' ชม.';
    }

    private static function formatHourDecimal(float $hours): string
    {
        $rounded = round($hours, 1);
        return abs($rounded - round($rounded)) < 0.05
            ? (string) (int) round($rounded)
            : number_format($rounded, 1);
    }
}
