<x-partner-planner-layout :profile="$profile">
@php
    $thaiDays = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
    $thaiMonthsFull = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    $thaiMonthsShort = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $thaiDateHeading = 'วัน' . $thaiDays[$selectedDate->dayOfWeek] . 'ที่ ' . $selectedDate->day . ' ' . $thaiMonthsFull[$selectedDate->month] . ' ' . ($selectedDate->year + 543);
    $thaiMonthHeading = $thaiMonthsFull[$activeMonth->month] . ' ' . ($activeMonth->year + 543);

    $prevDate = $selectedDate->copy()->subDay()->toDateString();
    $nextDate = $selectedDate->copy()->addDay()->toDateString();
    $todayStr = $now->toDateString();
    $isToday = $dateStr === $todayStr;
    $waterGoal = max(500, (int) $profile->water_goal_ml);
    $waterMl = (int) ($dailyLog?->water_ml ?? 0);
    $waterPct = min(100, (int) round(($waterMl / $waterGoal) * 100));
@endphp

<div x-data="partnerPlannerApp({
        initialTab: @js($activeTab),
        dateStr: @js($dateStr),
        todayStr: @js($todayStr),
        waterMl: {{ $waterMl }},
        waterGoal: {{ $waterGoal }},
        currentMood: @js($dailyLog?->mood),
        reminders: @js($todayReminders),
        csrf: @js(csrf_token())
     })"
     x-init="initApp()"
     class="flex-1 flex flex-col">

    {{-- Top Sticky Header --}}
    <header class="pp-header">
        <div class="mx-auto max-w-6xl px-4 py-3 sm:px-6 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <img src="/planner-icon-192.png" alt="Planner" class="h-10 w-10 rounded-xl shrink-0 border" style="border-color: var(--pp-border);">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-800 truncate">{{ $profile->planner_title }}</h1>
                        <span class="pp-pill hidden sm:inline-flex">ของ {{ $profile->partner_name }} 💕</span>
                    </div>
                    <p class="text-xs text-slate-500 truncate">{{ $thaiDateHeading }}</p>
                </div>
            </div>

            {{-- Desktop Nav Tabs --}}
            <nav class="hidden md:flex items-center gap-1" aria-label="Planner Navigation">
                <button type="button" @click="switchTab('today')" :class="tab === 'today' ? 'is-active' : ''" class="pp-tab-desktop">
                    <span>☀️</span><span>วันนี้</span>
                </button>
                <button type="button" @click="switchTab('calendar')" :class="tab === 'calendar' ? 'is-active' : ''" class="pp-tab-desktop">
                    <span>📅</span><span>ปฏิทิน</span>
                </button>
                <button type="button" @click="switchTab('wellness')" :class="tab === 'wellness' ? 'is-active' : ''" class="pp-tab-desktop">
                    <span>🌷</span><span>สุขภาพ &amp; ใจ</span>
                </button>
                <button type="button" @click="switchTab('money')" :class="tab === 'money' ? 'is-active' : ''" class="pp-tab-desktop">
                    <span>🧋</span><span>เงินเบาๆ</span>
                </button>
                <button type="button" @click="switchTab('settings')" :class="tab === 'settings' ? 'is-active' : ''" class="pp-tab-desktop">
                    <span>⚙️</span><span>ตั้งค่า</span>
                </button>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                <button type="button" @click="openItemModal({ item_type: 'timeblock', plan_date: '{{ $dateStr }}' })"
                        class="pp-btn-primary text-xs sm:text-sm py-2 px-3">
                    <span>＋</span>
                    <span class="hidden sm:inline">เพิ่มแพลน</span>
                    <span class="sm:hidden">เพิ่ม</span>
                </button>
            </div>
        </div>
    </header>

    {{-- Main Workspace --}}
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-5 sm:px-6 space-y-5">
        {{-- Date Navigator Strip --}}
        <div class="pp-card px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <a href="{{ route('partner-planner.index', ['date' => $prevDate, 'month' => substr($prevDate, 0, 7)]) }}"
                   x-bind:href="`{{ route('partner-planner.index') }}?date={{ $prevDate }}&month={{ substr($prevDate, 0, 7) }}&tab=${tab}`"
                   class="pp-btn-ghost py-1.5 px-2.5 text-xs" title="วันก่อนหน้า">◀</a>
                <a href="{{ route('partner-planner.index', ['date' => $todayStr, 'month' => substr($todayStr, 0, 7)]) }}"
                   x-bind:href="`{{ route('partner-planner.index') }}?date={{ $todayStr }}&month={{ substr($todayStr, 0, 7) }}&tab=${tab}`"
                   class="{{ $isToday ? 'pp-btn-soft' : 'pp-btn-ghost' }} py-1.5 px-3 text-xs font-bold">
                    วันนี้
                </a>
                <a href="{{ route('partner-planner.index', ['date' => $nextDate, 'month' => substr($nextDate, 0, 7)]) }}"
                   x-bind:href="`{{ route('partner-planner.index') }}?date={{ $nextDate }}&month={{ substr($nextDate, 0, 7) }}&tab=${tab}`"
                   class="pp-btn-ghost py-1.5 px-2.5 text-xs" title="วันถัดไป">▶</a>
                <span class="text-xs sm:text-sm font-bold text-slate-700 ml-1">{{ $thaiDateHeading }}</span>
            </div>

            <form method="GET" action="{{ route('partner-planner.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" :value="tab">
                <input type="date" name="date" value="{{ $dateStr }}" onchange="this.form.submit()"
                       class="pp-input py-1.5 px-2.5 text-xs w-auto">
            </form>
        </div>

        {{-- Upcoming Reminder Banner (client-side live check) --}}
        <div x-show="dueBanner" x-cloak class="pp-card-soft px-4 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 text-xs sm:text-sm font-semibold" style="color: var(--pp-accent-text);">
                <span class="text-lg">🔔</span>
                <span x-text="dueBanner"></span>
            </div>
            <button type="button" @click="dueBanner = null" class="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer">ปิด</button>
        </div>

        {{-- Tab 1: Today --}}
        <section x-show="tab === 'today'" x-cloak>
            @include('partner-planner.partials.today')
        </section>

        {{-- Tab 2: Calendar --}}
        <section x-show="tab === 'calendar'" x-cloak>
            @include('partner-planner.partials.calendar')
        </section>

        {{-- Tab 3: Wellness (Habits, Mood/Diary, Water, Period Cycle) --}}
        <section x-show="tab === 'wellness'" x-cloak>
            @include('partner-planner.partials.wellness')
        </section>

        {{-- Tab 4: Money (Light Personal Expenses & Income) --}}
        <section x-show="tab === 'money'" x-cloak>
            @include('partner-planner.partials.money')
        </section>

        {{-- Tab 5: Settings & PWA --}}
        <section x-show="tab === 'settings'" x-cloak>
            @include('partner-planner.partials.settings')
        </section>

        {{-- Safe spacer for mobile bottom bar --}}
        <div class="md:hidden h-20" aria-hidden="true"></div>
    </main>

    {{-- Mobile Bottom Navigation --}}
    <nav class="pp-bottom-nav md:hidden" aria-label="Mobile Planner Tabs">
        <div class="grid grid-cols-5">
            <button type="button" @click="switchTab('today')" :class="tab === 'today' ? 'is-active' : ''" class="pp-bottom-item">
                <span class="pp-bottom-dot">☀️</span>
                <span>วันนี้</span>
            </button>
            <button type="button" @click="switchTab('calendar')" :class="tab === 'calendar' ? 'is-active' : ''" class="pp-bottom-item">
                <span class="pp-bottom-dot">📅</span>
                <span>ปฏิทิน</span>
            </button>
            <button type="button" @click="switchTab('wellness')" :class="tab === 'wellness' ? 'is-active' : ''" class="pp-bottom-item">
                <span class="pp-bottom-dot">🌷</span>
                <span>สุขภาพ</span>
            </button>
            <button type="button" @click="switchTab('money')" :class="tab === 'money' ? 'is-active' : ''" class="pp-bottom-item">
                <span class="pp-bottom-dot">🧋</span>
                <span>รายจ่าย</span>
            </button>
            <button type="button" @click="switchTab('settings')" :class="tab === 'settings' ? 'is-active' : ''" class="pp-bottom-item">
                <span class="pp-bottom-dot">⚙️</span>
                <span>ตั้งค่า</span>
            </button>
        </div>
    </nav>

    {{-- Modals --}}
    @include('partner-planner.partials.modals')
