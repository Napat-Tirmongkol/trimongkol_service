<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Models\Portfolio\HealthMetric;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Portfolio\SocShiftHealthAdvisor;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class HealthDashboardController extends Controller
{
    private function resolvePortfolioUserId(): int
    {
        $allowed = (array) config('portfolio.allowed_emails', []);
        $primaryEmail = !empty($allowed) ? strtolower($allowed[0]) : null;
        if ($primaryEmail) {
            $owner = User::where('email', $primaryEmail)->first();
            if ($owner) {
                return $owner->id;
            }
        }
        return (int) (auth()->id() ?? 1);
    }

    public function index(): View
    {
        return view('portfolio.health', $this->buildHealthContext($this->resolvePortfolioUserId()));
    }

    /** Assemble dashboard health, readiness, and SOC shift radar context for a user. */
    private function buildHealthContext(int $userId): array
    {
        $metrics = collect();
        if (Schema::hasTable('portfolio_health_metrics')) {
            $metrics = HealthMetric::query()
                ->where('user_id', $userId)
                ->orderBy('date', 'asc')
                ->get();
        }

        $latest = $metrics->last();
        $recordsDesc = $metrics->sortByDesc('date');

        // Aggregated 30-Day Metrics
        $totalDays = $metrics->count();
        $totalSteps = $metrics->sum('steps');
        $avgSteps = $totalDays > 0 ? round($totalSteps / $totalDays) : 0;
        $maxStepDay = $metrics->sortByDesc('steps')->first();

        // Sleep calculations (ignore <= 15 min sync artifacts)
        $validSleep = $metrics->whereNotNull('sleep_minutes')->where('sleep_minutes', '>', 15);
        $avgSleepMin = $validSleep->count() > 0 ? round($validSleep->avg('sleep_minutes')) : 0;
        $avgDeepMin = $validSleep->count() > 0 ? round($validSleep->avg('deep_sleep_minutes')) : 0;
        $avgRemMin = $validSleep->count() > 0 ? round($validSleep->avg('rem_sleep_minutes')) : 0;

        // Heart Rate calculations
        $validHr = $metrics->whereNotNull('heart_rate_avg')->where('heart_rate_avg', '>', 0);
        $avgHr = $validHr->count() > 0 ? round($validHr->avg('heart_rate_avg')) : 0;
        $validResting = $metrics->whereNotNull('resting_heart_rate')->where('resting_heart_rate', '>', 0);
        $avgRestingHr = $validResting->count() > 0 ? round($validResting->avg('resting_heart_rate')) : 0;

        // Calories & Distance
        $totalCalories = $metrics->sum('active_calories');
        $avgCalories = $totalDays > 0 ? round($totalCalories / $totalDays) : 0;
        $totalDistanceKm = round($metrics->sum('distance_meters') / 1000, 1);

        // Chart Data formatting for 30-day graphs
        $chartLabels = [];
        $chartSteps = [];
        $chartSleep = [];
        $chartHr = [];

        foreach ($metrics->take(-30) as $m) {
            $chartLabels[] = Carbon::parse($m->date)->format('d/m');
            $chartSteps[] = (int) ($m->steps ?? 0);
            $chartSleep[] = ($m->sleep_minutes && $m->sleep_minutes > 15) ? round($m->sleep_minutes / 60, 1) : 0;
            $chartHr[] = (int) ($m->resting_heart_rate ?: $m->heart_rate_avg ?: 0);
        }

        // Google Calendar SOC Shift Roster Integration
        $calendarSummary = GoogleCalendarController::getShiftSummary();
        $todayShift = $calendarSummary['today_shift'] ?? null;
        $tomorrowShift = $calendarSummary['tomorrow_shift'] ?? null;
        $shiftFatigueAlert = null;

        // Samsung Energy Score-style Readiness Calculation (100 pts across 4 pillars)
        $latestSleepMetric = $metrics->filter(fn ($m) => ($m->sleep_minutes ?? 0) > 15)->last();
        $recentSleep = $latestSleepMetric ? (int) $latestSleepMetric->sleep_minutes : (int) $avgSleepMin;

        // 1. Sleep Recovery (40 pts = 25 duration + 15 restorative stages)
        if ($recentSleep > 0) {
            $sleepDurationPts = (int) min(25, round(($recentSleep / 450) * 25));
            if ($recentSleep > 570) {
                $sleepDurationPts = max(18, $sleepDurationPts - (int) floor(($recentSleep - 570) / 30));
            }
            $deepMin = (int) ($latestSleepMetric?->deep_sleep_minutes ?? $avgDeepMin);
            $remMin = (int) ($latestSleepMetric?->rem_sleep_minutes ?? $avgRemMin);
            if ($deepMin > 0 || $remMin > 0) {
                $restorativeRatio = ($deepMin + $remMin) / max(1, $recentSleep);
                $sleepStagePts = (int) min(15, round(($restorativeRatio / 0.35) * 15));
            } else {
                $sleepStagePts = (int) round(($sleepDurationPts / 25) * 15);
            }
            $sleepScore = $sleepDurationPts + $sleepStagePts;
        } else {
            $sleepScore = 24;
        }

        // 2. Heart & Oxygen Recovery (30 pts = 20 HR baseline delta + 10 SpO2)
        $latestHr = (int) ($latest?->resting_heart_rate ?: $latest?->heart_rate_avg ?: 0);
        $baselineHr = (int) ($avgRestingHr ?: $avgHr ?: 72);
        if ($latestHr > 0 && $baselineHr > 0) {
            $hrDelta = $baselineHr - $latestHr; // positive = calmer / better recovered
            $hrPts = (int) max(4, min(20, round(14 + ($hrDelta / 2))));
        } else {
            $hrPts = 14;
        }

        $latestSpo2 = (float) ($latest?->spo2_avg ?? 0);
        if ($latestSpo2 >= 96) {
            $spo2Pts = 10;
        } elseif ($latestSpo2 >= 94) {
            $spo2Pts = 8;
        } elseif ($latestSpo2 >= 91) {
            $spo2Pts = 5;
        } elseif ($latestSpo2 > 0) {
            $spo2Pts = 2;
        } else {
            $spo2Pts = 8;
        }
        $recoveryScore = $hrPts + $spo2Pts;

        // 3. Activity Balance (20 pts = 12 steps + 8 active calories)
        $latestSteps = (int) ($latest?->steps ?: $avgSteps);
        $latestCal = (float) ($latest?->active_calories ?: $avgCalories);
        $stepPts = (int) min(12, round(($latestSteps / 6000) * 12));
        if ($latestSteps > 18000) {
            $stepPts = max(8, $stepPts - 2);
        }
        $calPts = (int) min(8, round(($latestCal / 300) * 8));
        $activityScore = $stepPts + $calPts;

        // 4. Shift Load & Circadian Alignment (10 pts) via Watch 7 <-> SOC Calendar advisor
        $shiftEval = SocShiftHealthAdvisor::evaluateForUser($userId, $calendarSummary);
        $shiftScore = (int) ($shiftEval['shift_score'] ?? 8);
        $shiftFatigueAlert = $shiftEval['alert'] ?? null;
        $bedtimePlan = $shiftEval['bedtime_plan'] ?? null;
        $shiftAlertSnapshot = SocShiftHealthAdvisor::getLatestSnapshot();
        $activeAlertChannels = SocShiftHealthAdvisor::activeChannelNames();
        $healthDiscordWebhook = DiscordNotifier::healthWebhook();

        $readinessScore = (int) max(25, min(99, $sleepScore + $recoveryScore + $activityScore + $shiftScore));
        $lifestylePlan = SocShiftHealthAdvisor::buildDailyLifestylePlan(
            $calendarSummary,
            is_array($shiftEval['sleep_summary'] ?? null) ? $shiftEval['sleep_summary'] : [],
            $latest?->steps !== null ? (int) $latest->steps : null,
            $readinessScore
        );

        $readinessMeta = match (true) {
            $readinessScore >= 85 => [
                'label'      => 'พลังงานเต็มหลอด พร้อมลุยหนัก',
                'badgeClass' => 'bg-emerald-500/20 text-emerald-400',
                'textClass'  => 'text-emerald-300',
            ],
            $readinessScore >= 70 => [
                'label'      => 'สมดุลดี พร้อมทำงานปกติ',
                'badgeClass' => 'bg-cyan-500/20 text-cyan-400',
                'textClass'  => 'text-cyan-300',
            ],
            $readinessScore >= 55 => [
                'label'      => 'เริ่มล้า ควรพักผ่อนเพิ่ม',
                'badgeClass' => 'bg-amber-500/20 text-amber-400',
                'textClass'  => 'text-amber-300',
            ],
            default => [
                'label'      => 'พลังงานต่ำ ระวังอาการล้า',
                'badgeClass' => 'bg-rose-500/20 text-rose-400',
                'textClass'  => 'text-rose-300',
            ],
        };
        $readinessMeta['breakdown'] = [
            'sleep'    => ['score' => $sleepScore, 'max' => 40, 'label' => 'นอน'],
            'recovery' => ['score' => $recoveryScore, 'max' => 30, 'label' => 'หัวใจ/SpO2'],
            'activity' => ['score' => $activityScore, 'max' => 20, 'label' => 'กิจกรรม'],
            'shift'    => ['score' => $shiftScore, 'max' => 10, 'label' => 'กะงาน'],
        ];

        $lastSyncedAt = $metrics->isNotEmpty()
            ? $metrics->pluck('updated_at')
                ->filter()
                ->map(fn ($ts) => $ts instanceof Carbon
                    ? $ts->copy()->timezone('Asia/Bangkok')
                    : Carbon::parse((string) $ts)->timezone('Asia/Bangkok'))
                ->sortByDesc(fn (Carbon $ts) => $ts->getTimestamp())
                ->first()
            : null;
        $lastSyncedAtRelative = $lastSyncedAt?->copy()->locale('th')->diffForHumans();

        return compact(
            'latest',
            'recordsDesc',
            'totalDays',
            'totalSteps',
            'avgSteps',
            'maxStepDay',
            'avgSleepMin',
            'avgDeepMin',
            'avgRemMin',
            'avgHr',
            'avgRestingHr',
            'totalCalories',
            'avgCalories',
            'totalDistanceKm',
            'chartLabels',
            'chartSteps',
            'chartSleep',
            'chartHr',
            'readinessScore',
            'readinessMeta',
            'calendarSummary',
            'todayShift',
            'tomorrowShift',
            'shiftFatigueAlert',
            'bedtimePlan',
            'lifestylePlan',
            'shiftAlertSnapshot',
            'activeAlertChannels',
            'healthDiscordWebhook',
            'lastSyncedAt',
            'lastSyncedAtRelative'
        );
    }

    /** Save Folk's personal Health/Shift Discord webhook URL in Portfolio settings. */
    public function updateDiscord(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'health_discord_webhook' => ['nullable', 'url', 'max:300'],
        ]);

        Setting::updateOrCreate(
            ['key' => 'health.discord_webhook'],
            ['value' => trim($data['health_discord_webhook'] ?? '')]
        );

        return back()->with('status', __('app.admin.notifications.health_discord_saved'));
    }

    /** Send a live test ping to Folk's personal Health/Shift Discord webhook. */
    public function testDiscord(): RedirectResponse
    {
        return $this->redirectWithDiscordResult(
            DiscordNotifier::sendHealth(__('app.admin.notifications.health_discord_test_message', [
                'app' => config('app.name'),
            ])),
            __('app.admin.notifications.discord_test_ok')
        );
    }

    /** Refresh Google Calendar if connected and send a real live SOC shift & health summary to Discord. */
    public function sendReport(): RedirectResponse
    {
        GoogleCalendarController::refreshIfConnected();
        $ctx = $this->buildHealthContext($this->resolvePortfolioUserId());

        return $this->redirectWithDiscordResult(
            DiscordNotifier::sendHealthEmbed(self::buildLiveDiscordEmbed($ctx)),
            __('app.admin.notifications.health_discord_report_ok')
        );
    }

    private function redirectWithDiscordResult(array $result, string $successMessage): RedirectResponse
    {
        [$ok, $message] = $result;

        return $ok
            ? back()->with('status', $successMessage)
            : back()->with('error', __('app.admin.notifications.discord_test_fail', [
                'error' => DiscordNotifier::translateError($message),
            ]));
    }

    /** Build a structured, cleanly spaced Discord Embed card from real Watch 7 & Calendar data. */
    public static function buildLiveDiscordEmbed(array $ctx): array
    {
        $fmtShift = static function (?array $shift): string {
            if (! $shift) {
                return 'ยังไม่มีข้อมูลกะ';
            }
            $title = $shift['title'] ?? ($shift['label'] ?? 'กะทำงาน');
            $window = SocShiftHealthAdvisor::formatShiftWindow($shift, '00:00', '23:59');

            return "**{$title}** ({$window})";
        };

        $latest = $ctx['latest'] ?? null;
        $sleepMin = (int) ($latest?->sleep_minutes ?? ($ctx['freshSleepMinutes'] ?? 0));
        $avgSleepMin = (int) ($ctx['avgSleepMin'] ?? ($ctx['avgSleep'] ?? 0));
        $sleepShort = $sleepMin > 15 ? round($sleepMin / 60, 1) . ' ชม.' : 'ยังไม่มีข้อมูล';
        $avgShort = $avgSleepMin > 15 ? round($avgSleepMin / 60, 1) . ' ชม.' : '—';
        $stepsText = $latest ? number_format((int) ($latest->steps ?? 0)) . ' ก้าว' : '—';
        $hrVal = (int) ($latest?->resting_heart_rate ?: $latest?->heart_rate_avg ?: 0);
        $hrText = $hrVal > 0 ? "{$hrVal} bpm" : '—';
        $syncText = ! empty($ctx['lastSyncedAt']) ? 'ซิงก์ ' . $ctx['lastSyncedAt']->format('d/m H:i น.') : 'ยังไม่ซิงก์ Watch 7';

        $upcomingNight = collect($ctx['calendarSummary']['upcoming'] ?? [])
            ->first(fn ($s) => ($s['type'] ?? '') === 'night');
        $shiftLines = [
            '• **วันนี้:** ' . $fmtShift($ctx['todayShift'] ?? null),
            '• **พรุ่งนี้:** ' . $fmtShift($ctx['tomorrowShift'] ?? null),
        ];
        if (is_array($upcomingNight) && ! empty($upcomingNight['start_time'])) {
            $nightDate = Carbon::parse($upcomingNight['start_time'])->timezone('Asia/Bangkok')->format('d/m');
            $shiftLines[] = "• **กะดึกถัดไป:** {$nightDate} — " . $fmtShift($upcomingNight);
        }

        $score = (int) ($ctx['readinessScore'] ?? 0);
        $scoreLabel = (string) ($ctx['readinessMeta']['label'] ?? '');
        $scoreEmoji = $score < 45 ? '🔴' : ($score < 65 ? '🟡' : '🟢');
        $color = $score < 45 ? 0xEF4444 : ($score < 65 ? 0xF59E0B : 0x10B981);
        $healthUrl = SocShiftHealthAdvisor::resolveHealthUrl();

        $fields = [
            [
                'name'   => '📅 ตารางกะงาน',
                'value'  => implode("\n", $shiftLines),
                'inline' => false,
            ],
            [
                'name'   => '💤 Watch 7',
                'value'  => "• **นอนล่าสุด:** {$sleepShort}\n• **เฉลี่ย 3 วัน:** {$avgShort}\n• **เดิน / HR:** {$stepsText} · {$hrText}",
                'inline' => true,
            ],
        ];

        $bedtimePlan = is_array($ctx['bedtimePlan'] ?? null) ? $ctx['bedtimePlan'] : null;
        if ($bedtimePlan && ! empty($bedtimePlan['bedtime_window'])) {
            $wakeShort = preg_replace('/\s*\(.*$/u', '', (string) ($bedtimePlan['wake_time'] ?? '-'));
            $fields[] = [
                'name'   => '🛏️ แผนเข้านอนคืนนี้',
                'value'  => "• **เข้านอน:** **{$bedtimePlan['bedtime_window']}**\n• **ตื่นเป้า:** **{$wakeShort}**\n• **ห้ามเกิน:** " . ($bedtimePlan['cutoff_time'] ?? '-'),
                'inline' => true,
            ];
        }

        foreach (SocShiftHealthAdvisor::formatLifestyleEmbedFields($ctx['lifestylePlan'] ?? null) as $field) {
            $fields[] = $field;
        }

        $alert = $ctx['shiftFatigueAlert'] ?? null;
        if (is_array($alert) && ! empty($alert['message'])) {
            $rec = (string) ($alert['recommended_action'] ?? '');
            $focusText = "⚡ **{$alert['title']}** — {$alert['message']}" . ($rec !== '' ? "\n↳ {$rec}" : '');
        } elseif (! empty($ctx['readinessMeta']['advice'])) {
            $focusText = (string) $ctx['readinessMeta']['advice'];
        } elseif ($sleepMin > 15 && $sleepMin < 420) {
            $focusText = 'คืนนี้พยายามเข้านอนให้ได้ ≥ 7 ชม. เพื่อชาร์จพลังก่อนเวรถัดไป';
        } else {
            $focusText = 'รักษาจังหวะการนอนและพักผ่อนให้สมดุลต่อเนื่อง';
        }

        $fields[] = [
            'name'   => '✅ โฟกัสวันนี้',
            'value'  => $focusText,
            'inline' => false,
        ];

        return [
            'title'       => '🛡️ SOC Health Radar · สรุปตารางกะ & สุขภาพ',
            'url'         => $healthUrl,
            'description' => "{$scoreEmoji} **Readiness {$score}/100** · {$scoreLabel}",
            'color'       => $color,
            'fields'      => $fields,
            'footer'      => ['text' => "{$syncText} · กดหัวข้อด้านบนเพื่อเปิดดูกราฟเต็ม"],
            'timestamp'   => Carbon::now('Asia/Bangkok')->toIso8601String(),
        ];
    }

    /** Format a clean spaced plain-text summary (LINE fallback / report preview). */
    public static function buildLiveDiscordReport(array $ctx): string
    {
        $fmtShift = static function (?array $shift): string {
            if (! $shift) {
                return 'ยังไม่มีข้อมูลกะ';
            }
            $title = $shift['title'] ?? ($shift['label'] ?? 'กะทำงาน');
            $window = SocShiftHealthAdvisor::formatShiftWindow($shift, '00:00', '23:59');

            return "{$title} ({$window})";
        };

        $latest = $ctx['latest'] ?? null;
        $sleepMin = (int) ($latest?->sleep_minutes ?? ($ctx['freshSleepMinutes'] ?? 0));
        $avgSleepMin = (int) ($ctx['avgSleepMin'] ?? ($ctx['avgSleep'] ?? 0));
        $sleepText = $sleepMin > 15
            ? round($sleepMin / 60, 1) . " ชม. ({$sleepMin} นาที)"
            : 'ยังไม่มีข้อมูลนอนล่าสุด';
        $avgText = $avgSleepMin > 15 ? ' · เฉลี่ยรวม ' . round($avgSleepMin / 60, 1) . ' ชม.' : '';
        $stepsText = $latest ? number_format((int) ($latest->steps ?? 0)) . ' ก้าว' : '—';
        $hrVal = (int) ($latest?->resting_heart_rate ?: $latest?->heart_rate_avg ?: 0);
        $hrText = $hrVal > 0 ? "{$hrVal} bpm" : '—';
        $syncText = ! empty($ctx['lastSyncedAt']) ? 'ซิงก์ ' . $ctx['lastSyncedAt']->format('d/m H:i น.') : 'ยังไม่ซิงก์ Watch 7';

        $upcomingNight = collect($ctx['calendarSummary']['upcoming'] ?? [])
            ->first(fn ($s) => ($s['type'] ?? '') === 'night');
        $nightLine = null;
        if (is_array($upcomingNight) && ! empty($upcomingNight['start_time'])) {
            $nightDate = Carbon::parse($upcomingNight['start_time'])->timezone('Asia/Bangkok')->format('d/m');
            $nightLine = "• กะดึกถัดไป: {$nightDate} — " . $fmtShift($upcomingNight);
        }

        $alert = $ctx['shiftFatigueAlert'] ?? null;
        if (is_array($alert) && ! empty($alert['message'])) {
            $rec = (string) ($alert['recommended_action'] ?? '');
            $adviceLine = "⚡ {$alert['title']} — {$alert['message']}";
            if ($rec !== '' && ! str_contains($adviceLine, $rec)) {
                $adviceLine .= "\n✅ แนะนำ: {$rec}";
            }
        } elseif ($sleepMin > 15 && $sleepMin < 420) {
            $adviceLine = '✅ แนะนำ: คืนนี้พยายามเข้านอนให้ได้ ≥ 7 ชม. เพื่อชาร์จพลังก่อนเวรถัดไป';
        } else {
            $adviceLine = '✅ สถานะปกติ: รักษาจังหวะการนอนและพักผ่อนให้สมดุลต่อเนื่อง';
        }

        $score = (int) ($ctx['readinessScore'] ?? 0);
        $scoreLabel = $ctx['readinessMeta']['label'] ?? '';
        $healthUrl = SocShiftHealthAdvisor::resolveHealthUrl();

        $bedtimeLine = is_array($ctx['bedtimePlan'] ?? null)
            ? ($ctx['bedtimePlan']['short_line'] ?? null)
            : null;
        $mealsLine = is_array($ctx['lifestylePlan'] ?? null)
            ? ($ctx['lifestylePlan']['meals_line'] ?? null)
            : null;
        $exerciseLine = is_array($ctx['lifestylePlan'] ?? null)
            ? ($ctx['lifestylePlan']['exercise_line'] ?? null)
            : null;

        return implode("\n\n", array_filter([
            "🛡️ **[SOC Health Radar] Readiness {$score}/100 · {$scoreLabel}**",
            implode("\n", array_filter([
                '📅 **ตารางกะ**',
                '• วันนี้: ' . $fmtShift($ctx['todayShift'] ?? null),
                '• พรุ่งนี้: ' . $fmtShift($ctx['tomorrowShift'] ?? null),
                $nightLine,
            ])),
            "💤 **Watch 7:** นอนล่าสุด {$sleepText}{$avgText} · เดิน {$stepsText} · HR {$hrText} ({$syncText})",
            implode("\n", array_filter([$bedtimeLine, $mealsLine, $exerciseLine])),
            $adviceLine,
            "🔗 ดูรายละเอียด: {$healthUrl}",
        ]));
    }
}
