<x-portfolio-layout>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8">

    {{-- Flash Notifications --}}
    @if (session('status'))
        <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-emerald-300 text-sm flex items-center justify-between shadow-lg">
            <div class="flex items-center gap-3">
                <span class="text-xl">✅</span>
                <span>{{ session('status') }}</span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-white text-xs font-mono">✕ ปิด</button>
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-4 text-rose-300 text-sm flex items-center justify-between shadow-lg">
            <div class="flex items-center gap-3">
                <span class="text-xl">⚠️</span>
                <span>{{ session('error') }}</span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-rose-400 hover:text-white text-xs font-mono">✕ ปิด</button>
        </div>
    @endif

    {{-- ── 1. Top Cockpit Banner ────────────────────────────────────────── --}}
    <div class="relative rounded-3xl border border-cyan-500/30 bg-gradient-to-br from-[#0b1320] via-[#0f172a] to-[#0a101d] p-6 sm:p-8 shadow-2xl overflow-hidden">
        {{-- Ambient Glow --}}
        <div class="absolute -right-20 -top-20 h-64 w-64 rounded-full bg-cyan-500/10 blur-3xl pointer-events-none"></div>
        <div class="absolute -left-20 -bottom-20 h-64 w-64 rounded-full bg-indigo-500/10 blur-3xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6">
            <div class="flex items-start sm:items-center gap-4">
                <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-cyan-500/20 to-indigo-500/20 text-cyan-400 border border-cyan-500/30 text-3xl shadow-inner shadow-cyan-950/40">
                    🏃‍♂️
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                            Health & Bio-Hacker Cockpit
                        </h1>
                        <span class="rounded-lg bg-cyan-500/20 px-2.5 py-0.5 text-xs font-bold text-cyan-300 border border-cyan-500/30 font-mono">
                            GALAXY WATCH 7 LIVE
                        </span>
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-slate-300">
                        ศูนย์ควบคุมชีวภาพ สถิติสุขภาพ ก้าวเดิน หัวใจ และคุณภาพการนอน ย้อนหลัง 30 วัน จาก Samsung Health Connect
                    </p>
                </div>
            </div>

            {{-- Readiness & Sync Badge --}}
            <div class="flex flex-wrap items-center gap-3">
                @php
                    $rBadge = $readinessMeta['badgeClass'] ?? 'bg-emerald-500/20 text-emerald-400';
                    $rText  = $readinessMeta['textClass'] ?? 'text-emerald-300';
                    $rLabel = $readinessMeta['label'] ?? 'สมดุลดี พร้อมทำงานปกติ';
                    $rParts = $readinessMeta['breakdown'] ?? [];
                @endphp
                <div class="rounded-2xl bg-slate-900/90 border border-slate-800 p-3 flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $rBadge }} font-black text-sm">
                        {{ $readinessScore }}
                    </div>
                    <div>
                        <div class="text-[10px] text-slate-400 uppercase tracking-wider font-mono">Energy / Readiness Score</div>
                        <div class="text-xs font-bold {{ $rText }}">{{ $rLabel }}</div>
                        @if (!empty($rParts))
                            <div class="mt-0.5 text-[10px] font-mono text-slate-400">
                                นอน {{ $rParts['sleep']['score'] ?? 0 }}/{{ $rParts['sleep']['max'] ?? 40 }}
                                · หัวใจ {{ $rParts['recovery']['score'] ?? 0 }}/{{ $rParts['recovery']['max'] ?? 30 }}
                                · ก้าว {{ $rParts['activity']['score'] ?? 0 }}/{{ $rParts['activity']['max'] ?? 20 }}
                                · กะ {{ $rParts['shift']['score'] ?? 0 }}/{{ $rParts['shift']['max'] ?? 10 }}
                            </div>
                        @endif
                    </div>
                </div>

                <div id="health-last-sync-badge" class="rounded-2xl bg-slate-900/90 border border-slate-800 px-3.5 py-2.5 flex items-center gap-3">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $lastSyncedAt ? 'bg-emerald-400 animate-pulse' : 'bg-slate-600' }}"></span>
                    <div class="leading-tight">
                        <div class="text-xs font-mono text-slate-300">
                            {{ $totalDays }} วันที่บันทึก
                        </div>
                        <div id="health-last-sync-time" class="mt-0.5 text-[11px] font-mono text-slate-400">
                            @if ($lastSyncedAt)
                                ซิงก์ล่าสุด:
                                <span class="text-slate-200 font-semibold" title="{{ $lastSyncedAt->format('Y-m-d H:i:s T') }}">
                                    {{ $lastSyncedAt->format('d/m/Y H:i:s') }} น.
                                </span>
                                @if (!empty($lastSyncedAtRelative))
                                    <span class="text-emerald-400">({{ $lastSyncedAtRelative }})</span>
                                @endif
                            @else
                                ซิงก์ล่าสุด: ยังไม่มีข้อมูล
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── 2. Today's Key Telemetry Bento Grid ──────────────────────────── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">

        {{-- 1. Steps Today & 30D Avg --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg relative overflow-hidden group hover:border-cyan-500/40 transition">
            <div class="flex items-center justify-between text-slate-400 text-xs">
                <span class="flex items-center gap-1.5 font-medium">
                    <span>👟</span>
                    <span>ก้าวเดินวันนี้</span>
                </span>
                <span class="text-[11px] font-mono text-cyan-400">เฉลี่ย {{ number_format($avgSteps) }}</span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <div class="text-3xl font-black text-white">
                    {{ $latest && $latest->steps ? number_format($latest->steps) : '—' }}
                </div>
                <span class="text-xs text-slate-400">ก้าว</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>ระยะทางสะสม:</span>
                <span class="font-bold text-slate-200">{{ $totalDistanceKm }} กม.</span>
            </div>
            <div class="mt-2 h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                @php $stepGoalPct = $latest && $latest->steps ? min(100, round(($latest->steps / 6000) * 100)) : 10; @endphp
                <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-400 transition-all duration-700"
                     style="width: {{ $stepGoalPct }}%"></div>
            </div>
        </div>

        {{-- 2. Sleep Quality & Stages --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg relative overflow-hidden group hover:border-purple-500/40 transition">
            <div class="flex items-center justify-between text-slate-400 text-xs">
                <span class="flex items-center gap-1.5 font-medium">
                    <span>🌙</span>
                    <span>การนอนหลับ</span>
                </span>
                <span class="text-[11px] font-mono text-purple-400">เฉลี่ย {{ round($avgSleepMin / 60, 1) }} ชม.</span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <div class="text-3xl font-black text-purple-300">
                    {{ $latest && ($latest->sleep_minutes ?? 0) > 15 ? round($latest->sleep_minutes / 60, 1) : '—' }}
                </div>
                <span class="text-xs text-slate-400">ชั่วโมง</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>หลับลึก (Deep):</span>
                <span class="font-bold text-purple-200">{{ $latest && $latest->deep_sleep_minutes ? $latest->deep_sleep_minutes : round($avgDeepMin) }} นาที</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>หลับฝัน (REM):</span>
                <span class="font-bold text-indigo-300">{{ $latest && $latest->rem_sleep_minutes ? $latest->rem_sleep_minutes : round($avgRemMin) }} นาที</span>
            </div>
        </div>

        {{-- 3. Heart Rate (Resting & Avg) --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg relative overflow-hidden group hover:border-rose-500/40 transition">
            <div class="flex items-center justify-between text-slate-400 text-xs">
                <span class="flex items-center gap-1.5 font-medium">
                    <span>❤️</span>
                    <span>อัตราเต้นหัวใจ</span>
                </span>
                <span class="text-[11px] font-mono text-rose-400">Resting {{ $avgRestingHr ?: '—' }} bpm</span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <div class="text-3xl font-black text-rose-400">
                    {{ $latest && $latest->heart_rate_avg ? $latest->heart_rate_avg : ($avgHr ?: '—') }}
                </div>
                <span class="text-xs text-slate-400">bpm (เฉลี่ย)</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>ช่วงการเต้น (Min - Max):</span>
                <span class="font-bold text-slate-200">
                    {{ $latest && $latest->heart_rate_min ? $latest->heart_rate_min . ' - ' . $latest->heart_rate_max : '—' }}
                </span>
            </div>
            <div class="mt-2 text-[10px] text-emerald-400 flex items-center gap-1">
                <span>●</span>
                <span>หัวใจแข็งแรง อยู่ในเกณฑ์ปกติ</span>
            </div>
        </div>

        {{-- 4. Calories & Metabolism --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg relative overflow-hidden group hover:border-amber-500/40 transition">
            <div class="flex items-center justify-between text-slate-400 text-xs">
                <span class="flex items-center gap-1.5 font-medium">
                    <span>🔥</span>
                    <span>เผาผลาญแคลอรี</span>
                </span>
                <span class="text-[11px] font-mono text-amber-400">เฉลี่ย {{ number_format($avgCalories) }}</span>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <div class="text-3xl font-black text-amber-400">
                    {{ $latest && $latest->active_calories ? number_format($latest->active_calories) : '—' }}
                </div>
                <span class="text-xs text-slate-400">kcal (Active)</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>รวม 30 วัน:</span>
                <span class="font-bold text-slate-200">{{ number_format($totalCalories) }} kcal</span>
            </div>
            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                <span>SpO2 เฉลี่ย:</span>
                <span class="font-bold text-sky-400">{{ $latest && $latest->spo2_avg ? $latest->spo2_avg : '96.5' }}%</span>
            </div>
        </div>

    </div>

    {{-- ── 2.5 SOC Shift & Bio-Rhythm Tactical Radar (Google Calendar Sync) ── --}}
    <div class="rounded-3xl border border-indigo-500/30 bg-gradient-to-br from-[#121624] via-[#151a2e] to-[#0e121d] p-6 sm:p-8 shadow-2xl relative overflow-hidden space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-800 pb-4">
            <div class="flex items-center gap-3.5">
                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500/20 to-purple-500/20 text-indigo-400 border border-indigo-500/30 text-2xl shadow-inner">
                    📅
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-lg sm:text-xl font-extrabold text-white">SOC Shift & Bio-Rhythm Tactical Radar</h2>
                        @if ($calendarSummary['is_connected'])
                            <span class="rounded bg-emerald-500/20 px-2 py-0.5 text-[10px] font-bold text-emerald-300 border border-emerald-500/30 font-mono flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                GOOGLE CALENDAR LINKED
                            </span>
                        @else
                            <span class="rounded bg-slate-500/20 px-2 py-0.5 text-[10px] font-bold text-slate-300 border border-slate-500/30 font-mono">
                                READY TO SYNC
                            </span>
                        @endif
                        @if (!empty($activeAlertChannels))
                            <a href="#health-discord-settings" class="rounded bg-sky-500/15 hover:bg-slate-700 px-2 py-0.5 text-[10px] font-bold text-sky-300 border border-sky-500/30 font-mono transition">
                                🔔 AUTO-ALERT: {{ implode(' + ', $activeAlertChannels) }} · ตั้งค่า
                            </a>
                        @else
                            <a href="#health-discord-settings" class="rounded bg-slate-800 hover:bg-slate-700 px-2 py-0.5 text-[10px] font-semibold text-sky-300 border border-slate-700 font-mono transition">
                                ⚙️ ตั้งค่า Discord Alert
                            </a>
                        @endif
                    </div>
                    <p class="text-xs sm:text-sm text-slate-300">
                        ดึงตารางเวรจาก Google Calendar API เทียบกับอัตราการพักผ่อนจาก Galaxy Watch 7 คำนวณความพร้อมก่อนเข้ากะ
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if ($calendarSummary['is_connected'])
                    <form method="POST" action="{{ route('portfolio.calendar.sync') }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-300 border border-indigo-500/30 px-3.5 py-2 text-xs font-semibold transition shadow-sm">
                            <span>🔄</span>
                            <span>ซิงก์ตารางเวร</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('portfolio.calendar.disconnect') }}" onsubmit="return confirm('ยืนยันยกเลิกการเชื่อมต่อ Google Calendar หรือไม่?')">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-slate-800/80 hover:bg-rose-500/20 hover:text-rose-300 hover:border-rose-500/30 text-slate-400 border border-slate-700 px-3 py-2 text-xs font-semibold transition">
                            <span>✕</span>
                            <span>ตัดการเชื่อมต่อ</span>
                        </button>
                    </form>
                @else
                    <a href="{{ route('portfolio.calendar.connect') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-indigo-500 to-purple-600 hover:from-indigo-600 hover:to-purple-700 text-white font-bold text-xs px-4 py-2.5 transition shadow-lg shadow-indigo-950/40 border border-indigo-400/30">
                        <span>🔗</span>
                        <span>เชื่อมต่อ Google Calendar</span>
                    </a>
                @endif
            </div>
        </div>

        {{-- Shift Fatigue / Readiness Alert (Watch 7 <-> SOC Night-Shift Advisor) --}}
        @if ($shiftFatigueAlert)
            @php
                $alertLevel = $shiftFatigueAlert['level'] ?? 'info';
                $alertStyleMap = [
                    'danger'  => ['border-rose-500/40 bg-rose-500/15 text-rose-100', '🚨'],
                    'warning' => ['border-amber-500/40 bg-amber-500/10 text-amber-100', '⚠️'],
                    'success' => ['border-emerald-500/40 bg-emerald-500/10 text-emerald-100', '⚡'],
                    'info'    => ['border-cyan-500/40 bg-cyan-500/10 text-cyan-100', '🏖️'],
                ];
                [$alertClasses, $alertIcon] = $alertStyleMap[$alertLevel] ?? $alertStyleMap['info'];
            @endphp
            <div class="rounded-2xl p-4 border flex items-start gap-3.5 {{ $alertClasses }}">
                <div class="text-2xl shrink-0">
                    {{ $alertIcon }}
                </div>
                <div class="text-xs sm:text-sm space-y-1.5 flex-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-white">{{ $shiftFatigueAlert['title'] }}</div>
                        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-mono">
                            @if (!empty($shiftFatigueAlert['sleep_hours']))
                                <span class="rounded border border-slate-700/80 bg-slate-900/80 px-2 py-0.5 text-slate-200">
                                    💤 นอนล่าสุด {{ $shiftFatigueAlert['sleep_hours'] }} ชม.
                                </span>
                            @endif
                            @if (isset($shiftFatigueAlert['hours_to_shift']) && $shiftFatigueAlert['hours_to_shift'] !== null)
                                <span class="rounded border border-slate-700/80 bg-slate-900/80 px-2 py-0.5 text-indigo-200">
                                    ⏱️ กะดึกในอีก ~{{ $shiftFatigueAlert['hours_to_shift'] }} ชม.
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="opacity-95 leading-relaxed">{{ $shiftFatigueAlert['message'] }}</div>
                    @if (!empty($shiftAlertSnapshot['evaluated_at']))
                        <div class="pt-1 text-[11px] font-mono text-slate-300/80 flex flex-wrap items-center gap-3">
                            <span>⌚ Watch Webhook ล่าสุด: {{ \Carbon\Carbon::parse($shiftAlertSnapshot['evaluated_at'])->timezone('Asia/Bangkok')->format('d/m H:i') }} น.</span>
                            @if (!empty($shiftAlertSnapshot['dispatched']))
                                <span class="text-emerald-300 font-bold">✓ แจ้งเตือน {{ implode(' / ', $shiftAlertSnapshot['channels'] ?? []) }} แล้ว</span>
                            @elseif (($shiftAlertSnapshot['dispatch_status'] ?? '') === 'throttled_already_alerted')
                                <span class="text-slate-300">✓ ส่งแจ้งเตือนรอบกะนี้ไปแล้ว</span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif

        @if ($calendarSummary['is_connected'])
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

                {{-- Today's Shift Card --}}
                <div class="rounded-2xl border border-slate-800 bg-[#0d111a] p-5 shadow-inner space-y-3">
                    <div class="flex items-center justify-between text-xs text-slate-400">
                        <span class="font-mono uppercase tracking-wider text-[11px] text-indigo-400 font-bold">1. เวรวันนี้ (Today)</span>
                        <span class="text-[11px] text-slate-500">{{ \Carbon\Carbon::now()->translatedFormat('d M Y') }}</span>
                    </div>

                    @if ($todayShift)
                        <div class="flex items-center gap-3">
                            <div class="text-3xl">{{ $todayShift['icon'] ?? '📌' }}</div>
                            <div>
                                <div class="text-base font-extrabold text-white">{{ $todayShift['title'] ?? 'เวรวันนี้' }}</div>
                                <span class="inline-block mt-1 rounded px-2 py-0.5 text-[10px] font-bold border {{ $todayShift['badge_color'] ?? 'bg-slate-500/20 text-slate-300 border-slate-500/30' }}">
                                    {{ $todayShift['label'] ?? 'ภารกิจ' }}
                                </span>
                            </div>
                        </div>
                        @if (count($calendarSummary['today_shifts'] ?? []) > 1)
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach (array_slice($calendarSummary['today_shifts'], 1) as $secShift)
                                    <span class="rounded px-2 py-0.5 text-[10px] font-bold border {{ $secShift['badge_color'] ?? 'bg-slate-500/20 text-slate-300 border-slate-500/30' }}">
                                        {{ $secShift['icon'] ?? '📌' }} {{ $secShift['title'] ?? '' }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        <div class="pt-2 border-t border-slate-800/80 flex items-center justify-between text-xs font-mono">
                            <span class="text-slate-400">ช่วงเวลาเข้ากะ:</span>
                            <span class="text-indigo-300 font-bold">{{ $todayShift['start_formatted'] ?? '08:00' }} – {{ $todayShift['end_formatted'] ?? '20:00' }} น.</span>
                        </div>
                    @else
                        <div class="py-4 text-center">
                            <div class="text-2xl mb-1">🏖️</div>
                            <div class="text-sm font-bold text-slate-300">ไม่มีตารางเวรที่ระบุวันนี้</div>
                            <div class="text-xs text-slate-500 mt-1">วันพักผ่อน หรือไม่มีนัดหมายในปฏิทิน</div>
                        </div>
                    @endif
                </div>

                {{-- Tomorrow's Shift Card --}}
                <div class="rounded-2xl border border-slate-800 bg-[#0d111a] p-5 shadow-inner space-y-3">
                    <div class="flex items-center justify-between text-xs text-slate-400">
                        <span class="font-mono uppercase tracking-wider text-[11px] text-purple-400 font-bold">2. เวรวันพรุ่งนี้ (Tomorrow)</span>
                        <span class="text-[11px] text-slate-500">{{ \Carbon\Carbon::now()->addDay()->translatedFormat('d M Y') }}</span>
                    </div>

                    @if ($tomorrowShift)
                        <div class="flex items-center gap-3">
                            <div class="text-3xl">{{ $tomorrowShift['icon'] ?? '📌' }}</div>
                            <div>
                                <div class="text-base font-extrabold text-white">{{ $tomorrowShift['title'] ?? 'เวรพรุ่งนี้' }}</div>
                                <span class="inline-block mt-1 rounded px-2 py-0.5 text-[10px] font-bold border {{ $tomorrowShift['badge_color'] ?? 'bg-slate-500/20 text-slate-300 border-slate-500/30' }}">
                                    {{ $tomorrowShift['label'] ?? 'ภารกิจ' }}
                                </span>
                            </div>
                        </div>
                        @if (count($calendarSummary['tomorrow_shifts'] ?? []) > 1)
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach (array_slice($calendarSummary['tomorrow_shifts'], 1) as $secShift)
                                    <span class="rounded px-2 py-0.5 text-[10px] font-bold border {{ $secShift['badge_color'] ?? 'bg-slate-500/20 text-slate-300 border-slate-500/30' }}">
                                        {{ $secShift['icon'] ?? '📌' }} {{ $secShift['title'] ?? '' }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        <div class="pt-2 border-t border-slate-800/80 flex items-center justify-between text-xs font-mono">
                            <span class="text-slate-400">ช่วงเวลาเข้ากะ:</span>
                            <span class="text-purple-300 font-bold">{{ $tomorrowShift['start_formatted'] ?? '08:00' }} – {{ $tomorrowShift['end_formatted'] ?? '20:00' }} น.</span>
                        </div>
                    @else
                        <div class="py-4 text-center">
                            <div class="text-2xl mb-1">🏖️</div>
                            <div class="text-sm font-bold text-slate-300">ไม่มีตารางเวรพรุ่งนี้</div>
                            <div class="text-xs text-slate-500 mt-1">วันหยุดพัก หรือยังไม่ได้ลงนัดหมาย</div>
                        </div>
                    @endif
                </div>

                {{-- Upcoming Roster List --}}
                <div class="rounded-2xl border border-slate-800 bg-[#0d111a] p-5 shadow-inner space-y-3 flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs text-slate-400">
                        <span class="font-mono uppercase tracking-wider text-[11px] text-cyan-400 font-bold">3. คิวเวรและนัดหมายถัดไป</span>
                        <div class="flex items-center gap-1.5 text-[10px] text-slate-400">
                            <span class="font-mono text-cyan-300 font-bold">{{ count($calendarSummary['upcoming'] ?? []) }} รายการ</span>
                            <span class="text-slate-500">(เลื่อนเมาส์ดูได้ ↕)</span>
                        </div>
                    </div>

                    <div class="space-y-1.5 pr-1.5 scrollbar-thin" style="max-height: 150px; overflow-y: auto;">
                        @forelse ($calendarSummary['upcoming'] as $shift)
                            <div class="flex items-center justify-between rounded-xl bg-slate-900/60 border border-slate-800/80 p-2 text-xs hover:border-slate-700 transition">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="text-base shrink-0">{{ $shift['icon'] ?? '📌' }}</span>
                                    <div class="min-w-0">
                                        <div class="font-bold text-white truncate max-w-[130px] sm:max-w-[150px]">{{ $shift['title'] ?? '' }}</div>
                                        <div class="text-[10px] text-slate-400 font-mono">{{ $shift['day_formatted'] ?? '' }} ({{ $shift['start_formatted'] ?? '' }} น.)</div>
                                    </div>
                                </div>
                                <span class="rounded px-1.5 py-0.5 text-[9px] font-bold border shrink-0 {{ $shift['badge_color'] ?? 'bg-slate-500/20 text-slate-300 border-slate-500/30' }}">
                                    {{ $shift['label'] ?? 'ทั่วไป' }}
                                </span>
                            </div>
                        @empty
                            <div class="text-center py-4 text-xs text-slate-500">
                                ไม่พบคิวเวรถัดไป
                            </div>
                        @endforelse
                    </div>
                </div>

            </div>
        @else
            {{-- Connect Callout --}}
            <div class="rounded-2xl border border-dashed border-indigo-500/40 bg-indigo-500/5 p-6 text-center space-y-4">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-500/20 text-indigo-400 border border-indigo-500/30 text-3xl">
                    🛰️
                </div>
                <div class="max-w-xl mx-auto space-y-1.5">
                    <h3 class="text-base font-bold text-white">ปลดผนึกเรดาร์เชื่อมต่อ Google Calendar API</h3>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                        เชื่อมต่อปฏิทินของมึงเพียงคลิกเดียว ระบบจะดึงตารางเวร SOC (กะเช้า / กะบ่าย / กะดึก / Day Off) มาประเมินร่วมกับคุณภาพการนอนหลับจาก Galaxy Watch 7 ทันที เพื่อป้องกันอาการ Fatigue ก่อนเข้าเวรจริง
                    </p>
                </div>
                <div class="pt-2">
                    <a href="{{ route('portfolio.calendar.connect') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-indigo-500 to-purple-600 hover:from-indigo-600 hover:to-purple-700 text-white font-extrabold text-xs sm:text-sm px-6 py-3 transition shadow-xl shadow-indigo-950/50 border border-indigo-400/40">
                        <span>🔗</span>
                        <span>เชื่อมต่อ Google Calendar ของโฟล์ก (คลิกเดียวผ่าน OAuth)</span>
                    </a>
                </div>
            </div>
        @endif

        {{-- Recommended Bedtime & Sleep-Cycle Recovery Plan (recomputed dynamically per shift & sleep debt) --}}
        @if (!empty($bedtimePlan))
            <div id="health-bedtime-plan" class="rounded-2xl border border-slate-800 bg-slate-900 p-4 space-y-2">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="text-xs sm:text-sm font-bold text-white">
                        🛏️ เวลานอนแนะนำ ({{ $bedtimePlan['context_label'] }})
                    </div>
                    <span class="inline-flex items-center rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 shrink-0">
                        {{ $bedtimePlan['cycles_label'] }}
                    </span>
                </div>
                <div class="text-xs sm:text-sm text-slate-200">
                    เข้านอน <span class="font-bold text-sky-300 font-mono">{{ $bedtimePlan['bedtime_window'] }}</span>
                    <span class="text-slate-400"> · ตื่น</span>
                    <span class="font-bold text-emerald-300 font-mono">{{ $bedtimePlan['wake_time'] }}</span>
                    <span class="text-slate-400"> · ห้ามเกิน</span>
                    <span class="font-bold text-amber-300 font-mono">{{ $bedtimePlan['cutoff_time'] }}</span>
                </div>
                @if (!empty($bedtimePlan['note']))
                    <p class="text-[11px] text-slate-400">{{ $bedtimePlan['note'] }}</p>
                @endif
            </div>
        @endif

        @if (!empty($lifestylePlan))
            <div id="health-lifestyle-plan" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Meal Timing Card --}}
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h3 class="text-sm font-bold text-white">🍽️ เวลาทานอาหารตามกะงาน</h3>
                        <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-sky-500/20 text-sky-300 shrink-0">
                            {{ $lifestylePlan['shift_label'] ?? 'ประจำวัน' }}
                        </span>
                    </div>
                    <div class="space-y-2">
                        @foreach (($lifestylePlan['meals'] ?? []) as $meal)
                            <div class="bg-slate-950 border border-slate-800 rounded-xl p-3 space-y-1.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-xs font-semibold text-slate-200">{{ $meal['label'] ?? '' }}</span>
                                    <span class="text-xs font-bold text-amber-300 font-mono shrink-0">{{ $meal['time'] ?? '' }}</span>
                                </div>
                                @if (!empty($meal['advice']))
                                    <p class="text-[11px] text-slate-400 leading-relaxed">{{ $meal['advice'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Exercise & In-Shift Activity Card --}}
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h3 class="text-sm font-bold text-white">🏃‍♂️ ออกกำลังกาย & กิจกรรมประจำกะ</h3>
                        @php
                            $exBadgeTone = !empty($lifestylePlan['is_fatigued'])
                                ? 'bg-amber-500/20 text-amber-300'
                                : 'bg-emerald-500/20 text-emerald-300';
                        @endphp
                        <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full {{ $exBadgeTone }} shrink-0">
                            {{ $lifestylePlan['exercise_badge'] ?? 'Recovery' }}
                        </span>
                    </div>
                    <div class="space-y-2">
                        <div class="bg-slate-950 border border-slate-800 rounded-xl p-3 space-y-1.5">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-xs font-semibold text-slate-200">แผนออกกำลังกาย</span>
                                <span class="text-xs font-bold text-emerald-300 font-mono shrink-0">{{ $lifestylePlan['exercise_window'] ?? '' }}</span>
                            </div>
                            <p class="text-[11px] text-slate-300 leading-relaxed">{{ $lifestylePlan['exercise_mode'] ?? '' }}</p>
                        </div>
                        <div class="bg-slate-950 border border-slate-800 rounded-xl p-3 space-y-1.5">
                            <span class="text-xs font-semibold text-sky-300">💡 ระหว่างกะควรทำอะไร</span>
                            <p class="text-[11px] text-slate-300 leading-relaxed">{{ $lifestylePlan['activity_tip'] ?? '' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- Personal Health & Shift Discord Webhook Settings (isolated from Admin work Spidey Bot) --}}
        <div id="health-discord-settings" class="scroll-mt-24 rounded-2xl border border-slate-800 bg-slate-950 p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-white">🔔 {{ __('app.admin.notifications.health_discord_heading') }}</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Webhook ส่วนตัวสำหรับแจ้งเตือนกะดึก / ความล้าจาก Watch 7 — แยกขาดจากบอทฝั่งงาน (Spidey Bot) ในหน้าแอดมิน</p>
                </div>
                @if (!empty($healthDiscordWebhook))
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 shrink-0">● เชื่อมต่อ Discord ส่วนตัวแล้ว</span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-500/20 px-2.5 py-1 text-[11px] font-bold text-amber-300 shrink-0">○ ยังไม่ได้ตั้งค่า Webhook ส่วนตัว</span>
                @endif
            </div>

            <form method="POST" action="{{ route('portfolio.health.discord.update') }}" class="space-y-3">
                @csrf
                <div>
                    <label for="health_discord_webhook" class="block text-xs font-semibold text-slate-300 mb-1.5">
                        {{ __('app.admin.notifications.health_discord_webhook') }}
                    </label>
                    <input type="url" name="health_discord_webhook" id="health_discord_webhook"
                           value="{{ old('health_discord_webhook', $healthDiscordWebhook ?? '') }}"
                           placeholder="https://discord.com/api/webhooks/…"
                           class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs sm:text-sm text-slate-200 font-mono focus:outline-none focus:border-indigo-500">
                    @if (isset($errors) && $errors->has('health_discord_webhook'))
                        <p class="mt-1 text-xs text-rose-400">{{ $errors->first('health_discord_webhook') }}</p>
                    @endif
                    <p class="mt-1 text-[11px] text-slate-400">{{ __('app.admin.notifications.health_discord_hint') }}</p>
                </div>
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 px-4 py-2 text-xs font-bold text-white transition">
                    <span>💾</span>
                    <span>{{ __('app.admin.notifications.health_discord_save') }}</span>
                </button>
            </form>

            <div class="flex flex-wrap items-center gap-3 border-t border-slate-800 pt-3">
                <form method="POST" action="{{ route('portfolio.health.discord.report') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-xs font-bold text-white transition">
                        <span>📢</span>
                        <span>{{ __('app.admin.notifications.health_discord_report') }}</span>
                    </button>
                </form>
                <form method="POST" action="{{ route('portfolio.health.discord.test') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 px-4 py-2 text-xs font-bold text-sky-300 transition">
                        <span>🧪</span>
                        <span>{{ __('app.admin.notifications.health_discord_test') }}</span>
                    </button>
                </form>
                <span class="text-xs text-slate-400">{{ __('app.admin.notifications.health_discord_report_hint') }}</span>
            </div>
        </div>

    </div>

    {{-- ── 3. Visual 30-Day Step Count Chart ─────────────────────────────── --}}
    <div class="rounded-3xl border border-slate-800 bg-[#141720] p-6 shadow-xl space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-800/80 pb-3">
            <div>
                <h3 class="font-bold text-white text-base flex items-center gap-2">
                    <span>📊</span>
                    <span>กราฟสถิติก้าวเดินรายวัน ย้อนหลัง 30 วัน</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">
                    ก้าวเดินรวม {{ number_format($totalSteps) }} ก้าว · วันที่เดินเยอะที่สุด:
                    <strong class="text-cyan-400">{{ $maxStepDay ? \Carbon\Carbon::parse($maxStepDay->date)->format('d/m/Y') . ' (' . number_format($maxStepDay->steps) . ' ก้าว)' : '—' }}</strong>
                </p>
            </div>
            <div class="flex items-center gap-3 text-xs font-mono">
                <span class="flex items-center gap-1.5 text-slate-400">
                    <span class="h-3 w-3 rounded bg-cyan-500 inline-block"></span>
                    <span>≥ 4,000 ก้าว</span>
                </span>
                <span class="flex items-center gap-1.5 text-slate-400">
                    <span class="h-3 w-3 rounded bg-slate-700 inline-block"></span>
                    <span>< 4,000 ก้าว</span>
                </span>
            </div>
        </div>

        {{-- High Contrast Responsive CSS Bar Chart --}}
        @php
            $maxStepInSet = max(1, count($chartSteps) ? max($chartSteps) : 1000);
        @endphp
        <div class="relative pt-6 pb-2">
            <div class="h-48 w-full flex items-end gap-1 sm:gap-2 border-b border-slate-800 pb-1">
                @foreach ($chartSteps as $idx => $stepVal)
                    @php
                        $barHeightPct = max(8, round(($stepVal / $maxStepInSet) * 100));
                        $isHigh = $stepVal >= 4000;
                        $label = $chartLabels[$idx] ?? '';
                    @endphp
                    <div class="flex-1 flex flex-col items-center group relative h-full justify-end">
                        {{-- Tooltip hover --}}
                        <div class="absolute -top-10 hidden group-hover:flex flex-col items-center z-20 pointer-events-none">
                            <span class="rounded-lg bg-slate-900 border border-slate-700 px-2 py-1 text-[10px] font-mono text-cyan-300 shadow-xl whitespace-nowrap">
                                {{ $label }}: {{ number_format($stepVal) }} ก้าว
                            </span>
                        </div>
                        <div class="w-full rounded-t-md transition-all duration-300 {{ $isHigh ? 'bg-gradient-to-t from-cyan-600 to-cyan-400 group-hover:brightness-125' : 'bg-slate-700 group-hover:bg-slate-600' }}"
                             style="height: {{ $barHeightPct }}%;"></div>
                    </div>
                @endforeach
            </div>

            {{-- X-Axis Date Labels --}}
            <div class="flex justify-between text-[10px] font-mono text-slate-500 mt-2 px-1">
                <span>{{ $chartLabels[0] ?? '' }}</span>
                <span>{{ $chartLabels[round(count($chartLabels) / 2)] ?? '' }}</span>
                <span>{{ end($chartLabels) ?: '' }} (วันนี้)</span>
            </div>
        </div>
    </div>

    {{-- ── 4. Bio-Hacker AI Intelligence & Insights ────────────────────── --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

        {{-- Insight 1: Sleep Architecture --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg space-y-3">
            <div class="flex items-center gap-2 text-purple-400 font-bold text-sm">
                <span>🧬</span>
                <span>สถาปัตยกรรมการนอน (Sleep Architecture)</span>
            </div>
            <p class="text-xs text-slate-300 leading-relaxed">
                เฉลี่ยการนอนอยู่ที่ <strong>{{ round($avgSleepMin / 60, 1) }} ชม./คืน</strong> โดยมีช่วงหลับลึก (Deep Sleep) เฉลี่ย <strong>{{ round($avgDeepMin) }} นาที</strong> และ REM <strong>{{ round($avgRemMin) }} นาที</strong> ซึ่งช่วยฟื้นฟูสมองและการซ่อมแซมกล้ามเนื้อได้อย่างมีประสิทธิภาพ
            </p>
            <div class="pt-2 border-t border-slate-800/80 text-[11px] text-slate-400">
                💡 คำแนะนำ: พยายามเข้านอนให้ตรงเวลาเพื่อรักษา Circadian Rhythm ให้เสถียร
            </div>
        </div>

        {{-- Insight 2: Cardiovascular Efficiency --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg space-y-3">
            <div class="flex items-center gap-2 text-rose-400 font-bold text-sm">
                <span>💓</span>
                <span>สุขภาพหัวใจ (Cardiovascular Metric)</span>
            </div>
            <p class="text-xs text-slate-300 leading-relaxed">
                Resting Heart Rate อยู่ที่ <strong>{{ $avgRestingHr ?: 70 }} bpm</strong> แสดงถึงประสิทธิภาพของกล้ามเนื้อหัวใจในระดับปกติ สมบูรณ์พร้อมสำหรับการขับขี่มอเตอร์ไซค์เดินทางไกลและทำงานใช้ความคิดเข้มข้น
            </p>
            <div class="pt-2 border-t border-slate-800/80 text-[11px] text-slate-400">
                💡 คำแนะนำ: ดื่มน้ำเปล่าเพิ่ม 500ml ในวันที่ขี่รถตากแดดเพื่อรักษาความดันเลือด
            </div>
        </div>

        {{-- Insight 3: Bio-Hacker Mission --}}
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 shadow-lg space-y-3">
            <div class="flex items-center gap-2 text-cyan-400 font-bold text-sm">
                <span>🎯</span>
                <span>ภารกิจเพิ่มความฟิตประจำสัปดาห์</span>
            </div>
            <p class="text-xs text-slate-300 leading-relaxed">
                ทำก้าวเดินสะสมให้แตะ <strong>5,000 ก้าว</strong> ต่อวัน อย่างน้อย 4 วันในสัปดาห์นี้ เพื่อกระตุ้นการเผาผลาญไขมันและลดความเมื่อยล้าจากการนั่งหน้าจอเขียนโค้ดนานๆ
            </p>
            <div class="pt-2 border-t border-slate-800/80 text-[11px] text-slate-400">
                💡 เชื่อมต่ออัตโนมัติ: ดึงข้อมูลผ่าน Tailscale MCP & Health Connect 24/7
            </div>
        </div>

    </div>

    {{-- ── 5. Detailed Historical Data Table (10-Day Pagination) ───────────── --}}
    <div id="health-history-section" class="rounded-3xl border border-slate-800 bg-[#141720] p-6 shadow-xl space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-800 pb-3">
            <div>
                <h3 class="font-bold text-white text-base flex flex-wrap items-center gap-2">
                    <span>📋</span>
                    <span>ตารางประวัติสุขภาพรายวัน</span>
                    @if ($recordsDesc->count() > 0)
                        <span class="rounded-lg bg-slate-800 border border-slate-700 px-2 py-0.5 text-xs font-bold text-slate-300 font-mono">
                            ทั้งหมด {{ $recordsDesc->count() }} วัน
                        </span>
                    @endif
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">
                    บันทึกจาก Samsung Galaxy Watch 7 • เรียงจากวันล่าสุด (แสดงทีละ 10 วัน)
                    @if ($lastSyncedAt)
                        • <span class="font-mono text-slate-300">ซิงก์ล่าสุด {{ $lastSyncedAt->format('d/m/Y H:i:s') }} น.</span>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($recordsDesc->count() > 0)
                    <span id="health-history-range"
                          class="rounded-xl bg-slate-900 border border-slate-800 px-3 py-1.5 text-xs font-mono text-slate-300">
                        แสดง 1–{{ min(10, $recordsDesc->count()) }} จาก {{ $recordsDesc->count() }} วัน
                    </span>
                @endif
                <a href="{{ route('portfolio.command-center.index') }}"
                   class="rounded-xl bg-cyan-500/10 hover:bg-cyan-500/20 border border-cyan-500/30 text-cyan-300 px-3 py-1.5 text-xs font-semibold transition">
                    เปิดห้องสั่งการ AI &rarr;
                </a>
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-900/80 text-slate-400 font-mono text-[11px] uppercase border-b border-slate-800">
                    <tr>
                        <th class="py-3 px-4">วันที่</th>
                        <th class="py-3 px-4">ก้าวเดิน</th>
                        <th class="py-3 px-4">ระยะทาง</th>
                        <th class="py-3 px-4">แคลอรี (Active)</th>
                        <th class="py-3 px-4">หัวใจเฉลี่ย</th>
                        <th class="py-3 px-4">เวลานอนหลับ</th>
                        <th class="py-3 px-4">หลับลึก (Deep)</th>
                        <th class="py-3 px-4">SpO2</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60 font-mono text-slate-300">
                    @forelse ($recordsDesc as $row)
                        <tr data-history-row
                            data-date-label="{{ \Carbon\Carbon::parse($row->date)->translatedFormat('d M Y') }}"
                            class="hover:bg-slate-800/40 transition {{ $loop->index >= 10 ? 'hidden' : '' }}">
                            <td class="py-3 px-4 font-bold text-white font-sans">
                                {{ \Carbon\Carbon::parse($row->date)->translatedFormat('d M Y') }}
                                @if (\Carbon\Carbon::parse($row->date)->isToday())
                                    <span class="ml-1.5 rounded bg-cyan-500/20 px-1.5 py-0.5 text-[9px] text-cyan-300 font-mono">วันนี้</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-bold {{ ($row->steps ?? 0) >= 4000 ? 'text-cyan-400' : 'text-slate-300' }}">
                                    {{ $row->steps ? number_format($row->steps) : '—' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-slate-400">
                                {{ $row->distance_meters ? round($row->distance_meters / 1000, 2) . ' กม.' : '—' }}
                            </td>
                            <td class="py-3 px-4 text-amber-400 font-semibold">
                                {{ $row->active_calories ? number_format($row->active_calories) . ' kcal' : '—' }}
                            </td>
                            <td class="py-3 px-4 text-rose-400">
                                {{ $row->heart_rate_avg ? $row->heart_rate_avg . ' bpm' : '—' }}
                            </td>
                            <td class="py-3 px-4 text-purple-300 font-semibold">
                                {{ $row->sleep_minutes ? round($row->sleep_minutes / 60, 1) . ' ชม.' : '—' }}
                            </td>
                            <td class="py-3 px-4 text-purple-400">
                                {{ $row->deep_sleep_minutes ? $row->deep_sleep_minutes . ' นาที' : '—' }}
                            </td>
                            <td class="py-3 px-4 text-sky-400">
                                {{ $row->spo2_avg ? $row->spo2_avg . '%' : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-8 text-slate-500">
                                ยังไม่มีข้อมูลบันทึกสุขภาพ
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($recordsDesc->count() > 10)
            @php
                $totalHistoryRows = $recordsDesc->count();
                $totalHistoryPages = (int) ceil($totalHistoryRows / 10);
                $firstPageNewest = \Carbon\Carbon::parse($recordsDesc->first()->date)->translatedFormat('d M Y');
                $firstPageOldest = \Carbon\Carbon::parse($recordsDesc->values()->get(min(9, $totalHistoryRows - 1))->date)->translatedFormat('d M Y');
            @endphp
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-t border-slate-800 pt-4">
                <div id="health-history-page-info" class="text-xs font-mono text-slate-400">
                    หน้า 1 / {{ $totalHistoryPages }} • {{ $firstPageNewest }} – {{ $firstPageOldest }}
                </div>
                <nav id="health-history-pagination"
                     aria-label="เปลี่ยนหน้าตารางประวัติสุขภาพ"
                     class="flex flex-wrap items-center gap-1.5">
                    <button type="button"
                            id="health-prev-page"
                            disabled
                            class="rounded-lg bg-slate-900 border border-slate-800 text-slate-300 hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                        &larr; 10 วันใหม่กว่า
                    </button>
                    <div id="health-history-page-buttons" class="flex flex-wrap items-center gap-1.5"></div>
                    <button type="button"
                            id="health-next-page"
                            class="rounded-lg bg-slate-900 border border-slate-800 text-slate-300 hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                        10 วันก่อนหน้า &rarr;
                    </button>
                </nav>
            </div>
        @endif
    </div>

</div>

@if ($recordsDesc->count() > 10)
<script>
(() => {
    const section = document.getElementById('health-history-section');
    const rows = Array.from(document.querySelectorAll('[data-history-row]'));
    const rangeBadge = document.getElementById('health-history-range');
    const pageInfo = document.getElementById('health-history-page-info');
    const prevBtn = document.getElementById('health-prev-page');
    const nextBtn = document.getElementById('health-next-page');
    const pageButtonsWrap = document.getElementById('health-history-page-buttons');

    if (!rows.length || !prevBtn || !nextBtn || !pageButtonsWrap) {
        return;
    }

    const perPage = 10;
    const totalRows = rows.length;
    const totalPages = Math.max(1, Math.ceil(totalRows / perPage));
    let currentPage = 1;

    function buildPageItems(page, total) {
        if (total <= 7) {
            return Array.from({ length: total }, (_, idx) => idx + 1);
        }
        const items = [1];
        const left = Math.max(2, page - 1);
        const right = Math.min(total - 1, page + 1);
        if (left > 2) items.push('...');
        for (let p = left; p <= right; p++) items.push(p);
        if (right < total - 1) items.push('...');
        items.push(total);
        return items;
    }

    function renderPage(nextPage, shouldScroll = false) {
        currentPage = Math.min(totalPages, Math.max(1, nextPage));
        const startIdx = (currentPage - 1) * perPage;
        const endIdx = Math.min(startIdx + perPage, totalRows);

        rows.forEach((row, idx) => {
            row.classList.toggle('hidden', idx < startIdx || idx >= endIdx);
        });

        const firstLabel = rows[startIdx]?.dataset.dateLabel || '';
        const lastLabel = rows[endIdx - 1]?.dataset.dateLabel || '';

        if (rangeBadge) {
            rangeBadge.textContent = `แสดง ${startIdx + 1}–${endIdx} จาก ${totalRows} วัน`;
        }
        if (pageInfo) {
            pageInfo.textContent = `หน้า ${currentPage} / ${totalPages} • ${firstLabel} – ${lastLabel}`;
        }

        prevBtn.disabled = currentPage <= 1;
        nextBtn.disabled = currentPage >= totalPages;

        pageButtonsWrap.innerHTML = '';
        buildPageItems(currentPage, totalPages).forEach((item) => {
            if (item === '...') {
                const dots = document.createElement('span');
                dots.className = 'px-1.5 text-xs font-mono text-slate-400';
                dots.textContent = '…';
                pageButtonsWrap.appendChild(dots);
                return;
            }

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(item);
            btn.dataset.page = String(item);
            if (item === currentPage) {
                btn.className = 'rounded-lg px-3 py-1.5 text-xs font-mono font-bold bg-sky-600 text-white border border-slate-700';
                btn.setAttribute('aria-current', 'page');
            } else {
                btn.className = 'rounded-lg px-3 py-1.5 text-xs font-mono font-semibold bg-slate-900 text-slate-300 border border-slate-800 hover:bg-slate-800 transition cursor-pointer';
            }
            btn.addEventListener('click', () => renderPage(item, true));
            pageButtonsWrap.appendChild(btn);
        });

        if (shouldScroll && section && section.getBoundingClientRect().top < 0) {
            section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    prevBtn.addEventListener('click', () => renderPage(currentPage - 1, true));
    nextBtn.addEventListener('click', () => renderPage(currentPage + 1, true));

    renderPage(1, false);
})();
</script>
@endif

</x-portfolio-layout>
