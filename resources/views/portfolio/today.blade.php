<x-portfolio-layout>
@php
    $thaiMonths = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $thaiDateFull = $now->day . ' ' . $thaiMonths[$now->month] . ' ' . ($now->year + 543);

    $sleepMin = (int) ($latestHealth?->sleep_minutes ?? 0);
    $sleepLabel = $sleepMin > 15
        ? sprintf('%d ชม. %d น.', intdiv($sleepMin, 60), $sleepMin % 60)
        : 'ยังไม่มีข้อมูล';

    $stepsLabel = ($latestHealth && $latestHealth->steps > 0)
        ? number_format((int) $latestHealth->steps)
        : '—';

    $hrVal = (int) ($latestHealth?->resting_heart_rate ?: $latestHealth?->heart_rate_avg ?: 0);
    $hrLabel = $hrVal > 0 ? $hrVal . ' bpm' : '—';

    $shiftAlert = $socEval['alert'] ?? null;
    $bedtimePlan = $socEval['bedtime_plan'] ?? null;

    $initialDoneHabitIds = array_map('intval', array_keys($todayHabitDoneMap));
    $initialDoneTaskIds = $tasks->where('status', 'done')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
@endphp

<div x-data="todayCockpit({
        player: @js($player),
        doneHabitIds: @js($initialDoneHabitIds),
        totalHabits: {{ (int) $habitsTotalCount }},
        doneTaskIds: @js($initialDoneTaskIds),
        totalTasks: {{ (int) $tasksTotalCount }},
        topFocus: @js($todayCheckin?->top_focus ?? ''),
        moodScore: @js($todayCheckin?->mood_score),
        energyScore: @js($todayCheckin?->energy_score),
        contextTags: @js($todayCheckin?->context_tags ?? []),
        gratitude: @js($todayCheckin?->gratitude ?? ''),
        onYourMind: @js($todayCheckin?->on_your_mind ?? ''),
        checkinUrl: @js(route('portfolio.today.checkin.save')),
        csrf: @js(csrf_token()),
    })"
    class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8 space-y-6">

    {{-- Flash Status --}}
    @if (session('status'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
             class="flex items-center justify-between rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <span>✅ {{ session('status') }}</span>
            <button @click="show = false" class="text-xs text-emerald-400 hover:text-white">✕</button>
        </div>
    @endif

    {{-- Live Toast --}}
    <div x-show="toast" x-transition x-cloak
         class="fixed bottom-20 right-4 sm:bottom-6 sm:right-6 z-50 rounded-xl border border-emerald-500/40 bg-[#141720] px-4 py-2.5 text-xs font-semibold text-emerald-300 shadow-2xl">
        <span x-text="toast"></span>
    </div>

    {{-- ── 1. Top Header & Player EXP Card ──────────────────────────────── --}}
    <div class="rounded-2xl border border-slate-800 bg-[#121418] p-5 sm:p-6 shadow-xl">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-brand-500/30 bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-400">
                        <span class="h-2 w-2 rounded-full bg-brand-400"></span>
                        Today Cockpit
                    </span>
                    <span class="rounded-full bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-slate-300">
                        📅 {{ $thaiDateFull }} · {{ $now->format('H:i') }} น.
                    </span>
                    @if ($todayShift)
                        <span class="rounded-full border border-sky-500/30 bg-sky-500/10 px-2.5 py-1 text-[11px] font-semibold text-sky-300">
                            {{ $todayShift['icon'] ?? '🛡️' }} {{ $todayShift['label'] ?? $todayShift['title'] }}
                        </span>
                    @endif
                </div>
                <h1 class="text-2xl font-black tracking-tight text-white sm:text-3xl">
                    {{ $greeting }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-400">
                    โฟกัสงาน · ติ๊กนิสัย · เช็กอินอารมณ์ · ตารางเวร SOC และพลังชีวิตในหน้าเดียว
                </p>
            </div>

            {{-- Player Level & EXP Card --}}
            <div class="w-full lg:w-80 rounded-2xl border border-slate-800 bg-[#141720] p-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-lg bg-indigo-500/20 border border-indigo-500/30 px-2 py-0.5 text-xs font-black text-indigo-300 font-mono">
                                LV.<span x-text="player.level"></span>
                            </span>
                            <span class="text-xs font-bold text-white" x-text="player.title"></span>
                        </div>
                        <div class="mt-1 text-[11px] text-slate-400 font-mono">
                            <span x-text="player.current_exp"></span> / <span x-text="player.next_level_exp"></span> EXP
                            <span class="text-emerald-400 ml-1.5">+<span x-text="player.today_exp"></span> วันนี้</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs font-bold text-amber-400">
                            🔥 <span x-text="player.streak"></span> วัน
                        </div>
                        <div class="text-[10px] text-slate-500">Streak</div>
                    </div>
                </div>
                <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-slate-800">
                    <div class="h-full rounded-full bg-indigo-500 transition-all duration-300"
                         :style="'width: ' + player.progress_percent + '%'"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- SOC Fatigue Alert Banner (surfaces only on active warning/danger) --}}
    @if (! empty($shiftAlert) && in_array($shiftAlert['level'] ?? '', ['warning', 'danger'], true))
        <a href="{{ route('portfolio.health.index') }}"
           class="flex items-start sm:items-center justify-between gap-3 rounded-2xl border {{ ($shiftAlert['level'] ?? '') === 'danger' ? 'border-rose-500/40 bg-rose-500/10 text-rose-100' : 'border-amber-500/40 bg-amber-500/10 text-amber-100' }} px-4 py-3 text-xs sm:text-sm transition hover:opacity-90">
            <div class="flex items-start sm:items-center gap-3">
                <span class="text-lg shrink-0">{{ ($shiftAlert['level'] ?? '') === 'danger' ? '🚨' : '⚠️' }}</span>
                <div>
                    <div class="font-bold text-white">{{ $shiftAlert['title'] ?? 'แจ้งเตือนสุขภาพกะ SOC' }}</div>
                    <div class="text-xs opacity-90 mt-0.5">{{ $shiftAlert['message'] ?? '' }}</div>
                </div>
            </div>
            <span class="shrink-0 font-bold text-xs text-white/90">ดู Health Cockpit &rarr;</span>
        </a>
    @endif

    {{-- ── 2. Quick Telemetry Strip (4 Pillars) ─────────────────────────── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-4">
            <div class="flex items-center justify-between text-[11px] text-slate-400">
                <span>😴 การนอนล่าสุด</span>
                <a href="{{ route('portfolio.health.index') }}" class="text-cyan-400 hover:underline">Watch 7</a>
            </div>
            <div class="mt-2 text-xl font-black text-white">{{ $sleepLabel }}</div>
            <div class="mt-1 text-[11px] text-slate-500">
                @if (! empty($bedtimePlan['recommended_bedtime']))
                    เป้านอนคืนนี้: <span class="text-slate-300 font-semibold">{{ $bedtimePlan['recommended_bedtime'] }}</span>
                @else
                    ซิงก์จาก Health Connect
                @endif
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-4">
            <div class="flex items-center justify-between text-[11px] text-slate-400">
                <span>👟 ก้าวเดิน / หัวใจ</span>
                <span class="font-mono text-slate-500">{{ $hrLabel }}</span>
            </div>
            <div class="mt-2 text-xl font-black text-white">{{ $stepsLabel }} <span class="text-xs font-normal text-slate-400">ก้าว</span></div>
            <div class="mt-1 text-[11px] text-slate-500">
                {{ $latestHealth?->date ? 'อัปเดต ' . $latestHealth->date->format('d/m') : 'รอข้อมูลล่าสุด' }}
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-4">
            <div class="flex items-center justify-between text-[11px] text-slate-400">
                <span>✅ นิสัยวันนี้</span>
                <span class="font-mono text-emerald-400" x-text="doneHabitIds.length + '/' + totalHabits"></span>
            </div>
            <div class="mt-2 text-xl font-black text-white">
                <span x-text="habitPct()"></span>%
            </div>
            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                <div class="h-full rounded-full bg-emerald-500 transition-all duration-300"
                     :style="'width: ' + habitPct() + '%'"></div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-[#141720] p-4">
            <div class="flex items-center justify-between text-[11px] text-slate-400">
                <span>📌 งานวันนี้</span>
                <span class="font-mono text-sky-400" x-text="doneTaskIds.length + '/' + totalTasks"></span>
            </div>
            <div class="mt-2 text-xl font-black text-white">
                <span x-text="taskPct()"></span>%
            </div>
            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                <div class="h-full rounded-full bg-sky-500 transition-all duration-300"
                     :style="'width: ' + taskPct() + '%'"></div>
            </div>
        </div>
    </div>

    {{-- ── 3. Main 12-Col Bento Workspace ───────────────────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        {{-- LEFT 7 COLS: Execution (Top Focus + Habits + Tasks) --}}
        <div class="lg:col-span-7 space-y-6">

            {{-- 3A. Daily Top Focus --}}
            <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <div>
                        <h2 class="text-sm font-bold text-white flex items-center gap-2">
                            <span>🎯</span> โฟกัสหลักวันนี้ (1 สิ่งที่ต้องจบ)
                        </h2>
                    </div>
                    <span x-show="focusSaved" x-transition class="text-[11px] font-semibold text-emerald-400">บันทึกแล้ว ✓</span>
                </div>
                <form @submit.prevent="saveTopFocus()" class="flex flex-col sm:flex-row gap-2">
                    <input type="text" x-model="topFocus" maxlength="255"
                           placeholder="เช่น ปิดงาน Today Cockpit, ออกกำลังกาย 30 นาที, สรุปเคส SOC..."
                           class="flex-1 rounded-xl border border-slate-700 bg-[#0d1017] px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none">
                    <button type="submit" :disabled="savingFocus"
                            class="rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 px-4 py-2.5 text-xs font-bold text-white transition shrink-0">
                        <span x-text="savingFocus ? 'กำลังบันทึก...' : 'ตั้งเป้าหมายวันนี้'"></span>
                    </button>
                </form>
            </div>

            {{-- 3B. Habits Today --}}
            <div x-data="{ showAddHabit: false }" class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-base font-bold text-white flex items-center gap-2">
                            <span>⚡</span> Habits Today
                            <span class="rounded-lg bg-emerald-500/15 border border-emerald-500/30 px-2 py-0.5 text-[11px] font-mono text-emerald-300"
                                  x-text="doneHabitIds.length + '/' + totalHabits"></span>
                        </h2>
                        <p class="text-xs text-slate-400 mt-0.5">ติ๊กนิสัยประจำวันเพื่อเก็บ EXP และรักษา Streak</p>
                    </div>
                    <button type="button" @click="showAddHabit = !showAddHabit"
                            class="rounded-xl border border-slate-700 bg-slate-800/80 hover:bg-slate-700 px-3 py-1.5 text-xs font-semibold text-slate-200 transition">
                        <span x-text="showAddHabit ? '✕ ปิด' : '+ เพิ่มนิสัย'"></span>
                    </button>
                </div>

                {{-- Quick Add Habit Form --}}
                <form x-show="showAddHabit" x-transition x-cloak method="POST" action="{{ route('portfolio.today.habits.store') }}"
                      class="mb-4 rounded-xl border border-slate-700/80 bg-[#0d1017] p-3.5 space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                        <input type="text" name="icon" value="✨" maxlength="8" placeholder="ไอคอน"
                               class="sm:col-span-2 rounded-lg border border-slate-700 bg-[#141720] px-3 py-2 text-center text-sm text-white focus:border-indigo-500 focus:outline-none">
                        <input type="text" name="title" required maxlength="160" placeholder="ชื่อนิสัย เช่น นั่งสมาธิ 10 นาที..."
                               class="sm:col-span-6 rounded-lg border border-slate-700 bg-[#141720] px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none">
                        <select name="category"
                                class="sm:col-span-4 rounded-lg border border-slate-700 bg-[#141720] px-2.5 py-2 text-xs text-slate-200 focus:border-indigo-500 focus:outline-none">
                            @foreach ($habitCategories as $catKey => $catLabel)
                                <option value="{{ $catKey }}">{{ $catLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <label class="flex items-center gap-2 text-xs text-slate-400">
                            <span>EXP รางวัล:</span>
                            <input type="number" name="exp_reward" value="15" min="5" max="100" step="5"
                                   class="w-20 rounded-lg border border-slate-700 bg-[#141720] px-2.5 py-1 text-xs text-white">
                        </label>
                        <button type="submit"
                                class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3.5 py-1.5 text-xs font-bold text-white transition">
                            บันทึกนิสัย
                        </button>
                    </div>
                </form>

                {{-- Habit Checklist --}}
                <div class="space-y-2">
                    @forelse ($habits as $habit)
                        <div class="group flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 transition"
                             :class="isHabitDone({{ $habit->id }})
                                 ? 'border-emerald-500/30 bg-emerald-500/10'
                                 : 'border-slate-800 bg-[#0d1017] hover:border-slate-700'">
                            <button type="button"
                                    @click="toggleHabit({{ $habit->id }}, '{{ route('portfolio.today.habits.toggle', $habit) }}', {{ (int) $habit->exp_reward }})"
                                    class="flex flex-1 items-center gap-3 text-left">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-xs font-bold transition"
                                      :class="isHabitDone({{ $habit->id }})
                                          ? 'border-emerald-400 bg-emerald-500 text-slate-950'
                                          : 'border-slate-600 bg-transparent text-transparent'">
                                    ✓
                                </span>
                                <span class="text-base leading-none">{{ $habit->icon ?: '✨' }}</span>
                                <span class="text-sm font-medium transition"
                                      :class="isHabitDone({{ $habit->id }}) ? 'text-emerald-200 line-through opacity-80' : 'text-slate-100'">
                                    {{ $habit->title }}
                                </span>
                            </button>

                            <div class="flex items-center gap-2 shrink-0">
                                <span class="rounded-md bg-slate-800/90 px-2 py-0.5 text-[10px] font-mono text-indigo-300">
                                    +{{ $habit->exp_reward }} EXP
                                </span>
                                <form method="POST" action="{{ route('portfolio.today.habits.destroy', $habit) }}"
                                      onsubmit="return confirm('ซ่อนนิสัยนี้จากรายการประจำวัน?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="ซ่อนนิสัย"
                                            class="opacity-40 group-hover:opacity-100 text-slate-400 hover:text-rose-400 text-xs px-1 transition">
                                        ✕
                                    </button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-700 p-6 text-center text-xs text-slate-400">
                            ยังไม่มีนิสัยประจำวัน กดปุ่ม "+ เพิ่มนิสัย" ด้านบนได้เลย
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- 3C. Tasks Today --}}
            <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-base font-bold text-white flex items-center gap-2">
                            <span>📋</span> Tasks Today
                            <span class="rounded-lg bg-sky-500/15 border border-sky-500/30 px-2 py-0.5 text-[11px] font-mono text-sky-300"
                                  x-text="doneTaskIds.length + '/' + totalTasks"></span>
                        </h2>
                        <p class="text-xs text-slate-400 mt-0.5">งานที่ครบกำหนดวันนี้ / กำลังทำ / ค้างอยู่ (ปิด 1 งานได้ +{{ \App\Services\Portfolio\DailyCockpitService::EXP_TASK_DONE }} EXP)</p>
                    </div>
                </div>

                {{-- Quick Add Task --}}
                <form method="POST" action="{{ route('portfolio.today.tasks.store') }}" class="mb-4 flex flex-col sm:flex-row gap-2">
                    @csrf
                    <input type="text" name="title" required maxlength="200"
                           placeholder="+ เพิ่มงานด่วนเข้าคิววันนี้..."
                           class="flex-1 rounded-xl border border-slate-700 bg-[#0d1017] px-3.5 py-2 text-sm text-white placeholder-slate-500 focus:border-sky-500 focus:outline-none">
                    <select name="priority"
                            class="rounded-xl border border-slate-700 bg-[#0d1017] px-3 py-2 text-xs text-slate-200 focus:border-sky-500 focus:outline-none">
                        <option value="normal">ปกติ</option>
                        <option value="high">สำคัญ (High)</option>
                        <option value="urgent">ด่วนสุด (Urgent)</option>
                        <option value="low">เบาๆ (Low)</option>
                    </select>
                    <button type="submit"
                            class="rounded-xl bg-sky-600 hover:bg-sky-500 px-4 py-2 text-xs font-bold text-white transition shrink-0">
                        เพิ่มงาน
                    </button>
                </form>

                {{-- Task List --}}
                <div class="space-y-2">
                    @forelse ($tasks as $task)
                        @php
                            $prioStyle = match ($task->priority) {
                                'urgent' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                                'high'   => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                                'low'    => 'bg-slate-700/60 text-slate-400 border-slate-700',
                                default  => 'bg-sky-500/10 text-sky-300 border-sky-500/20',
                            };
                        @endphp
                        <div class="flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 transition"
                             :class="isTaskDone({{ $task->id }})
                                 ? 'border-slate-800/80 bg-[#0d1017]/60 opacity-75'
                                 : 'border-slate-800 bg-[#0d1017] hover:border-slate-700'">
                            <button type="button"
                                    @click="toggleTask({{ $task->id }}, '{{ route('portfolio.today.tasks.toggle', $task) }}')"
                                    class="flex flex-1 items-start sm:items-center gap-3 text-left">
                                <span class="mt-0.5 sm:mt-0 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-xs font-bold transition"
                                      :class="isTaskDone({{ $task->id }})
                                          ? 'border-sky-400 bg-sky-500 text-slate-950'
                                          : 'border-slate-600 bg-transparent text-transparent'">
                                    ✓
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-medium truncate"
                                         :class="isTaskDone({{ $task->id }}) ? 'text-slate-400 line-through' : 'text-slate-100'">
                                        {{ $task->title }}
                                    </div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500">
                                        @if ($task->project)
                                            <span>📁 {{ $task->project->name }}</span>
                                        @endif
                                        @if ($task->due_date)
                                            <span class="{{ $task->isOverdue() ? 'text-rose-400 font-semibold' : '' }}">
                                                · กำหนด {{ $task->due_date->format('d/m') }}
                                                {{ $task->isOverdue() ? '(เลยกำหนด)' : '' }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </button>
                            <span class="shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-semibold uppercase {{ $prioStyle }}">
                                {{ $task->priority }}
                            </span>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-700 p-6 text-center text-xs text-slate-400">
                            คิวงานวันนี้โล่งสะอาด! เพิ่มงานด้านบนได้เลยถ้ามีอะไรต้องลุย
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- RIGHT 5 COLS: Mood Check-in, 7-Day Pulse, Schedule, Focus Goals --}}
        <div class="lg:col-span-5 space-y-6">

            {{-- 3D. Daily Mood & Context Check-in (Pheel OS inspired) --}}
            <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-bold text-white flex items-center gap-2">
                            <span>🧠</span> Daily Mood &amp; Check-in
                        </h2>
                        <p class="text-xs text-slate-400 mt-0.5">บันทึกอารมณ์ + แท็กเหตุการณ์ (เตรียมส่งให้ AI Coach สรุปรายสัปดาห์)</p>
                    </div>
                    <span class="rounded-md bg-indigo-500/15 border border-indigo-500/30 px-2 py-0.5 text-[10px] font-mono text-indigo-300">
                        +{{ \App\Services\Portfolio\DailyCockpitService::EXP_CHECKIN }} EXP
                    </span>
                </div>

                {{-- Mood 1-5 --}}
                <div>
                    <div class="text-xs font-semibold text-slate-300 mb-2">อารมณ์วันนี้เป็นไง?</div>
                    <div class="grid grid-cols-5 gap-2">
                        @foreach ($moodPresets as $score => $meta)
                            <button type="button" @click="moodScore = {{ $score }}"
                                    class="flex flex-col items-center justify-center rounded-xl border py-2.5 px-1 transition"
                                    :class="moodScore === {{ $score }}
                                        ? 'border-indigo-400 bg-indigo-500/20 text-white'
                                        : 'border-slate-800 bg-[#0d1017] text-slate-400 hover:border-slate-700'">
                                <span class="text-xl leading-none">{{ $meta['emoji'] }}</span>
                                <span class="mt-1 text-[10px] font-medium">{{ $meta['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Energy 1-5 --}}
                <div>
                    <div class="flex items-center justify-between text-xs font-semibold text-slate-300 mb-2">
                        <span>ระดับพลังงาน (Energy)</span>
                        <span class="font-mono text-cyan-400" x-text="energyScore ? energyScore + '/5' : 'ยังไม่เลือก'"></span>
                    </div>
                    <div class="grid grid-cols-5 gap-2">
                        @for ($e = 1; $e <= 5; $e++)
                            <button type="button" @click="energyScore = {{ $e }}"
                                    class="rounded-lg border py-1.5 text-xs font-bold font-mono transition"
                                    :class="energyScore === {{ $e }}
                                        ? 'border-cyan-400 bg-cyan-500/20 text-cyan-200'
                                        : 'border-slate-800 bg-[#0d1017] text-slate-400 hover:border-slate-700'">
                                {{ $e }}
                            </button>
                        @endfor
                    </div>
                </div>

                {{-- Context Tags ("What happened") --}}
                <div>
                    <div class="text-xs font-semibold text-slate-300 mb-2">วันนี้เกิดอะไรขึ้นบ้าง? (What happened)</div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($contextTagPresets as $tagLabel => $tagIcon)
                            <button type="button" @click="toggleTag(@js($tagLabel))"
                                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-medium transition"
                                    :class="hasTag(@js($tagLabel))
                                        ? 'border-emerald-400/60 bg-emerald-500/15 text-emerald-200'
                                        : 'border-slate-800 bg-[#0d1017] text-slate-400 hover:border-slate-700'">
                                <span>{{ $tagIcon }}</span>
                                <span>{{ $tagLabel }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Gratitude & On Your Mind --}}
                <div class="space-y-2.5 pt-1">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">เรื่องดีๆ / Gratitude วันนี้</label>
                        <textarea x-model="gratitude" rows="2" maxlength="1000"
                                  placeholder="วันนี้ขอบคุณเรื่องอะไร หรือภูมิใจเรื่องไหน..."
                                  class="w-full rounded-xl border border-slate-800 bg-[#0d1017] px-3 py-2 text-xs text-slate-200 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-400 mb-1">สิ่งที่อยู่ในหัว (On your mind)</label>
                        <textarea x-model="onYourMind" rows="2" maxlength="1000"
                                  placeholder="เรื่องที่กังวล ไอเดียที่ผุดขึ้นมา หรือสิ่งที่อยากปรับพรุ่งนี้..."
                                  class="w-full rounded-xl border border-slate-800 bg-[#0d1017] px-3 py-2 text-xs text-slate-200 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"></textarea>
                    </div>
                </div>

                <button type="button" @click="saveCheckin()" :disabled="savingCheckin"
                        class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 py-2.5 text-xs font-bold text-white transition">
                    <span x-text="savingCheckin ? 'กำลังบันทึก Check-in...' : 'บันทึก Mood & Check-in วันนี้'"></span>
                </button>
            </div>

            {{-- 3E. 7-Day Mood & Habit Pulse --}}
            <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <span>📊</span> 7-Day Mood &amp; Habit Pulse
                    </h2>
                    <span class="text-[11px] text-slate-500">ย้อนหลัง 7 วัน</span>
                </div>
                <div class="grid grid-cols-7 gap-1.5">
                    @foreach ($sevenDayPulse as $day)
                        <div class="flex flex-col items-center rounded-xl border p-2 {{ $day['is_today'] ? 'border-indigo-500/40 bg-indigo-500/10' : 'border-slate-800 bg-[#0d1017]' }}">
                            <span class="text-[10px] font-semibold {{ $day['is_today'] ? 'text-indigo-300' : 'text-slate-400' }}">
                                {{ $day['short_day'] }}
                            </span>
                            <span class="my-1.5 text-lg leading-none" title="Mood: {{ $day['mood'] ?? 'ยังไม่บันทึก' }}">
                                {{ $day['mood_emoji'] }}
                            </span>
                            <div class="w-full h-1.5 rounded-full bg-slate-800 overflow-hidden" title="Habits: {{ $day['habits_done'] }}/{{ $day['habits_total'] }}">
                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ $day['habit_pct'] }}%"></div>
                            </div>
                            <span class="mt-1 text-[9px] font-mono text-slate-500">{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- 3F. Today's Schedule & SOC Shift Radar --}}
            <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold text-white flex items-center gap-2">
                        <span>📅</span> ตารางวันนี้ &amp; กะ SOC
                    </h2>
                    <a href="{{ route('portfolio.health.index') }}" class="text-xs font-semibold text-cyan-400 hover:underline">
                        จัดการปฏิทิน &rarr;
                    </a>
                </div>

                @if (! empty($todayShifts))
                    <div class="space-y-2">
                        @foreach ($todayShifts as $ev)
                            @php
                                $evStart = ! empty($ev['start_time']) ? \Carbon\Carbon::parse($ev['start_time'])->timezone('Asia/Bangkok')->format('H:i') : '';
                                $evEnd = ! empty($ev['end_time']) ? \Carbon\Carbon::parse($ev['end_time'])->timezone('Asia/Bangkok')->format('H:i') : '';
                            @endphp
                            <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-800 bg-[#0d1017] px-3 py-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-white truncate">
                                        {{ $ev['icon'] ?? '📌' }} {{ $ev['title'] ?? $ev['label'] ?? 'กิจกรรม' }}
                                    </div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ ! empty($ev['is_all_day']) ? 'ตลอดวัน' : ($evStart . ' – ' . $evEnd . ' น.') }}
                                    </div>
                                </div>
                                <span class="shrink-0 rounded-md bg-slate-800 px-2 py-0.5 text-[10px] text-slate-300">
                                    {{ $ev['label'] ?? $ev['type'] ?? 'Event' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-xl border border-dashed border-slate-800 p-4 text-center text-xs text-slate-400">
                        {{ $calendarConnected ? 'วันนี้ไม่มีตารางเวรหรือนัดหมายใน Google Calendar' : 'ยังไม่ได้เชื่อมต่อ Google Calendar' }}
                    </div>
                @endif

                @if ($tomorrowShift)
                    <div class="mt-3 flex items-center justify-between rounded-xl bg-slate-900/70 border border-slate-800/80 px-3 py-2 text-[11px] text-slate-400">
                        <span>พรุ่งนี้:</span>
                        <span class="font-semibold text-slate-200">
                            {{ $tomorrowShift['icon'] ?? '📅' }} {{ $tomorrowShift['label'] ?? $tomorrowShift['title'] }}
                        </span>
                    </div>
                @endif
            </div>

            {{-- 3G. Active Life Goals Snapshot --}}
            @if ($focusGoals->isNotEmpty())
                <div class="rounded-2xl border border-slate-800 bg-[#141720] p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-sm font-bold text-white flex items-center gap-2">
                            <span>🚀</span> เป้าหมายชีวิตที่กำลังโฟกัส
                        </h2>
                        <a href="{{ route('portfolio.life-goals.index') }}" class="text-xs font-semibold text-indigo-400 hover:underline">
                            ดูทั้งหมด &rarr;
                        </a>
                    </div>
                    <div class="space-y-3">
                        @foreach ($focusGoals as $goal)
                            <div>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-medium text-slate-200 truncate">{{ $goal->title }}</span>
                                    <span class="shrink-0 font-mono text-indigo-300">{{ (int) $goal->progress_percent }}%</span>
                                </div>
                                <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                                    <div class="h-full rounded-full bg-indigo-500" style="width: {{ min(100, max(0, (int) $goal->progress_percent)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<script>
function todayCockpit(initial) {
    return {
        player: initial.player,
        doneHabitIds: initial.doneHabitIds,
        totalHabits: initial.totalHabits,
        doneTaskIds: initial.doneTaskIds,
        totalTasks: initial.totalTasks,
        topFocus: initial.topFocus,
        moodScore: initial.moodScore,
        energyScore: initial.energyScore,
        contextTags: Array.isArray(initial.contextTags) ? initial.contextTags : [],
        gratitude: initial.gratitude,
        onYourMind: initial.onYourMind,
        checkinUrl: initial.checkinUrl,
        csrf: initial.csrf,
        savingFocus: false,
        focusSaved: false,
        savingCheckin: false,
        toast: '',
        toastTimer: null,

        showToast(msg) {
            this.toast = msg;
            if (this.toastTimer) clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => { this.toast = ''; }, 2800);
        },

        isHabitDone(id) {
            return this.doneHabitIds.includes(id);
        },

        isTaskDone(id) {
            return this.doneTaskIds.includes(id);
        },

        habitPct() {
            if (!this.totalHabits) return 0;
            return Math.min(100, Math.round((this.doneHabitIds.length / this.totalHabits) * 100));
        },

        taskPct() {
            if (!this.totalTasks) return 0;
            return Math.min(100, Math.round((this.doneTaskIds.length / this.totalTasks) * 100));
        },

        hasTag(tag) {
            return this.contextTags.includes(tag);
        },

        toggleTag(tag) {
            if (this.hasTag(tag)) {
                this.contextTags = this.contextTags.filter(t => t !== tag);
            } else {
                this.contextTags = [...this.contextTags, tag];
            }
        },

        async toggleHabit(id, url, reward) {
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();
                if (!data.ok) return;

                if (data.completed) {
                    if (!this.doneHabitIds.includes(id)) this.doneHabitIds.push(id);
                    this.showToast(`✅ ติ๊กนิสัยสำเร็จ +${reward} EXP!`);
                } else {
                    this.doneHabitIds = this.doneHabitIds.filter(x => x !== id);
                    this.showToast('ยกเลิกการติ๊กนิสัยแล้ว');
                }
                if (data.player) this.player = data.player;
            } catch (e) {
                console.error(e);
            }
        },

        async toggleTask(id, url) {
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();
                if (!data.ok) return;

                if (data.completed) {
                    if (!this.doneTaskIds.includes(id)) this.doneTaskIds.push(id);
                    this.showToast('✅ ปิดจ็อบสำเร็จ +25 EXP!');
                } else {
                    this.doneTaskIds = this.doneTaskIds.filter(x => x !== id);
                    this.showToast('เปิดงานกลับมาทำต่อแล้ว');
                }
                if (data.player) this.player = data.player;
            } catch (e) {
                console.error(e);
            }
        },

        async saveTopFocus() {
            this.savingFocus = true;
            this.focusSaved = false;
            try {
                const res = await fetch(this.checkinUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ top_focus: this.topFocus }),
                });
                const data = await res.json();
                if (data.ok) {
                    this.focusSaved = true;
                    if (data.player) this.player = data.player;
                    this.showToast('🎯 บันทึกโฟกัสวันนี้เรียบร้อย!');
                    setTimeout(() => { this.focusSaved = false; }, 2500);
                }
            } finally {
                this.savingFocus = false;
            }
        },

        async saveCheckin() {
            this.savingCheckin = true;
            try {
                const res = await fetch(this.checkinUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        mood_score: this.moodScore,
                        energy_score: this.energyScore,
                        context_tags: this.contextTags,
                        top_focus: this.topFocus,
                        gratitude: this.gratitude,
                        on_your_mind: this.onYourMind,
                    }),
                });
                const data = await res.json();
                if (data.ok) {
                    if (data.player) this.player = data.player;
                    this.showToast('🧠 บันทึก Mood & Check-in วันนี้แล้ว!');
                }
            } finally {
                this.savingCheckin = false;
            }
        },
    };
}
</script>
</x-portfolio-layout>
