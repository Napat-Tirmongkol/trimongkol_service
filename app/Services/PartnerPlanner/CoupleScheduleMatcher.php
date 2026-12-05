<?php

namespace App\Services\PartnerPlanner;

use App\Http\Controllers\Portfolio\GoogleCalendarController;
use App\Models\PartnerPlanner\PlannerItem;
use App\Models\PartnerPlanner\PlannerProfile;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CoupleScheduleMatcher
{
    private const DAY_START_MIN = 540;  // 09:00
    private const DAY_END_MIN = 1320;   // 22:00
    private const MIN_OVERLAP_MIN = 45;

    /**
     * Build a 7-day schedule comparison between Folk's cached Google Calendar shifts
     * and the partner's planner items.
     *
     * @param  array<string, mixed>|null  $shiftSummaryOverride
     * @return array<string, mixed>
     */
    public function buildMatchWindow(
        PlannerProfile $profile,
        Carbon $startDate,
        int $days = 7,
        ?array $shiftSummaryOverride = null
    ): array {
        $tz = 'Asia/Bangkok';
        $start = $startDate->copy()->timezone($tz)->startOfDay();
        $end = $start->copy()->addDays($days - 1)->endOfDay();

        $shiftSummary = $shiftSummaryOverride ?? GoogleCalendarController::getShiftSummary();
        $events = collect($shiftSummary['upcoming'] ?? []);
        if (! empty($shiftSummary['today_shifts']) && is_array($shiftSummary['today_shifts'])) {
            $events = $events->merge($shiftSummary['today_shifts']);
        }
        if (! empty($shiftSummary['tomorrow_shifts']) && is_array($shiftSummary['tomorrow_shifts'])) {
            $events = $events->merge($shiftSummary['tomorrow_shifts']);
        }

        $partnerItems = PlannerItem::query()
            ->where('profile_id', $profile->id)
            ->whereBetween('plan_date', [$start->toDateString(), $end->toDateString()])
            ->where('is_done', false)
            ->get()
            ->groupBy(fn (PlannerItem $item) => $item->plan_date?->toDateString());

        $hasAnyScheduleData = ($shiftSummary['total_cached'] ?? 0) > 0 || $events->isNotEmpty();

        $dayCards = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $dateStr = $day->toDateString();

            $folkShiftsForDay = $this->eventsForDate($events, $day, $tz);
            $folkBusy = $this->folkBusyIntervals($folkShiftsForDay, $tz);
            $folkFree = $hasAnyScheduleData
                ? $this->subtractBusy([self::DAY_START_MIN, self::DAY_END_MIN], $folkBusy)
                : [];

            /** @var Collection<int, PlannerItem> $itemsForDay */
            $itemsForDay = $partnerItems->get($dateStr, collect());
            $partnerBusy = $this->partnerBusyIntervals($itemsForDay);
            $partnerFree = $this->subtractBusy([self::DAY_START_MIN, self::DAY_END_MIN], $partnerBusy);

            $overlaps = $hasAnyScheduleData ? $this->intersectIntervals($folkFree, $partnerFree) : [];

            $heroShift = $this->pickHeroShift($folkShiftsForDay);

            $dayCards[$dateStr] = [
                'date' => $dateStr,
                'folk_shift' => $heroShift,
                'folk_shifts_count' => count($folkShiftsForDay),
                'folk_free_slots' => array_map([$this, 'formatInterval'], $folkFree),
                'partner_free_slots' => array_map([$this, 'formatInterval'], $partnerFree),
                'matched_slots' => array_map([$this, 'formatInterval'], $overlaps),
                'has_match' => count($overlaps) > 0,
                'is_full_day_off' => ($heroShift['type'] ?? null) === 'off',
            ];
        }

        return [
            'is_calendar_connected' => (bool) ($shiftSummary['is_connected'] ?? false),
            'has_schedule_data' => $hasAnyScheduleData,
            'last_synced' => $shiftSummary['last_synced'] ?? null,
            'days' => $dayCards,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $events
     * @return array<int, array<string, mixed>>
     */
    private function eventsForDate(Collection $events, Carbon $day, string $tz): array
    {
        $dayStart = $day->copy()->startOfDay();
        $dayEnd = $day->copy()->endOfDay();
        $seen = [];
        $matched = [];

        foreach ($events as $ev) {
            if (! is_array($ev) || empty($ev['start_time']) || empty($ev['end_time'])) {
                continue;
            }
            $key = ($ev['title'] ?? '') . '|' . $ev['start_time'];
            if (isset($seen[$key])) {
                continue;
            }

            try {
                $s = Carbon::parse((string) $ev['start_time'])->timezone($tz);
                $e = Carbon::parse((string) $ev['end_time'])->timezone($tz);
                if ($s->lte($dayEnd) && $e->gte($dayStart)) {
                    $seen[$key] = true;
                    $matched[] = $ev;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $matched;
    }

    /**
     * @param  array<int, array<string, mixed>>  $shifts
     * @return array<int, array{0:int, 1:int}>
     */
    private function folkBusyIntervals(array $shifts, string $tz): array
    {
        $busy = [];

        foreach ($shifts as $s) {
            $type = $s['type'] ?? 'event';
            if ($type === 'off') {
                continue;
            }
            if ($type === 'morning' || $type === 'day') {
                $busy[] = [480, 1050]; // 08:00 - 17:30
                continue;
            }
            if ($type === 'afternoon') {
                $busy[] = [810, 1380]; // 13:30 - 23:00
                continue;
            }
            if ($type === 'night') {
                $busy[] = [510, 960];  // Daytime sleep/recovery 08:30 - 16:00
                $busy[] = [1170, 1440]; // Night shift prep/duty 19:30 - 24:00
                continue;
            }
            if ($type === 'wfh') {
                $busy[] = [540, 720];  // 09:00 - 12:00
                $busy[] = [780, 1050]; // 13:00 - 17:30 (lunch & evening free)
                continue;
            }

            if (empty($s['is_all_day'])) {
                try {
                    $start = Carbon::parse((string) $s['start_time'])->timezone($tz);
                    $end = Carbon::parse((string) $s['end_time'])->timezone($tz);
                    $sMin = $start->hour * 60 + $start->minute;
                    $eMin = $end->hour * 60 + $end->minute;
                    if ($eMin > $sMin) {
                        $busy[] = [$sMin, $eMin];
                    }
                } catch (\Throwable) {
                    // ignore malformed timestamps
                }
            }
        }

        return $this->mergeIntervals($busy);
    }

    /**
     * @param  Collection<int, PlannerItem>  $items
     * @return array<int, array{0:int, 1:int}>
     */
    private function partnerBusyIntervals(Collection $items): array
    {
        $busy = [];
        foreach ($items as $item) {
            $sMin = $this->parseHHMM($item->start_time);
            if ($sMin === null) {
                continue;
            }
            $eMin = $this->parseHHMM($item->end_time) ?? ($sMin + 60);
            if ($eMin > $sMin) {
                $busy[] = [$sMin, $eMin];
            }
        }

        return $this->mergeIntervals($busy);
    }

    private function parseHHMM(?string $hhmm): ?int
    {
        if (! $hhmm || ! preg_match('/^(\d{2}):(\d{2})$/', trim($hhmm), $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + ((int) $m[2]);
    }

    /**
     * @param  array{0:int, 1:int}  $window
     * @param  array<int, array{0:int, 1:int}>  $busy
     * @return array<int, array{0:int, 1:int}>
     */
    public function subtractBusy(array $window, array $busy): array
    {
        $free = [$window];
        foreach ($this->mergeIntervals($busy) as [$bStart, $bEnd]) {
            $next = [];
            foreach ($free as [$fStart, $fEnd]) {
                if ($bEnd <= $fStart || $bStart >= $fEnd) {
                    $next[] = [$fStart, $fEnd];
                    continue;
                }
                if ($bStart > $fStart) {
                    $next[] = [$fStart, $bStart];
                }
                if ($bEnd < $fEnd) {
                    $next[] = [$bEnd, $fEnd];
                }
            }
            $free = $next;
        }

        return array_values(array_filter($free, fn ($iv) => ($iv[1] - $iv[0]) >= self::MIN_OVERLAP_MIN));
    }

    /**
     * @param  array<int, array{0:int, 1:int}>  $a
     * @param  array<int, array{0:int, 1:int}>  $b
     * @return array<int, array{0:int, 1:int}>
     */
    public function intersectIntervals(array $a, array $b): array
    {
        $out = [];
        foreach ($a as [$aStart, $aEnd]) {
            foreach ($b as [$bStart, $bEnd]) {
                $start = max($aStart, $bStart);
                $end = min($aEnd, $bEnd);
                if (($end - $start) >= self::MIN_OVERLAP_MIN) {
                    $out[] = [$start, $end];
                }
            }
        }

        return $this->mergeIntervals($out);
    }

    /**
     * @param  array<int, array{0:int, 1:int}>  $intervals
     * @return array<int, array{0:int, 1:int}>
     */
    private function mergeIntervals(array $intervals): array
    {
        if (empty($intervals)) {
            return [];
        }

        usort($intervals, fn ($x, $y) => $x[0] <=> $y[0]);
        $merged = [$intervals[0]];
        foreach (array_slice($intervals, 1) as [$s, $e]) {
            $lastIdx = count($merged) - 1;
            if ($s <= $merged[$lastIdx][1]) {
                $merged[$lastIdx][1] = max($merged[$lastIdx][1], $e);
            } else {
                $merged[] = [$s, $e];
            }
        }

        return $merged;
    }

    /**
     * @param  array{0:int, 1:int}  $interval
     * @return array{start:string, end:string, minutes:int, label:string}
     */
    private function formatInterval(array $interval): array
    {
        [$s, $e] = $interval;
        $startStr = sprintf('%02d:%02d', intdiv($s, 60), $s % 60);
        $endStr = sprintf('%02d:%02d', intdiv($e, 60), $e % 60);
        $mins = $e - $s;
        $hrs = intdiv($mins, 60);
        $rem = $mins % 60;
        $dur = $hrs > 0
            ? ($rem > 0 ? "{$hrs} ชม. {$rem} นาที" : "{$hrs} ชม.")
            : "{$rem} นาที";

        return [
            'start' => $startStr,
            'end' => $endStr,
            'minutes' => $mins,
            'label' => "{$startStr}–{$endStr} ({$dur})",
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $shifts
     * @return array<string, mixed>|null
     */
    private function pickHeroShift(array $shifts): ?array
    {
        if (empty($shifts)) {
            return null;
        }

        $priority = [
            'night' => 100,
            'morning' => 90,
            'day' => 90,
            'afternoon' => 80,
            'wfh' => 70,
            'off' => 50,
            'event' => 10,
        ];

        usort($shifts, function ($a, $b) use ($priority) {
            return ($priority[$b['type'] ?? 'event'] ?? 0) <=> ($priority[$a['type'] ?? 'event'] ?? 0);
        });

        return $shifts[0];
    }
}
