@php
    $moods = \App\Models\PartnerPlanner\PlannerDailyLog::MOODS;
    $doneTopCount = $topPriorities->where('is_done', true)->count();
    $todayMatch = $coupleMatch['days'][$dateStr] ?? null;
    $todayShift = $todayMatch['folk_shift'] ?? null;
    $matchedSlots = $todayMatch['matched_slots'] ?? [];
@endphp

<div class="space-y-5">
    {{-- Row 1: Quick Mood + Water Hydration Bar --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {{-- Mood Quick Picker --}}
        <div class="pp-card p-4 lg:col-span-7">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-800">วันนี้รู้สึกยังไงบ้าง? 🌷</h2>
                    <p class="text-xs text-slate-500">แตะ 1 ทีเพื่อเก็บอารมณ์ประจำวัน</p>
                </div>
                <button type="button" @click="switchTab('wellness')" class="text-xs font-semibold underline cursor-pointer" style="color: var(--pp-accent-text);">
                    เขียนไดอารี่ →
                </button>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($moods as $mKey => $mInfo)
                    <button type="button"
                            @click="quickMood('{{ $mKey }}')"
                            :class="currentMood === '{{ $mKey }}' ? 'ring-2 ring-offset-1' : ''"
                            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold border transition cursor-pointer"
                            style="background-color: {{ $mInfo['bg'] }}; color: {{ $mInfo['text'] }}; border-color: var(--pp-border); --tw-ring-color: var(--pp-accent);">
                        <span class="text-sm">{{ $mInfo['emoji'] }}</span>
                        <span>{{ $mInfo['label'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Water Cups Quick Tracker --}}
        <div class="pp-card p-4 lg:col-span-5 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-800">ดื่มน้ำวันนี้ 💧</h2>
                    <p class="text-xs text-slate-500 tabular-nums">
                        <span class="font-bold text-slate-800" x-text="waterMl"></span> / {{ number_format($waterGoal) }} ml
                        (<span x-text="waterPercent"></span>%)
                    </p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="adjustWater(-250)" class="pp-btn-ghost py-1.5 px-2.5 text-xs font-bold" title="ลด 1 แก้ว">-250</button>
                    <button type="button" @click="adjustWater(250)" class="pp-btn-primary py-1.5 px-3 text-xs font-bold">+250 ml 💧</button>
                </div>
            </div>
            <div class="mt-3 pp-progress-track">
                <div class="pp-progress-fill" :style="`width: ${waterPercent}%`"></div>
            </div>
        </div>
    </div>

    {{-- Row 2: Top 3 Priorities + Couple Free-Time Match --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {{-- Top 3 Priorities --}}
        <div class="pp-card p-5 lg:col-span-7">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div class="flex items-center gap-2">
                    <span class="text-lg">🌟</span>
                    <div>
                        <h2 class="text-base font-extrabold text-slate-800">Top 3 Priorities วันนี้</h2>
                        <p class="text-xs text-slate-500">เลือกแค่ 3 อย่างที่สำคัญที่สุด จะได้โฟกัสแบบไม่กดดัน</p>
                    </div>
                </div>
                <span class="pp-pill tabular-nums">{{ $doneTopCount }} / 3 เสร็จแล้ว</span>
            </div>

            <div class="space-y-2.5">
                @forelse ($topPriorities as $idx => $prio)
                    <div class="flex items-center justify-between gap-3 rounded-2xl border px-3.5 py-2.5 transition"
                         style="border-color: var(--pp-border); background-color: {{ $prio->is_done ? '#f8fafc' : 'var(--pp-surface-soft)' }};">
                        <div class="flex items-center gap-3 min-w-0">
                            <button type="button" @click="toggleItem({{ $prio->id }})"
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg border text-xs font-bold transition cursor-pointer"
                                    style="{{ $prio->is_done ? 'background-color: var(--pp-accent); border-color: var(--pp-accent); color: #ffffff;' : 'background-color: #ffffff; border-color: var(--pp-accent); color: var(--pp-accent-text);' }}">
                                {{ $prio->is_done ? '✓' : ($idx + 1) }}
                            </button>
                            <div class="min-w-0">
                                <div class="text-sm font-bold truncate {{ $prio->is_done ? 'line-through text-slate-400' : 'text-slate-800' }}">
                                    {{ $prio->title }}
                                </div>
                                @if ($prio->start_time)
                                    <div class="text-[11px] text-slate-500 tabular-nums">⏰ {{ $prio->formattedTimeRange() }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            @php
                                $prioPayload = [
                                    'id' => $prio->id,
                                    'plan_date' => $prio->plan_date?->toDateString(),
                                    'item_type' => $prio->item_type,
                                    'title' => $prio->title,
                                    'notes' => $prio->notes,
                                    'category' => $prio->category,
                                    'color_tag' => $prio->color_tag,
                                    'start_time' => $prio->start_time,
                                    'end_time' => $prio->end_time,
                                    'location' => $prio->location,
                                    'is_top_priority' => $prio->is_top_priority,
                                    'share_with_folk' => $prio->share_with_folk,
                                    'reminder_minutes' => $prio->reminder_minutes,
                                ];
                            @endphp
                            <button type="button"
                                    @click="toggleItem({{ $prio->id }}, 'share_with_folk')"
                                    title="{{ $prio->share_with_folk ? 'กำลังแชร์ให้โฟล์ค' : 'ส่วนตัว (กดเพื่อแชร์ให้โฟล์ค)' }}"
                                    class="rounded-lg px-2 py-1 text-xs border cursor-pointer"
                                    style="border-color: var(--pp-border); background-color: {{ $prio->share_with_folk ? 'var(--pp-accent-soft)' : '#ffffff' }}; color: {{ $prio->share_with_folk ? 'var(--pp-accent-text)' : '#64748b' }};">
                                {{ $prio->share_with_folk ? '💕' : '🔒' }}
                            </button>
                            <button type="button"
                                    @click="openItemModal(@js($prioPayload))"
                                    class="rounded-lg px-2 py-1 text-xs text-slate-500 hover:text-slate-800 cursor-pointer">✏️</button>
                        </div>
                    </div>
                @empty
                    <div class="pp-card-soft p-4 text-center text-xs text-slate-500">
                        ยังไม่ได้ปักหมุด Top 3 ของวันนี้ — เลือกงานสำคัญที่สุดสัก 1–3 อย่างสิ ✨
                    </div>
                @endforelse
            </div>

            @if ($topPriorities->count() < 3)
                <form method="POST" action="{{ route('partner-planner.items.store') }}" class="mt-3 flex gap-2">
                    @csrf
                    <input type="hidden" name="plan_date" value="{{ $dateStr }}">
                    <input type="hidden" name="item_type" value="todo">
                    <input type="hidden" name="is_top_priority" value="1">
                    <input type="hidden" name="color_tag" value="rose">
                    <input type="text" name="title" required maxlength="180"
                           placeholder="เพิ่มเป้าหมายสำคัญข้อที่ {{ $topPriorities->count() + 1 }}..."
                           class="pp-input text-xs sm:text-sm">
                    <button type="submit" class="pp-btn-soft shrink-0">ปักหมุด 🌟</button>
                </form>
            @endif
        </div>

        {{-- Couple Free-Time Match Card --}}
        <div class="pp-card p-5 lg:col-span-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-lg">💕</span>
                        <h2 class="text-base font-extrabold text-slate-800">คิวว่างตรงกับโฟล์ค</h2>
                    </div>
                    <button type="button" @click="switchTab('calendar')" class="text-xs font-semibold underline cursor-pointer" style="color: var(--pp-accent-text);">
                        ดูทั้งสัปดาห์ →
                    </button>
                </div>

                @if (! $profile->share_folk_shifts)
                    <div class="pp-card-soft p-3.5 text-xs text-slate-600">
                        ปิดการแสดงตารางโฟล์คอยู่ — เปิดได้ที่แท็บ <strong>ตั้งค่า</strong>
                    </div>
                @else
                    <div class="pp-card-soft p-3.5 space-y-2">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="font-semibold text-slate-600">ตารางโฟล์ควันนี้:</span>
                            @if ($todayShift)
                                <span class="pp-pill">{{ $todayShift['icon'] ?? '📌' }} {{ $todayShift['label'] ?? $todayShift['title'] }}</span>
                            @else
                                <span class="pp-pill">✨ ไม่มีกะงานที่บันทึก</span>
                            @endif
                        </div>

                        @if (! ($coupleMatch['has_schedule_data'] ?? false))
                            <div class="text-xs text-slate-500 pt-1">
                                ยังไม่มีข้อมูลตารางกะของโฟล์ค (รอซิงก์จาก Google Calendar) — กดส่งนัดให้โฟล์คด้านล่างได้เลย 💌
                            </div>
                        @elseif (count($matchedSlots) > 0)
                            <div class="pt-1">
                                <div class="text-xs font-bold mb-1.5" style="color: var(--pp-accent-text);">
                                    เวลาว่างตรงกัน (09:00–22:00):
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($matchedSlots as $slot)
                                        <span class="inline-flex items-center rounded-xl bg-white border px-2.5 py-1 text-xs font-bold tabular-nums text-slate-700"
                                              style="border-color: var(--pp-border);">
                                            🕒 {{ $slot['label'] }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="text-xs text-slate-500 pt-1">
                                วันนี้คิวยังไม่ตรงกันช่วงกลางวัน — ส่งข้อความนัดกันตอนค่ำได้นะ 💌
                            </div>
                        @endif
                    </div>

                    @if ($coupleUpcoming->isNotEmpty())
                        <div class="mt-3 space-y-1.5">
                            <div class="text-[11px] font-bold text-slate-500">แผนเดต / Couple Space เร็วๆ นี้:</div>
                            @foreach ($coupleUpcoming->take(2) as $cItem)
                                <div class="flex items-center justify-between text-xs rounded-xl border px-3 py-2 bg-white" style="border-color: var(--pp-border);">
                                    <span class="font-semibold text-slate-700 truncate">{{ $cItem->title }}</span>
                                    <span class="text-[11px] text-slate-500 shrink-0 ml-2">{{ $cItem->target_date?->format('d/m') }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
            </div>

            <div class="mt-3 pt-3 border-t flex items-center justify-between gap-2" style="border-color: var(--pp-border);">
                <span class="text-[11px] text-slate-500">กด 💕 บนรายการใดก็ได้เพื่อแชร์ให้โฟล์คเห็น</span>
                <button type="button"
                        @click="openItemModal({ item_type: 'appointment', category: 'date', plan_date: '{{ $dateStr }}', share_with_folk: true, start_time: '18:30', end_time: '20:30' })"
                        class="pp-btn-soft py-1.5 px-2.5 text-xs shrink-0">
                    + นัดกับโฟล์ค
                </button>
            </div>
        </div>
    </div>

    {{-- Row 3: Visual Daily Time-Blocks & To-Do List --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {{-- Daily Time-Blocking Schedule --}}
        <div class="pp-card p-5 lg:col-span-7 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-extrabold text-slate-800">จัดตารางเวลา (Time-Blocks) ⏰</h2>
                    <p class="text-xs text-slate-500">วางแผนเป็นช่วงเวลา จะได้ไม่หลุดโฟกัสและมีเวลาพัก</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="openItemModal({ item_type: 'timeblock', plan_date: '{{ $dateStr }}', start_time: '09:00', end_time: '11:00', color_tag: 'lavender' })" class="pp-btn-ghost py-1 px-2 text-xs">เช้า</button>
                    <button type="button" @click="openItemModal({ item_type: 'timeblock', plan_date: '{{ $dateStr }}', start_time: '13:30', end_time: '15:30', color_tag: 'mint' })" class="pp-btn-ghost py-1 px-2 text-xs">บ่าย</button>
                    <button type="button" @click="openItemModal({ item_type: 'timeblock', plan_date: '{{ $dateStr }}', start_time: '19:00', end_time: '21:00', color_tag: 'peach' })" class="pp-btn-ghost py-1 px-2 text-xs">เย็น</button>
                    <button type="button" @click="openItemModal({ item_type: 'timeblock', plan_date: '{{ $dateStr }}' })" class="pp-btn-soft py-1.5 px-3 text-xs">+ เพิ่ม</button>
                </div>
            </div>

            @if ($timeBlocks->isEmpty())
                <div class="pp-card-soft p-6 text-center space-y-2">
                    <div class="text-2xl">🗓️</div>
                    <p class="text-sm font-bold text-slate-700">ยังไม่มี Time-Block ของวันนี้</p>
                    <p class="text-xs text-slate-500">ลองจัดช่วงเวลาทำงาน พักผ่อน หรือเวลาทานข้าวดูนะ</p>
                </div>
            @else
                <div class="space-y-2.5">
                    @foreach ($timeBlocks as $block)
                        @php
                            $pal = $block->colorPalette();
                            $cat = $block->categoryMeta();
                        @endphp
                        <div class="rounded-2xl border p-3.5 transition flex items-start justify-between gap-3 {{ $block->is_done ? 'opacity-65' : '' }}"
                             style="background-color: {{ $pal['bg'] }}; border-color: {{ $pal['border'] }};">
                            <div class="flex items-start gap-3 min-w-0">
                                <button type="button" @click="toggleItem({{ $block->id }})"
                                        class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-[11px] font-bold cursor-pointer"
                                        style="background-color: {{ $block->is_done ? $pal['dot'] : '#ffffff' }}; border-color: {{ $pal['dot'] }}; color: {{ $block->is_done ? '#ffffff' : $pal['text'] }};">
                                    {{ $block->is_done ? '✓' : '' }}
                                </button>
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($block->start_time)
                                            <span class="rounded-lg bg-white px-2 py-0.5 text-[11px] font-extrabold tabular-nums" style="color: {{ $pal['text'] }};">
                                                {{ $block->formattedTimeRange() }}
                                            </span>
                                        @endif
                                        <span class="text-xs font-bold" style="color: {{ $pal['text'] }};">{{ $cat['emoji'] }} {{ $cat['label'] }}</span>
                                        @if ($block->share_with_folk)
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold" style="color: var(--pp-accent-text);">แชร์ให้โฟล์ค 💕</span>
                                        @endif
                                        @if ($block->reminder_minutes !== null)
                                            <span class="text-[11px]" title="เตือนก่อน {{ $block->reminder_minutes }} นาที">🔔</span>
                                        @endif
                                    </div>
                                    <div class="text-sm font-extrabold {{ $block->is_done ? 'line-through text-slate-500' : 'text-slate-800' }}">
                                        {{ $block->title }}
                                    </div>
                                    @if ($block->location)
                                        <div class="text-xs text-slate-600">📍 {{ $block->location }}</div>
                                    @endif
                                    @if ($block->notes)
                                        <div class="text-xs text-slate-600">{{ $block->notes }}</div>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                @php
                                    $blockPayload = [
                                        'id' => $block->id,
                                        'plan_date' => $block->plan_date?->toDateString(),
                                        'item_type' => $block->item_type,
                                        'title' => $block->title,
                                        'notes' => $block->notes,
                                        'category' => $block->category,
                                        'color_tag' => $block->color_tag,
                                        'start_time' => $block->start_time,
                                        'end_time' => $block->end_time,
                                        'location' => $block->location,
                                        'is_top_priority' => $block->is_top_priority,
                                        'share_with_folk' => $block->share_with_folk,
                                        'reminder_minutes' => $block->reminder_minutes,
                                    ];
                                @endphp
                                <button type="button" @click="toggleItem({{ $block->id }}, 'share_with_folk')"
                                        class="rounded-lg bg-white px-2 py-1 text-xs border cursor-pointer"
                                        style="border-color: {{ $pal['border'] }};"
                                        title="สลับการแชร์ให้โฟล์ค">
                                    {{ $block->share_with_folk ? '💕' : '🔒' }}
                                </button>
                                <button type="button"
                                        @click="openItemModal(@js($blockPayload))"
                                        class="rounded-lg bg-white px-2 py-1 text-xs border cursor-pointer"
                                        style="border-color: {{ $pal['border'] }};" title="แก้ไข">✏️</button>
                                <form method="POST" action="{{ route('partner-planner.items.destroy', $block) }}"
                                      data-confirm="ลบช่วงเวลา '{{ $block->title }}' ?" data-confirm-danger="1">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg bg-white px-2 py-1 text-xs text-rose-600 border cursor-pointer" style="border-color: {{ $pal['border'] }};" title="ลบ">🗑️</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- To-Do Checklist & Undated Backlog --}}
        <div class="pp-card p-5 lg:col-span-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-extrabold text-slate-800">To-Do List วันนี้ 📝</h2>
                    <p class="text-xs text-slate-500">งานยิบย่อยที่ต้องเช็กให้ครบ</p>
                </div>
                <span class="pp-pill tabular-nums">{{ $todos->where('is_done', true)->count() }}/{{ $todos->count() }}</span>
            </div>

            <form method="POST" action="{{ route('partner-planner.items.store') }}" class="flex gap-2">
                @csrf
                <input type="hidden" name="plan_date" value="{{ $dateStr }}">
                <input type="hidden" name="item_type" value="todo">
                <input type="hidden" name="color_tag" value="lavender">
                <input type="text" name="title" required maxlength="180" placeholder="เพิ่มสิ่งที่ต้องทำวันนี้..." class="pp-input text-xs sm:text-sm">
                <button type="submit" class="pp-btn-primary shrink-0 px-3 text-xs">เพิ่ม</button>
            </form>

            <div class="space-y-2">
                @forelse ($todos as $todo)
                    <div class="flex items-center justify-between gap-2 rounded-xl border px-3 py-2 bg-white" style="border-color: var(--pp-border);">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <button type="button" @click="toggleItem({{ $todo->id }})"
                                    class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-[11px] font-bold cursor-pointer"
                                    style="{{ $todo->is_done ? 'background-color: var(--pp-accent); border-color: var(--pp-accent); color: #ffffff;' : 'background-color: #ffffff; border-color: var(--pp-border);' }}">
                                {{ $todo->is_done ? '✓' : '' }}
                            </button>
                            <span class="text-sm truncate {{ $todo->is_done ? 'line-through text-slate-400' : 'text-slate-700 font-medium' }}">
                                {{ $todo->title }}
                            </span>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            @php
                                $todoPayload = [
                                    'id' => $todo->id,
                                    'plan_date' => $todo->plan_date?->toDateString(),
                                    'item_type' => $todo->item_type,
                                    'title' => $todo->title,
                                    'notes' => $todo->notes,
                                    'category' => $todo->category,
                                    'color_tag' => $todo->color_tag,
                                    'start_time' => $todo->start_time,
                                    'end_time' => $todo->end_time,
                                    'location' => $todo->location,
                                    'is_top_priority' => $todo->is_top_priority,
                                    'share_with_folk' => $todo->share_with_folk,
                                    'reminder_minutes' => $todo->reminder_minutes,
                                ];
                            @endphp
                            <button type="button" @click="toggleItem({{ $todo->id }}, 'share_with_folk')" class="text-xs px-1 cursor-pointer" title="แชร์ให้โฟล์ค">
                                {{ $todo->share_with_folk ? '💕' : '🔒' }}
                            </button>
                            <button type="button" @click="openItemModal(@js($todoPayload))" class="text-xs px-1 text-slate-400 hover:text-slate-700 cursor-pointer" title="แก้ไข">✏️</button>
                            <form method="POST" action="{{ route('partner-planner.items.destroy', $todo) }}" data-confirm="ลบรายการ '{{ $todo->title }}' ?" data-confirm-danger="1">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-slate-400 hover:text-rose-600 px-1 cursor-pointer">✕</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 text-center py-3">ยังไม่มีรายการ To-Do เพิ่มด้านบนได้เลย ✨</p>
                @endforelse
            </div>

            @if ($backlogTodos->isNotEmpty())
                <div class="pt-3 border-t space-y-2" style="border-color: var(--pp-border);">
                    <div class="text-xs font-bold text-slate-500">งานค้างที่ยังไม่ลงวัน ({{ $backlogTodos->count() }})</div>
                    @foreach ($backlogTodos as $bTodo)
                        <div class="flex items-center justify-between gap-2 rounded-xl px-3 py-1.5 text-xs bg-slate-50 border border-slate-200">
                            <span class="truncate text-slate-700">{{ $bTodo->title }}</span>
                            <form method="POST" action="{{ route('partner-planner.items.update', $bTodo) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="plan_date" value="{{ $dateStr }}">
                                <input type="hidden" name="item_type" value="{{ $bTodo->item_type }}">
                                <input type="hidden" name="title" value="{{ $bTodo->title }}">
                                <input type="hidden" name="category" value="{{ $bTodo->category }}">
                                <input type="hidden" name="color_tag" value="{{ $bTodo->color_tag }}">
                                <input type="hidden" name="is_top_priority" value="{{ $bTodo->is_top_priority ? 1 : 0 }}">
                                <input type="hidden" name="share_with_folk" value="{{ $bTodo->share_with_folk ? 1 : 0 }}">
                                <button type="submit" class="font-bold cursor-pointer" style="color: var(--pp-accent-text);">ดึงมาวันนี้</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
