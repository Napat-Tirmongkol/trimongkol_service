@php
    $moods = \App\Models\PartnerPlanner\PlannerDailyLog::MOODS;
    $flows = \App\Models\PartnerPlanner\PlannerDailyLog::PERIOD_FLOWS;
    $symptomOptions = \App\Models\PartnerPlanner\PlannerDailyLog::SYMPTOM_OPTIONS;
    $selectedSymptoms = $dailyLog?->symptoms ?? [];
    $shortDayLabels = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
@endphp

<div class="space-y-5">
    {{-- 1. Habit Tracker (7-Day Streak Matrix) --}}
    <div class="pp-card p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Habit Tracker ประจำสัปดาห์ ✨</h2>
                <p class="text-xs text-slate-500">แตะวงกลมในแต่ละวันเพื่อเช็กอินความสม่ำเสมอ</p>
            </div>
            <button type="button" @click="habitModalOpen = true" class="pp-btn-primary text-xs py-1.5 px-3">+ เพิ่ม Habit</button>
        </div>

        @if ($habits->isEmpty())
            <div class="pp-card-soft p-4 space-y-3 text-center">
                <p class="text-xs font-semibold text-slate-600">ยังไม่มี Habit — กดเลือกไอเดียยอดฮิตด้านล่างเพื่อเริ่มได้เลย:</p>
                <div class="flex flex-wrap justify-center gap-2">
                    @foreach ([
                        ['💧', 'ดื่มน้ำครบ 2 ลิตร', 'sky'],
                        ['🧴', 'ทาสกินแคร์เช้า-เย็น', 'rose'],
                        ['📖', 'อ่านหนังสือ 15 นาที', 'lavender'],
                        ['🧘‍♀️', 'ยืดเส้น 10 นาที', 'mint'],
                    ] as [$hIcon, $hTitle, $hColor])
                        <form method="POST" action="{{ route('partner-planner.habits.store') }}">
                            @csrf
                            <input type="hidden" name="icon" value="{{ $hIcon }}">
                            <input type="hidden" name="title" value="{{ $hTitle }}">
                            <input type="hidden" name="color_tag" value="{{ $hColor }}">
                            <button type="submit" class="pp-btn-ghost text-xs py-1.5 px-3">{{ $hIcon }} {{ $hTitle }}</button>
                        </form>
                    @endforeach
                </div>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-slate-500 border-b" style="border-color: var(--pp-border);">
                            <th class="text-left py-2 pr-3 font-bold">นิสัยดีๆ</th>
                            @foreach ($habitDays as $hDay)
                                <th class="text-center py-2 px-1 font-bold tabular-nums">
                                    <div>{{ $shortDayLabels[$hDay->dayOfWeek] }}</div>
                                    <div class="text-[10px] font-normal">{{ $hDay->day }}</div>
                                </th>
                            @endforeach
                            <th class="text-right py-2 pl-2">รวม</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y" style="border-color: var(--pp-border);">
                        @foreach ($habits as $habit)
                            @php
                                $doneDays = 0;
                                foreach ($habitDays as $hd) {
                                    if (! empty($habitLogsMap[$habit->id][$hd->toDateString()])) {
                                        $doneDays++;
                                    }
                                }
                            @endphp
                            <tr>
                                <td class="py-2.5 pr-3 font-bold text-slate-800 whitespace-nowrap">
                                    <span>{{ $habit->icon }}</span> {{ $habit->title }}
                                </td>
                                @foreach ($habitDays as $hDay)
                                    @php
                                        $hdStr = $hDay->toDateString();
                                        $checked = ! empty($habitLogsMap[$habit->id][$hdStr]);
                                    @endphp
                                    <td class="text-center py-2 px-1">
                                        <button type="button"
                                                @click="toggleHabit({{ $habit->id }}, '{{ $hdStr }}')"
                                                class="mx-auto flex h-7 w-7 items-center justify-center rounded-full border text-xs font-bold transition cursor-pointer"
                                                style="{{ $checked ? 'background-color: var(--pp-accent); border-color: var(--pp-accent); color: #ffffff;' : 'background-color: #ffffff; border-color: var(--pp-border); color: #94a3b8;' }}">
                                            {{ $checked ? '✓' : '·' }}
                                        </button>
                                    </td>
                                @endforeach
                                <td class="text-right py-2 pl-2 font-extrabold tabular-nums" style="color: var(--pp-accent-text);">
                                    {{ $doneDays }}/7
                                </td>
                                <td class="text-right py-2 pl-1">
                                    <form method="POST" action="{{ route('partner-planner.habits.destroy', $habit) }}"
                                          data-confirm="ลบ Habit '{{ $habit->title }}' ?" data-confirm-danger="1">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer" title="ลบ">✕</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- 2. Mood, Diary, Sleep & Period Cycle --}}
    <form method="POST" action="{{ route('partner-planner.daily-log.save') }}" class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        @csrf
        <input type="hidden" name="log_date" value="{{ $dateStr }}">
        <input type="hidden" name="redirect_tab" value="wellness">
        <input type="hidden" name="symptoms_submitted" value="1">

        {{-- Left: Mood & Daily Diary --}}
        <div class="pp-card p-5 lg:col-span-7 space-y-4">
            <h2 class="text-base font-extrabold text-slate-800">บันทึกใจ &amp; ไดอารี่ประจำวัน 📔</h2>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">อารมณ์วันนี้</label>
                <div class="flex flex-wrap gap-2">
                    @foreach ($moods as $mKey => $mInfo)
                        <label class="cursor-pointer">
                            <input type="radio" name="mood" value="{{ $mKey }}" class="sr-only pp-chip-input"
                                   {{ ($dailyLog?->mood ?? '') === $mKey ? 'checked' : '' }}>
                            <span class="pp-chip-pill inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-bold border"
                                  style="background-color: {{ $mInfo['bg'] }}; color: {{ $mInfo['text'] }}; border-color: var(--pp-border);">
                                {{ $mInfo['emoji'] }} {{ $mInfo['label'] }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">ระดับพลังงาน (1–5)</label>
                    <select name="energy_level" class="pp-input text-xs sm:text-sm">
                        <option value="">-- เลือก --</option>
                        @foreach ([5 => '5 ⚡ เต็มร้อย', 4 => '4 ✨ สดใส', 3 => '3 🌿 ปกติ', 2 => '2 🥱 ล้านิดๆ', 1 => '1 🔋 แบตหมด'] as $eVal => $eLabel)
                            <option value="{{ $eVal }}" {{ (int) ($dailyLog?->energy_level ?? 0) === $eVal ? 'selected' : '' }}>{{ $eLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">ชั่วโมงนอนเมื่อคืน (ชม.)</label>
                    <input type="number" step="0.5" min="0" max="24" name="sleep_hours"
                           value="{{ $dailyLog?->sleep_hours }}" placeholder="เช่น 7.5" class="pp-input text-xs sm:text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">เรื่องดีๆ ที่อยากขอบคุณวันนี้ (Gratitude) 🌸</label>
                <input type="text" name="gratitude_text" maxlength="255"
                       value="{{ $dailyLog?->gratitude_text }}"
                       placeholder="เช่น ได้กินชานมร้านโปรด, งานเสร็จไว, โฟล์คซื้อขนมมาฝาก"
                       class="pp-input text-xs sm:text-sm">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ไดอารี่ / เรื่องราววันนี้ (เก็บเป็นส่วนตัว) 🔒</label>
                <textarea name="diary_text" rows="4" class="pp-input text-xs sm:text-sm"
                          placeholder="ระบายหรือเล่าเรื่องวันนี้ไว้กลับมาอ่านย้อนหลัง...">{{ $dailyLog?->diary_text }}</textarea>
            </div>

            <button type="submit" class="pp-btn-primary w-full sm:w-auto">บันทึกข้อมูลวันนี้ 💕</button>
        </div>

        {{-- Right: Period & Cycle Tracker --}}
        <div class="pp-card p-5 lg:col-span-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-extrabold text-slate-800">รอบเดือน &amp; สุขภาพผู้หญิง 🌷</h2>
                @if ($cycleSummary['configured'] && $cycleSummary['days_until'] !== null)
                    <span class="pp-pill tabular-nums">อีก {{ max(0, $cycleSummary['days_until']) }} วัน</span>
                @endif
            </div>

            <div class="pp-card-soft p-3.5 space-y-1.5 text-xs">
                <div class="font-bold" style="color: var(--pp-accent-text);">{{ $cycleSummary['phase_label'] }}</div>
                @if ($cycleSummary['configured'])
                    <div class="text-slate-600 flex flex-wrap gap-x-4 gap-y-1">
                        <span>Day <strong>{{ $cycleSummary['cycle_day'] }}</strong> / {{ $cycleSummary['cycle_length'] }}</span>
                        <span>คาดการณ์รอบถัดไป: <strong>{{ \Carbon\Carbon::parse($cycleSummary['next_start'])->format('d/m/Y') }}</strong></span>
                    </div>
                @endif
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">ปริมาณประจำเดือนวันนี้</label>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($flows as $fKey => $fMeta)
                        <label class="cursor-pointer">
                            <input type="radio" name="period_flow" value="{{ $fKey }}" class="sr-only pp-chip-input"
                                   {{ ($dailyLog?->period_flow ?? 'none') === $fKey ? 'checked' : '' }}>
                            <span class="pp-chip-pill inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold bg-white"
                                  style="border-color: var(--pp-border);">
                                <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $fMeta['dot'] }};"></span>
                                <span>{{ $fMeta['label'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <label class="flex items-center gap-2 rounded-xl border p-2.5 text-xs font-semibold text-slate-700 cursor-pointer bg-white"
                   style="border-color: var(--pp-border);">
                <input type="checkbox" name="mark_period_start" value="1" class="rounded border-slate-300">
                <span>ปักหมุดให้วันที่ {{ $selectedDate->format('d/m') }} เป็น <strong>"วันแรกของรอบเดือน"</strong></span>
            </label>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">อาการวันนี้</label>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($symptomOptions as $sym)
                        <label class="cursor-pointer">
                            <input type="checkbox" name="symptoms[]" value="{{ $sym }}" class="sr-only pp-chip-input"
                                   {{ in_array($sym, $selectedSymptoms, true) ? 'checked' : '' }}>
                            <span class="pp-chip-pill inline-flex items-center rounded-xl border px-2.5 py-1 text-xs font-semibold bg-white text-slate-600"
                                  style="border-color: var(--pp-border);">
                                {{ $sym }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <button type="submit" class="pp-btn-soft w-full">อัปเดตบันทึกสุขภาพ 🌷</button>
        </div>
    </form>

    {{-- 3. Recent Diary Entries --}}
    @if ($recentDiaryLogs->isNotEmpty())
        <div class="pp-card p-5 space-y-3">
            <h3 class="text-sm font-extrabold text-slate-800">ความทรงจำที่ผ่านมา ✨</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach ($recentDiaryLogs->take(4) as $rLog)
                    @php $rMood = $moods[$rLog->mood] ?? null; @endphp
                    <a href="{{ route('partner-planner.index', ['date' => $rLog->log_date->toDateString(), 'tab' => 'wellness']) }}"
                       class="pp-card-soft p-3.5 block transition no-underline">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-700">{{ $rLog->log_date->format('d/m/Y') }}</span>
                            @if ($rMood)
                                <span>{{ $rMood['emoji'] }} {{ $rMood['label'] }}</span>
                            @endif
                        </div>
                        @if ($rLog->gratitude_text)
                            <div class="text-xs font-semibold" style="color: var(--pp-accent-text);">🌸 {{ $rLog->gratitude_text }}</div>
                        @endif
                        @if ($rLog->diary_text)
                            <p class="text-xs text-slate-600 line-clamp-2 mt-1">{{ $rLog->diary_text }}</p>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
