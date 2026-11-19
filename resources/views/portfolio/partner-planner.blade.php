<x-portfolio-layout>
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-rose-50 text-xl border border-rose-200">📅</span>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Partner Daily Planner &amp; Couple Sync</h1>
                    <p class="text-sm text-slate-500">ตั้งค่าระบบเข้าใช้งานของแฟน ดูตารางที่แฟนแชร์ และจับคู่เวลาว่างตรงกันกับตารางกะ SOC ของมึง</p>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('portfolio.couple.index') }}"
               class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                💕 Couple Space
            </a>
            <a href="{{ route('partner-planner.index') }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 px-4 py-2 text-xs font-semibold text-white">
                เปิดหน้า Planner แฟน (/daily-planner) ↗
            </a>
        </div>
    </div>

    @if (! $tablesReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800 space-y-2">
            <div class="font-bold">ยังไม่ได้สร้างตารางฐานข้อมูล Partner Planner</div>
            <p>ไปที่ <a href="{{ route('admin.system') }}" class="underline font-semibold">/admin/system</a> แล้วกด <strong>Run Migrations</strong> ก่อนนะ</p>
        </div>
    @else
        {{-- Magic Link Banner (shown once right after generation) --}}
        @if (session('magic_link_url'))
            <div class="rounded-2xl border border-emerald-300 bg-emerald-50 p-5 space-y-3"
                 x-data="{
                     url: @js(session('magic_link_url')),
                     copied: false,
                     init() {
                         if (window.QRCode && this.$refs.qrCanvas) {
                             window.QRCode.toCanvas(this.$refs.qrCanvas, this.url, { width: 156, margin: 1 });
                         }
                     },
                     copy() {
                         navigator.clipboard.writeText(this.url).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000); });
                     }
                 }">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1.5 min-w-0">
                        <div class="text-sm font-bold text-emerald-800">🔗 ลิงก์เข้าใช้งานแบบ 1-Tap (ส่งให้แฟนทาง LINE ได้เลย)</div>
                        <p class="text-xs text-emerald-700">ลิงก์นี้แสดงครั้งเดียวเพื่อความปลอดภัย — แฟนเปิดแล้วกด "เพิ่มไปยังหน้าจอโฮม" จะจำเครื่องให้อัตโนมัติ 90 วัน</p>
                        <div class="flex items-center gap-2 pt-1">
                            <input type="text" readonly :value="url" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-1.5 text-xs font-mono text-slate-700">
                            <button type="button" @click="copy()" class="shrink-0 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-1.5 text-xs font-bold text-white cursor-pointer">
                                <span x-text="copied ? 'คัดลอกแล้ว ✓' : 'คัดลอกลิงก์'"></span>
                            </button>
                        </div>
                    </div>
                    <canvas x-ref="qrCanvas" class="rounded-xl border border-emerald-200 bg-white p-1.5 shrink-0"></canvas>
                </div>
            </div>
        @endif

        {{-- Optional Cycle Care Hint (only if partner explicitly opted in) --}}
        @if ($cycleHint)
            <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800 flex items-center gap-2.5">
                <span class="text-lg">🌷</span>
                <span>{{ $cycleHint }}</span>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Left: Setup & Access Control --}}
            <div class="lg:col-span-1 space-y-5">
                <form method="POST" action="{{ route('portfolio.partner-planner.config') }}" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
                    @csrf
                    <div>
                        <h2 class="text-base font-bold text-slate-900">ตั้งค่าการเข้าใช้งานของแฟน 🔒</h2>
                        <p class="text-xs text-slate-500">แฟนเข้าที่ <code class="font-mono">/daily-planner</code> โดยไม่เห็นข้อมูลการเงินใน <code class="font-mono">/portfolio/*</code></p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">ชื่อเล่นแฟน</label>
                            <input type="text" name="partner_name" value="{{ $profile->partner_name }}" required maxlength="80"
                                   class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">ธีมพาสเทลเริ่มต้น</label>
                            <select name="theme_preset" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900">
                                @foreach (\App\Models\PartnerPlanner\PlannerProfile::THEMES as $tKey => $tMeta)
                                    <option value="{{ $tKey }}" {{ $profile->theme_preset === $tKey ? 'selected' : '' }}>
                                        {{ $tMeta['emoji'] }} {{ $tMeta['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">ชื่อหัวแอป (PWA Name)</label>
                        <input type="text" name="planner_title" value="{{ $profile->planner_title }}" required maxlength="120"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">
                            รหัส PIN เข้าใช้งาน
                            <span class="font-normal text-slate-400">({{ $profile->hasPinConfigured() ? 'ตั้งไว้แล้ว — กรอกเฉพาะเมื่อต้องการเปลี่ยน' : 'ยังไม่ได้ตั้ง!' }})</span>
                        </label>
                        <input type="password" name="pin" minlength="4" maxlength="16" inputmode="numeric"
                               placeholder="{{ $profile->hasPinConfigured() ? '•••• (เว้นว่างถ้าไม่เปลี่ยน)' : 'ตั้ง PIN 4-16 ตัว' }}"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Google Email ของแฟน (ไม่บังคับ — คั่นด้วยคอมมาได้)</label>
                        <input type="text" name="allowed_google_emails" value="{{ $profile->allowed_google_emails }}"
                               placeholder="เช่น girlfriend@gmail.com"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900">
                        <p class="mt-1 text-[11px] text-slate-400">ใช้ OAuth ตัวเดียวกับเว็บหลักโดยอัตโนมัติ (เข้าได้เฉพาะ /daily-planner)</p>
                    </div>

                    <label class="flex items-start gap-2.5 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox" name="share_folk_shifts" value="1" class="mt-0.5 rounded border-slate-300"
                               {{ $profile->share_folk_shifts ? 'checked' : '' }}>
                        <span>แชร์ตารางกะ SOC ของมึง (ว่าง/ติดกะ) ให้แฟนเห็นใน Planner เพื่อนัดเวลาว่างตรงกัน</span>
                    </label>

                    <button type="submit" class="w-full rounded-xl bg-brand-600 hover:bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                        บันทึกการตั้งค่า
                    </button>
                </form>

                {{-- Magic Link + Revoke Actions --}}
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">ทางลัดเข้าแอป &amp; ล้างการจำเครื่อง</h3>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('portfolio.partner-planner.magic-link') }}">
                            @csrf
                            <button type="submit" class="rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-semibold text-white">
                                🔗 สร้าง Magic Link / QR Code ใหม่
                            </button>
                        </form>
                        <form method="POST" action="{{ route('portfolio.partner-planner.revoke') }}"
                              data-confirm="ยกเลิกการจำเครื่องและ Magic Link เก่าทั้งหมดของแฟน?" data-confirm-danger="1">
                            @csrf
                            <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 px-3.5 py-2 text-xs font-semibold text-rose-700">
                                🚪 เตะออกจากทุกเครื่อง
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Right: Couple Free-Time Matcher & Partner Shared Items --}}
            <div class="lg:col-span-2 space-y-5">
                {{-- 7-Day Free-Time Matcher --}}
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">จับคู่เวลาว่างตรงกัน 7 วันข้างหน้า 💕</h2>
                            <p class="text-xs text-slate-500">เทียบกะงาน SOC ของมึง (Google Calendar) กับแพลนของ {{ $profile->partner_name }}</p>
                        </div>
                        @if (! ($coupleMatch['is_calendar_connected'] ?? false))
                            <a href="{{ route('portfolio.health.index') }}" class="text-xs font-semibold text-brand-600 underline">เชื่อม Google Calendar →</a>
                        @endif
                    </div>

                    <div class="space-y-2.5">
                        @if (! ($coupleMatch['has_schedule_data'] ?? false))
                            <div class="rounded-xl border border-dashed border-slate-200 p-4 text-xs text-slate-500">
                                ยังไม่มีข้อมูลกะงานจาก Google Calendar — กด <a href="{{ route('portfolio.health.index') }}" class="font-semibold text-brand-600 underline">ซิงก์ปฏิทินในหน้า Health Cockpit</a> เพื่อเทียบเวลาว่างอัตโนมัติ
                            </div>
                        @else
                        @foreach (($coupleMatch['days'] ?? []) as $dStr => $dInfo)
                            @php
                                $dCarbon = \Carbon\Carbon::parse($dStr);
                                $shift = $dInfo['folk_shift'];
                            @endphp
                            <div class="rounded-xl border border-slate-200 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                        <span>{{ $dCarbon->format('D d/m') }}</span>
                                        @if ($shift)
                                            <span class="rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                                {{ $shift['icon'] ?? '📌' }} {{ $shift['label'] ?? $shift['title'] }}
                                            </span>
                                        @else
                                            <span class="rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500">ไม่มีกะระบุ</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap gap-1.5">
                                    @if ($dInfo['has_match'])
                                        @foreach ($dInfo['matched_slots'] as $slot)
                                            <span class="rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1 text-xs font-bold text-emerald-700">
                                                💕 ว่างตรงกัน {{ $slot['label'] }}
                                            </span>
                                        @endforeach
                                    @else
                                        <span class="text-xs text-slate-400">ไม่มีช่วงว่างตรงกัน (09:00–22:00)</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @endif
                    </div>
                </div>

                {{-- Shared Partner Items --}}
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">รายการที่ {{ $profile->partner_name }} แชร์ให้มึงเห็น (14 วัน) 📅</h2>
                        <p class="text-xs text-slate-500">แสดงเฉพาะรายการที่แฟนกดปุ่ม 💕 แชร์เท่านั้น (ไดอารี่/รายจ่าย/รอบเดือนส่วนตัวถูกซ่อนไว้)</p>
                    </div>

                    @if ($sharedItems->isEmpty())
                        <div class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-400">
                            ยังไม่มีรายการที่แฟนกดแชร์ในช่วง 14 วันข้างหน้า
                        </div>
                    @else
                        <div class="space-y-2">
                            @foreach ($sharedItems as $sItem)
                                <div class="rounded-xl border border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-slate-800 {{ $sItem->is_done ? 'line-through opacity-60' : '' }}">
                                            {{ $sItem->title }}
                                        </div>
                                        <div class="text-xs text-slate-500">
                                            {{ $sItem->plan_date?->format('d/m/Y') }}
                                            @if ($sItem->start_time) · ⏰ {{ $sItem->formattedTimeRange() }} @endif
                                            @if ($sItem->location) · 📍 {{ $sItem->location }} @endif
                                        </div>
                                    </div>
                                    <span class="rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700 shrink-0">
                                        {{ $sItem->is_done ? 'เสร็จแล้ว ✓' : 'นัดไว้' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
</x-portfolio-layout>
