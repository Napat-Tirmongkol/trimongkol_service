@php
    $weekDays = [];
    for ($i = 0; $i < 7; $i++) {
        $weekDays[] = $weekStart->copy()->addDays($i);
    }
    $prevMonth = $activeMonth->copy()->subMonth()->format('Y-m');
    $nextMonth = $activeMonth->copy()->addMonth()->format('Y-m');
    $predictedSet = array_flip($cycleSummary['predicted_dates'] ?? []);
    $fertileSet = array_flip($cycleSummary['fertile_dates'] ?? []);
@endphp

<div class="space-y-5">
    {{-- Calendar Top Bar --}}
    <div class="pp-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('partner-planner.index', ['date' => $dateStr, 'month' => $prevMonth, 'tab' => 'calendar']) }}"
               class="pp-btn-ghost py-1.5 px-2.5 text-xs">◀</a>
            <h2 class="text-base font-extrabold text-slate-800 px-1">{{ $thaiMonthHeading }}</h2>
            <a href="{{ route('partner-planner.index', ['date' => $dateStr, 'month' => $nextMonth, 'tab' => 'calendar']) }}"
               class="pp-btn-ghost py-1.5 px-2.5 text-xs">▶</a>
        </div>

        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-xl border p-0.5 bg-slate-50" style="border-color: var(--pp-border);">
                <button type="button" @click="calMode = 'week'"
                        :class="calMode === 'week' ? 'bg-white shadow-xs font-bold' : 'text-slate-500'"
                        class="rounded-lg px-3 py-1 text-xs cursor-pointer">รายสัปดาห์</button>
                <button type="button" @click="calMode = 'month'"
                        :class="calMode === 'month' ? 'bg-white shadow-xs font-bold' : 'text-slate-500'"
                        class="rounded-lg px-3 py-1 text-xs cursor-pointer">รายเดือน</button>
            </div>
            <button type="button"
                    @click="openItemModal({ item_type: 'appointment', plan_date: '{{ $dateStr }}', reminder_minutes: 30 })"
                    class="pp-btn-primary py-1.5 px-3 text-xs">
                + เพิ่มนัดหมาย
            </button>
        </div>
    </div>

    {{-- Week View --}}
    <div x-show="calMode === 'week'" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
        @foreach ($weekDays as $wDay)
            @php
                $wStr = $wDay->toDateString();
                $wItems = $calendarItems->get($wStr, collect());
                $wMatch = $coupleMatch['days'][$wStr] ?? null;
                $wShift = $wMatch['folk_shift'] ?? null;
                $wIsSelected = $wStr === $dateStr;
                $wLog = $monthDailyLogs->get($wStr);
                $wPeriod = ($wLog && $wLog->period_flow && $wLog->period_flow !== 'none') || isset($predictedSet[$wStr]);
            @endphp
            <div class="pp-card p-3 flex flex-col justify-between gap-2 {{ $wIsSelected ? 'ring-2' : '' }}"
                 style="--tw-ring-color: var(--pp-accent); {{ $wPeriod ? 'background-color: #fff5f8;' : '' }}">
                <div>
                    <div class="flex items-center justify-between gap-1 pb-2 border-b" style="border-color: var(--pp-border);">
                        <a href="{{ route('partner-planner.index', ['date' => $wStr, 'month' => $wDay->format('Y-m'), 'tab' => 'today']) }}"
                           class="text-xs font-extrabold {{ $wIsSelected ? '' : 'text-slate-800' }}"
                           style="{{ $wIsSelected ? 'color: var(--pp-accent-text);' : '' }}">
                            {{ $thaiDays[$wDay->dayOfWeek] }} {{ $wDay->day }}
                        </a>
                        @if ($wPeriod)
                            <span title="ช่วงรอบเดือน">🌷</span>
                        @endif
                    </div>

                    @if ($profile->share_folk_shifts && $wShift)
                        <div class="mt-2 rounded-lg px-2 py-1 text-[10px] font-bold" style="background-color: var(--pp-secondary-soft); color: var(--pp-secondary-text);">
                            โฟล์ค: {{ $wShift['icon'] ?? '📌' }} {{ $wShift['label'] ?? '' }}
                        </div>
                    @endif

                    <div class="mt-2 space-y-1.5">
                        @forelse ($wItems as $wi)
                            @php $pal = $wi->colorPalette(); @endphp
                            <div class="rounded-lg px-2 py-1 text-[11px] border"
                                 style="background-color: {{ $pal['bg'] }}; border-color: {{ $pal['border'] }}; color: {{ $pal['text'] }};">
                                @if ($wi->start_time)
                                    <span class="font-bold tabular-nums">{{ $wi->start_time }}</span>
                                @endif
                                <span class="{{ $wi->is_done ? 'line-through opacity-60' : 'font-semibold' }}">{{ $wi->title }}</span>
                            </div>
                        @empty
                            <div class="text-[11px] text-slate-400 py-2 text-center">ยังว่างอยู่ ✨</div>
                        @endforelse
                    </div>
                </div>

                @if ($wMatch && $wMatch['has_match'])
                    <div class="text-[10px] font-bold pt-1.5 border-t" style="border-color: var(--pp-border); color: var(--pp-accent-text);">
                        💕 ว่างตรงกัน {{ $wMatch['matched_slots'][0]['start'] }}–{{ $wMatch['matched_slots'][0]['end'] }}
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Month View --}}
    <div x-show="calMode === 'month'" x-cloak class="pp-card p-4 space-y-3">
        <div class="pp-calendar-grid text-center text-xs font-bold text-slate-500">
            @foreach (['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'] as $dHead)
                <div class="py-1">{{ $dHead }}</div>
            @endforeach
        </div>

        <div class="pp-calendar-grid">
            @php $cursor = $calStart->copy(); @endphp
            @while ($cursor->lte($calEnd))
                @php
                    $cStr = $cursor->toDateString();
                    $cItems = $calendarItems->get($cStr, collect());
                    $cInMonth = $cursor->month === $activeMonth->month;
                    $cSelected = $cStr === $dateStr;
                    $cLog = $monthDailyLogs->get($cStr);
                    $cHasPeriod = ($cLog && $cLog->period_flow && $cLog->period_flow !== 'none') || isset($predictedSet[$cStr]);
                    $cIsFertile = isset($fertileSet[$cStr]);
                @endphp
                <a href="{{ route('partner-planner.index', ['date' => $cStr, 'month' => $activeMonth->format('Y-m'), 'tab' => 'today']) }}"
                   class="pp-cal-cell {{ $cInMonth ? '' : 'is-outside' }} {{ $cSelected ? 'is-selected' : '' }} {{ $cHasPeriod ? 'is-period' : '' }}">
                    <div class="flex items-center justify-between text-xs font-bold">
                        <span class="tabular-nums {{ $cStr === $todayStr ? 'underline' : '' }}">{{ $cursor->day }}</span>
                        <span>
                            @if ($cHasPeriod) 🌷 @elseif ($cIsFertile) 🌸 @endif
                        </span>
                    </div>
                    <div class="space-y-0.5 mt-1 overflow-hidden">
                        @foreach ($cItems->take(2) as $ci)
                            @php $pal = $ci->colorPalette(); @endphp
                            <div class="truncate rounded px-1 py-0.5 text-[10px] font-semibold"
                                 style="background-color: {{ $pal['bg'] }}; color: {{ $pal['text'] }};">
                                {{ $ci->start_time ? $ci->start_time.' ' : '' }}{{ $ci->title }}
                            </div>
                        @endforeach
                        @if ($cItems->count() > 2)
                            <div class="text-[10px] font-bold text-slate-500 px-1">+{{ $cItems->count() - 2 }}</div>
                        @endif
                    </div>
                </a>
                @php $cursor->addDay(); @endphp
            @endwhile
        </div>

        <div class="flex flex-wrap items-center gap-4 text-[11px] text-slate-500 pt-2 border-t" style="border-color: var(--pp-border);">
            <span>🌷 วันมีประจำเดือน / คาดการณ์</span>
            <span>🌸 ช่วงไข่ตก (Fertile Window)</span>
            <span>กดที่วันเพื่อเปิดดูหรือเพิ่มแพลนในวันนั้น</span>
        </div>
    </div>

    {{-- Upcoming Appointments & Reminders (14 Days) --}}
    <div class="pp-card p-5 space-y-3">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-base font-extrabold text-slate-800">นัดหมาย &amp; เตือนความจำที่กำลังจะมาถึง 🔔</h3>
                <p class="text-xs text-slate-500">ล่วงหน้า 14 วันนับจากวันนี้</p>
            </div>
            <button type="button" @click="requestNotifications()" x-show="notifPermission !== 'granted'" class="pp-btn-soft text-xs py-1.5 px-3">
                เปิดแจ้งเตือนบนเบราว์เซอร์ 🔔
            </button>
        </div>

        @if ($upcomingAppointments->isEmpty())
            <div class="pp-card-soft p-4 text-center text-xs text-slate-500">
                ยังไม่มีนัดหมายหรือเตือนความจำในช่วง 14 วันข้างหน้า
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach ($upcomingAppointments as $appt)
                    @php
                        $pal = $appt->colorPalette();
                        $daysDiff = $now->copy()->startOfDay()->diffInDays($appt->plan_date, false);
                        $badge = $daysDiff === 0 ? 'วันนี้' : ($daysDiff === 1 ? 'พรุ่งนี้' : "อีก {$daysDiff} วัน");
                    @endphp
                    <div class="rounded-2xl border p-3.5 flex items-start justify-between gap-3"
                         style="background-color: {{ $pal['bg'] }}; border-color: {{ $pal['border'] }};">
                        <div class="min-w-0 space-y-1">
                            <div class="flex items-center gap-2 text-xs font-bold" style="color: {{ $pal['text'] }};">
                                <span class="rounded-full bg-white px-2 py-0.5">{{ $badge }}</span>
                                <span class="tabular-nums">{{ $appt->plan_date?->format('d/m') }} {{ $appt->start_time ? '· '.$appt->start_time : '' }}</span>
                                @if ($appt->share_with_folk) <span>💕</span> @endif
                            </div>
                            <div class="text-sm font-extrabold text-slate-800">{{ $appt->title }}</div>
                            @if ($appt->location)
                                <div class="text-xs text-slate-600">📍 {{ $appt->location }}</div>
                            @endif
                        </div>
                        <button type="button" @click="toggleItem({{ $appt->id }})" class="pp-btn-ghost py-1 px-2.5 text-xs shrink-0">เสร็จแล้ว</button>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
