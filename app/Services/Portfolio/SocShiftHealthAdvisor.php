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
        $bedtimePlan = self::calculateBedtimePlan($shiftSummary, $sleepSummary, $now);

        if ($nextNightShift !== null) {
            $result = self::evaluateWithUpcomingNightShift(
                $nextNightShift,
                $recentSleep,
                $avg3dSleep,
                $hrDelta,
                $sleepSummary
            );
            $result['bedtime_plan'] = $bedtimePlan;

            return $result;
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
                'bedtime_plan'       => $bedtimePlan,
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
                'bedtime_plan'       => $bedtimePlan,
            ];
        }

        return [
            'alert'              => null,
            'shift_score'        => 8,
            'should_notify'      => false,
            'target_night_shift' => null,
            'sleep_summary'      => $sleepSummary,
            'bedtime_plan'       => $bedtimePlan,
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
            'bedtime_plan'       => $evaluation['bedtime_plan'] ?? null,
            'dispatched'         => false,
            'dispatch_status'    => 'skipped',
        ];

        if ($sleepSynced && $evaluation['should_notify'] && $evaluation['alert'] !== null) {
            $dispatchResult = self::dispatchThrottledNotification(
                $evaluation['alert'],
                $evaluation['bedtime_plan'] ?? null
            );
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

    /**
     * Compute practical bedtime, sleep-cycle wake targets, and cutoff guardrails from current shift schedule & sleep debt.
     *
     * @param array<string, mixed> $shiftSummary
     * @param array<string, mixed> $sleepSummary
     * @return array<string, mixed>
     */
    public static function calculateBedtimePlan(array $shiftSummary, array $sleepSummary, ?Carbon $now = null): array
    {
        $now = ($now ? $now->copy() : Carbon::now(self::TZ))->timezone(self::TZ);
        $todayShift = is_array($shiftSummary['today_shift'] ?? null) ? $shiftSummary['today_shift'] : null;
        $tomorrowShift = is_array($shiftSummary['tomorrow_shift'] ?? null) ? $shiftSummary['tomorrow_shift'] : null;
        $upcoming = is_array($shiftSummary['upcoming'] ?? null) ? $shiftSummary['upcoming'] : [];

        $latestSleep = $sleepSummary['fresh_sleep_minutes'] ?? $sleepSummary['latest_sleep_minutes'] ?? null;
        $avg3dSleep = $sleepSummary['avg_3d_sleep_minutes'] ?? null;
        $hasSleepDebt = ($latestSleep !== null && $latestSleep < 420)
            || ($avg3dSleep !== null && $avg3dSleep < 420);

        $todayType = (string) ($todayShift['type'] ?? '');
        $tomorrowType = (string) ($tomorrowShift['type'] ?? '');
        $tomorrowTimedMorning = $tomorrowShift
            && empty($tomorrowShift['is_all_day'])
            && ! empty($tomorrowShift['start_time'])
            && in_array($tomorrowType, ['morning', 'day', 'afternoon'], true);

        $nextMorningShift = null;
        foreach ($upcoming as $item) {
            if (! is_array($item) || ! empty($item['is_all_day']) || empty($item['start_time'])) {
                continue;
            }
            if (in_array((string) ($item['type'] ?? ''), ['morning', 'day'], true)) {
                $itemStart = self::parseShiftCarbon($item['start_time'], $item['start_formatted'] ?? '08:00', $now);
                if ($itemStart->gt($now->copy()->endOfDay())) {
                    $nextMorningShift = $item;
                    break;
                }
            }
        }

        if ($todayType === 'night') {
            $isAllDayNight = ! empty($todayShift['is_all_day']);
            $startParsed = $isAllDayNight
                ? $now->copy()->setTime(20, 0, 0)
                : self::parseShiftCarbon((string) ($todayShift['start_time'] ?? ''), $todayShift['start_formatted'] ?? '20:00', $now);
            $endParsed = $isAllDayNight
                ? $now->copy()->setTime(8, 0, 0)
                : self::parseShiftCarbon((string) ($todayShift['end_time'] ?? ''), $todayShift['end_formatted'] ?? '08:00', $now);
            $morningOffHour = $endParsed->hour <= 12 ? $endParsed : $now->copy()->setTime(8, 0, 0);

            if ($now->hour >= 6 && $now->hour < 17 && ($startParsed->lt($now) || ! $isAllDayNight)) {
                $clockOut = $now->copy()->setTime($morningOffHour->hour, $morningOffHour->minute, 0);
                $bedStart = $clockOut->copy()->addMinutes(60);
                $bedEnd = $bedStart->copy()->addMinutes(30);
                $wakeTarget = $bedStart->copy()->addMinutes(15 + 450);

                return [
                    'mode'           => 'post_night',
                    'context_label'  => "หลังออกกะดึก {$clockOut->format('H:i')} น.",
                    'bedtime_window' => "{$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น.",
                    'wake_time'      => "{$wakeTarget->format('H:i')} น.",
                    'cycles_label'   => '5 Cycles (7.5 ชม.)',
                    'cutoff_time'    => $bedEnd->copy()->addMinutes(30)->format('H:i') . ' น.',
                    'short_line'     => "🛏️ เวลานอนแนะนำ (หลังออกกะดึก {$clockOut->format('H:i')} น.): {$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น. → ตื่น {$wakeTarget->format('H:i')} น. (5 Cycles · 7.5 ชม.)",
                    'note'           => 'ปิดห้องให้มืดสนิทหลังออกเวรเพื่อให้หลับลึกก่อนรอบกะถัดไป',
                ];
            }

            $shiftStartTonight = $now->copy()->setTime($startParsed->hour >= 18 ? $startParsed->hour : 20, $startParsed->minute, 0);
            $napEnd = $shiftStartTonight->copy()->subMinutes(90);
            $napStart = $napEnd->copy()->subMinutes(90);

            return [
                'mode'           => 'pre_night',
                'context_label'  => "เตรียมเข้ากะดึก {$shiftStartTonight->format('H:i')} น.",
                'bedtime_window' => "งีบ {$napStart->format('H:i')}–{$napEnd->format('H:i')} น.",
                'wake_time'      => "ตื่นก่อนเข้ากะ 90 นาที ({$napEnd->format('H:i')} น.)",
                'cycles_label'   => '1 Cycle (90 นาที) / Power Nap 20–30 นาที',
                'cutoff_time'    => $napEnd->format('H:i') . ' น.',
                'short_line'     => "🛏️ แผนพักก่อนเข้ากะดึก {$shiftStartTonight->format('H:i')} น.: งีบ {$napStart->format('H:i')}–{$napEnd->format('H:i')} น. (1 Cycle 90 นาที จบก่อนเข้ากะ 90 นาที)",
                'note'           => 'หลีกเลี่ยงคาเฟอีนหลัง 14:00 น. หากตั้งใจงีบก่อนเข้าเวร',
            ];
        }

        $hasTimedShiftToday = $todayShift
            && empty($todayShift['is_all_day'])
            && ! empty($todayShift['end_time'])
            && $todayType !== 'off';

        if ($hasTimedShiftToday) {
            $endParsed = self::parseShiftCarbon((string) $todayShift['end_time'], (string) ($todayShift['end_formatted'] ?? '20:00'), $now);
            $clockOutToday = $now->copy()->setTime($endParsed->hour, $endParsed->minute, 0);
            $windDownMins = $clockOutToday->hour <= 20 ? 120 : 75;
            $bedStart = $clockOutToday->copy()->addMinutes($windDownMins);
            $bedEnd = $bedStart->copy()->addMinutes(15);
            $fallAsleep = $bedStart->copy()->addMinutes(15);

            if ($tomorrowTimedMorning) {
                $tmrwStart = self::parseShiftCarbon((string) $tomorrowShift['start_time'], (string) ($tomorrowShift['start_formatted'] ?? '08:00'), $now->copy()->addDay());
                $latestWake = $tmrwStart->copy()->subMinutes(90);
                $wake5 = $fallAsleep->copy()->addMinutes(450);
                if ($wake5->gt($latestWake)) {
                    $wake5 = $latestWake;
                    $bedStart = $wake5->copy()->subMinutes(465);
                    if ($bedStart->lt($clockOutToday->copy()->addMinutes(90))) {
                        $bedStart = $clockOutToday->copy()->addMinutes(90);
                    }
                    $bedEnd = $bedStart->copy()->addMinutes(15);
                }

                return [
                    'mode'           => 'post_shift_work_tomorrow',
                    'context_label'  => "หลังเลิกงาน {$clockOutToday->format('H:i')} น. (พรุ่งนี้เข้ากะ {$tmrwStart->format('H:i')} น.)",
                    'bedtime_window' => "{$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น.",
                    'wake_time'      => "{$wake5->format('H:i')} น.",
                    'cycles_label'   => '5 Cycles (7.5 ชม.)',
                    'cutoff_time'    => $bedStart->copy()->addMinutes(45)->format('H:i') . ' น.',
                    'short_line'     => "🛏️ เวลานอนหลังเลิกงาน ({$clockOutToday->format('H:i')} น.): {$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น. → ตื่น {$wake5->format('H:i')} น. (5 Cycles · 7.5 ชม. ก่อนเข้ากะ {$tmrwStart->format('H:i')} น.)",
                    'note'           => 'เผื่อเวลาเดินทางและ Wind-down หลังเลิกงาน 1.5–2 ชม. ก่อนขึ้นเตียง',
                ];
            }

            $useSixCycles = $hasSleepDebt && ($tomorrowType === 'off' || $tomorrowShift === null);
            $cyclesMin = $useSixCycles ? 540 : 450;
            $cyclesLabel = $useSixCycles ? '6 Cycles · 9 ชม. (ชดเชยหนี้การนอน)' : '5 Cycles · 7.5 ชม.';
            $wakeTarget = $fallAsleep->copy()->addMinutes($cyclesMin);
            $altWake5 = $fallAsleep->copy()->addMinutes(450);
            $cutoff = ($useSixCycles && $nextMorningShift) ? '23:30 น.' : $bedStart->copy()->addMinutes(60)->format('H:i') . ' น.';
            $ctxTomorrowNote = $tomorrowType === 'off' ? 'พรุ่งนี้วันหยุด' : 'พรุ่งนี้ไม่มีกะเช้าด่วน';

            return [
                'mode'           => 'post_shift_recovery',
                'context_label'  => "หลังเลิกงาน {$clockOutToday->format('H:i')} น. ({$ctxTomorrowNote})",
                'bedtime_window' => "{$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น.",
                'wake_time'      => "{$wakeTarget->format('H:i')} น." . ($useSixCycles ? " (หรือ {$altWake5->format('H:i')} น. สำหรับ 5 Cycles)" : ''),
                'cycles_label'   => $cyclesLabel,
                'cutoff_time'    => $cutoff,
                'short_line'     => "🛏️ เวลานอนหลังเลิกงาน ({$clockOutToday->format('H:i')} น.): {$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น. → ตื่น {$wakeTarget->format('H:i')} น. ({$cyclesLabel}; ไม่เกิน {$cutoff})",
                'note'           => 'งดคาเฟอีน/มื้อหนักหลังเลิกงาน 30 นาที และวางหน้าจอ 15 นาทีก่อนนอน',
            ];
        }

        if ($tomorrowTimedMorning) {
            $tmrwStart = self::parseShiftCarbon((string) $tomorrowShift['start_time'], (string) ($tomorrowShift['start_formatted'] ?? '08:00'), $now->copy()->addDay());
            $wake = $tmrwStart->copy()->subMinutes(105);
            $bedStart = $wake->copy()->subMinutes(465);
            $bedEnd = $bedStart->copy()->addMinutes(15);

            return [
                'mode'           => 'rest_before_morning',
                'context_label'  => "คืนนี้ (พรุ่งนี้มีกะ {$tmrwStart->format('H:i')} น.)",
                'bedtime_window' => "{$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น.",
                'wake_time'      => "{$wake->format('H:i')} น.",
                'cycles_label'   => '5 Cycles (7.5 ชม.)',
                'cutoff_time'    => $bedEnd->copy()->addMinutes(30)->format('H:i') . ' น.',
                'short_line'     => "🛏️ แผนเข้านอนคืนนี้: {$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น. → ตื่น {$wake->format('H:i')} น. (5 Cycles · 7.5 ชม. ก่อนเข้ากะ {$tmrwStart->format('H:i')} น.)",
                'note'           => 'คุมเวลาตื่นให้พร้อมก่อนเข้าเวร 90–105 นาที',
            ];
        }

        $bedStart = $now->copy()->setTime(22, 30, 0);
        $bedEnd = $now->copy()->setTime(23, 0, 0);
        $cyclesMin = $hasSleepDebt ? 540 : 450;
        $cyclesLabel = $hasSleepDebt ? '6 Cycles · 9 ชม. (ฟื้นฟูหนี้การนอน)' : '5 Cycles · 7.5 ชม.';
        $wakeTarget = $bedStart->copy()->addMinutes(15 + $cyclesMin);

        return [
            'mode'           => 'circadian_recovery',
            'context_label'  => $todayType === 'off' ? 'วันหยุดฟื้นฟูร่างกาย' : 'แผนเข้านอนมาตรฐาน',
            'bedtime_window' => "{$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น.",
            'wake_time'      => "{$wakeTarget->format('H:i')} น.",
            'cycles_label'   => $cyclesLabel,
            'cutoff_time'    => '23:30 น.',
            'short_line'     => "🛏️ แผนเข้านอนคืนนี้: {$bedStart->format('H:i')}–{$bedEnd->format('H:i')} น. → ตื่น {$wakeTarget->format('H:i')} น. ({$cyclesLabel}; ไม่เกิน 23:30 น.)",
            'note'           => 'รักษาวงจรการนอนคงที่เพื่อเตรียมรอบกะถัดไป',
        ];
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

    private static function dispatchThrottledNotification(array $alert, ?array $bedtimePlan = null): array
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
            $bedtimePlan['short_line'] ?? null,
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