</div>

<script>
function partnerPlannerApp(cfg) {
    return {
        tab: cfg.initialTab || 'today',
        dateStr: cfg.dateStr,
        todayStr: cfg.todayStr,
        waterMl: cfg.waterMl || 0,
        waterGoal: cfg.waterGoal || 2000,
        currentMood: cfg.currentMood || null,
        reminders: cfg.reminders || [],
        csrf: cfg.csrf,
        dueBanner: null,
        notifPermission: ('Notification' in window) ? Notification.permission : 'unsupported',
        deferredPwaPrompt: null,

        itemModalOpen: false,
        editingItemId: null,
        itemForm: {
            plan_date: cfg.dateStr,
            item_type: 'timeblock',
            title: '',
            notes: '',
            category: 'personal',
            color_tag: 'rose',
            start_time: '09:00',
            end_time: '10:00',
            location: '',
            is_top_priority: false,
            share_with_folk: false,
            reminder_minutes: ''
        },

        habitModalOpen: false,
        calMode: 'week',

        initApp() {
            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                this.deferredPwaPrompt = e;
            });
            this.checkReminders();
            setInterval(() => this.checkReminders(), 60000);
        },

        switchTab(name) {
            this.tab = name;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            window.history.replaceState({}, '', url.toString());
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        get waterPercent() {
            return Math.min(100, Math.round((this.waterMl / Math.max(1, this.waterGoal)) * 100));
        },

        openItemModal(preset = {}) {
            this.editingItemId = preset.id || null;
            this.itemForm = {
                plan_date: preset.plan_date !== undefined ? preset.plan_date : this.dateStr,
                item_type: preset.item_type || 'timeblock',
                title: preset.title || '',
                notes: preset.notes || '',
                category: preset.category || 'personal',
                color_tag: preset.color_tag || 'rose',
                start_time: preset.start_time || (preset.item_type === 'todo' ? '' : '09:00'),
                end_time: preset.end_time || (preset.item_type === 'todo' ? '' : '10:00'),
                location: preset.location || '',
                is_top_priority: Boolean(preset.is_top_priority),
                share_with_folk: Boolean(preset.share_with_folk),
                reminder_minutes: preset.reminder_minutes !== undefined && preset.reminder_minutes !== null ? String(preset.reminder_minutes) : ''
            };
            this.itemModalOpen = true;
        },

        async toggleItem(id, field = 'is_done') {
            try {
                const res = await fetch(`/daily-planner/items/${id}/toggle`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf
                    },
                    body: JSON.stringify({ field })
                });
                const data = await res.json();
                if (data.success) {
                    if (window.flashToast) window.flashToast({ message: data.message, type: 'success', timer: 1800 });
                    setTimeout(() => window.location.reload(), 250);
                }
            } catch (e) {
                window.location.reload();
            }
        },

        async adjustWater(delta) {
            try {
                const res = await fetch('/daily-planner/water', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf
                    },
                    body: JSON.stringify({ log_date: this.dateStr, delta_ml: delta })
                });
                const data = await res.json();
                if (data.success) {
                    this.waterMl = data.water_ml;
                    if (window.flashToast) window.flashToast({ message: data.message, type: 'success', timer: 1600 });
                }
            } catch (e) {
                console.error(e);
            }
        },

        async quickMood(moodKey) {
            try {
                const res = await fetch('/daily-planner/daily-log', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf
                    },
                    body: JSON.stringify({ log_date: this.dateStr, mood: moodKey })
                });
                const data = await res.json();
                if (data.success) {
                    this.currentMood = moodKey;
                    if (window.flashToast) window.flashToast({ message: 'บันทึกอารมณ์วันนี้แล้ว 💕', type: 'success', timer: 1600 });
                }
            } catch (e) {
                console.error(e);
            }
        },

        async toggleHabit(habitId, logDate) {
            try {
                const res = await fetch(`/daily-planner/habits/${habitId}/toggle`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf
                    },
                    body: JSON.stringify({ log_date: logDate })
                });
                const data = await res.json();
                if (data.success) {
                    window.location.reload();
                }
            } catch (e) {
                window.location.reload();
            }
        },

        checkReminders() {
            if (!this.reminders || !this.reminders.length || this.dateStr !== this.todayStr) return;
            const now = new Date();
            const nowMins = now.getHours() * 60 + now.getMinutes();

            for (const r of this.reminders) {
                if (!r.start_time) continue;
                const [hh, mm] = r.start_time.split(':').map(Number);
                const startMins = hh * 60 + mm;
                const lead = Number(r.reminder_minutes || 15);
                const diff = startMins - nowMins;

                if (diff >= -5 && diff <= Math.max(lead, 30)) {
                    const msg = diff <= 0
                        ? `ถึงเวลา "${r.title}" (${r.start_time}) แล้วนะ!`
                        : `อีก ${diff} นาที: "${r.title}" เวลา ${r.start_time}`;
                    this.dueBanner = msg;

                    const sentKey = `pp_notified_${r.id}_${this.todayStr}`;
                    if (this.notifPermission === 'granted' && !localStorage.getItem(sentKey) && diff <= lead) {
                        localStorage.setItem(sentKey, '1');
                        try {
                            new Notification('{{ $profile->planner_title }} 🌸', {
                                body: msg + (r.location ? ` @ ${r.location}` : ''),
                                icon: '/planner-icon-192.png'
                            });
                        } catch (e) {}
                    }
                    break;
                }
            }
        },

        async requestNotifications() {
            if (!('Notification' in window)) return;
            const perm = await Notification.requestPermission();
            this.notifPermission = perm;
            if (perm === 'granted' && window.flashToast) {
                window.flashToast({ message: 'เปิดแจ้งเตือนนัดหมายเรียบร้อย 🔔', type: 'success' });
            }
        },

        installPwa() {
            if (this.deferredPwaPrompt) {
                this.deferredPwaPrompt.prompt();
                this.deferredPwaPrompt.userChoice.then(() => { this.deferredPwaPrompt = null; });
            } else if (window.Swal) {
                Swal.fire({
                    icon: 'info',
                    title: 'เพิ่ม Planner ลงหน้าจอโฮม 📲',
                    html: '<div class="text-left text-sm space-y-2"><p><strong>iPhone (Safari):</strong> แตะปุ่ม <b>แชร์ (Share)</b> ด้านล่าง แล้วเลือก <b>เพิ่มไปยังหน้าจอโฮม (Add to Home Screen)</b></p><p><strong>Android (Chrome):</strong> แตะเมนู <b>⋮</b> มุมขวาบน แล้วเลือก <b>เพิ่มลงหน้าจอหลัก / ติดตั้งแอป</b></p></div>',
                    confirmButtonText: 'เข้าใจแล้ว 💕',
                    confirmButtonColor: '{{ $profile->themeTokens()["accent"] }}'
                });
            }
        }
    };
}
</script>
</x-partner-planner-layout>
