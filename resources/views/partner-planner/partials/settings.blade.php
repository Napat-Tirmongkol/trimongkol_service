@php
    $presets = \App\Models\PartnerPlanner\PlannerProfile::THEMES;
@endphp

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
    <form method="POST" action="{{ route('partner-planner.settings.update') }}" class="pp-card p-5 lg:col-span-8 space-y-5">
        @csrf
        <div>
            <h2 class="text-base font-extrabold text-slate-800">ตั้งค่าแพลนเนอร์ &amp; ธีมสีพาสเทล 🎨</h2>
            <p class="text-xs text-slate-500">ปรับแต่งสี เป้าหมายดื่มน้ำ รอบเดือน และความเป็นส่วนตัวได้ตามใจเลย</p>
        </div>

        {{-- Theme Selector --}}
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-2">โทนสีพาสเทลที่ชอบ</label>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                @foreach ($presets as $pKey => $pMeta)
                    <label class="cursor-pointer">
                        <input type="radio" name="theme_preset" value="{{ $pKey }}" class="sr-only pp-chip-input"
                               {{ $profile->theme_preset === $pKey ? 'checked' : '' }}>
                        <div class="pp-chip-pill rounded-2xl border p-3 text-center space-y-1.5 transition"
                             style="background-color: {{ $pMeta['bg'] }}; border-color: {{ $pMeta['border'] }};">
                            <div class="mx-auto h-6 w-6 rounded-full border-2 border-white shadow-xs" style="background-color: {{ $pMeta['accent'] }};"></div>
                            <div class="text-xs font-extrabold" style="color: {{ $pMeta['accent_text'] }};">{{ $pMeta['emoji'] }} {{ $pMeta['label'] }}</div>
                        </div>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ชื่อเล่นที่แสดงบนหัวแอป</label>
                <input type="text" name="partner_name" value="{{ $profile->partner_name }}" required maxlength="80" class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ชื่อสมุดแพลนเนอร์</label>
                <input type="text" name="planner_title" value="{{ $profile->planner_title }}" required maxlength="120" class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">เป้าหมายดื่มน้ำต่อวัน (ml)</label>
                <input type="number" name="water_goal_ml" value="{{ $profile->water_goal_ml }}" min="500" max="6000" required class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">งบใช้จ่ายรายเดือน (บาท — ไม่บังคับ)</label>
                <input type="number" step="100" min="0" name="monthly_budget_limit" value="{{ $profile->monthly_budget_limit }}" placeholder="เช่น 8000" class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ความยาวรอบเดือนปกติ (วัน)</label>
                <input type="number" name="cycle_length_days" value="{{ $profile->cycle_length_days }}" min="20" max="45" required class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">จำนวนวันที่มีประจำเดือน (วัน)</label>
                <input type="number" name="period_length_days" value="{{ $profile->period_length_days }}" min="2" max="10" required class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">วันแรกของรอบเดือนล่าสุด</label>
                <input type="date" name="last_period_start" value="{{ $profile->last_period_start?->toDateString() }}" class="pp-input">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">เปลี่ยนรหัส PIN ใหม่ (เว้นว่างถ้าไม่เปลี่ยน)</label>
                <input type="password" name="new_pin" minlength="4" maxlength="16" inputmode="numeric" placeholder="••••" class="pp-input">
            </div>
        </div>

        <div class="space-y-2.5 pt-2 border-t" style="border-color: var(--pp-border);">
            <label class="flex items-start gap-2.5 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="share_folk_shifts" value="1" class="mt-0.5 rounded border-slate-300"
                       {{ $profile->share_folk_shifts ? 'checked' : '' }}>
                <span><strong>แสดงตารางกะงานโฟล์ค &amp; จับคู่เวลาว่างตรงกัน 💕</strong> (ดูว่าวันนี้/สัปดาห์นี้โฟล์คเข้ากะหรือหยุดวันไหน)</span>
            </label>
            <label class="flex items-start gap-2.5 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="share_cycle_care_hint" value="1" class="mt-0.5 rounded border-slate-300"
                       {{ $profile->share_cycle_care_hint ? 'checked' : '' }}>
                <span><strong>ส่งคำแนะนำดูแลเบาๆ ให้โฟล์คช่วงรอบเดือน 🌷</strong> (แสดงแค่คำแนะนำให้ช่วยดูแล ไม่เปิดเผยบันทึกรายวันส่วนตัว)</span>
            </label>
        </div>

        <button type="submit" class="pp-btn-primary">บันทึกการตั้งค่า ✨</button>
    </form>

    {{-- Right: PWA Install, Notifications & Lock --}}
    <div class="space-y-4 lg:col-span-4">
        <div class="pp-card p-5 space-y-3">
            <h3 class="text-sm font-extrabold text-slate-800">ติดตั้งแอปลงหน้าจอมือถือ (PWA) 📲</h3>
            <p class="text-xs text-slate-500">เพิ่มไอคอนสมุดแพลนเนอร์ไว้บนหน้าจอโฮม เปิดใช้งานเต็มจอเหมือนแอปจริงเลย</p>
            <button type="button" @click="installPwa()" class="pp-btn-primary w-full">เพิ่มลงหน้าจอโฮม 📲</button>
        </div>

        <div class="pp-card p-5 space-y-3">
            <h3 class="text-sm font-extrabold text-slate-800">การแจ้งเตือนนัดหมาย 🔔</h3>
            <p class="text-xs text-slate-500">เปิดอนุญาตแจ้งเตือนเพื่อให้เบราว์เซอร์เด้งเตือนก่อนถึงเวลานัด</p>
            <button type="button" @click="requestNotifications()" class="pp-btn-soft w-full">
                <span x-text="notifPermission === 'granted' ? 'เปิดแจ้งเตือนอยู่แล้ว ✓' : 'ขอสิทธิ์แจ้งเตือน 🔔'"></span>
            </button>
        </div>

        <div class="pp-card p-5 space-y-3">
            <h3 class="text-sm font-extrabold text-slate-800">ความปลอดภัย 🔒</h3>
            <p class="text-xs text-slate-500">ล็อกหน้าจอและออกจากระบบบนเครื่องนี้</p>
            <form method="POST" action="{{ route('partner-planner.logout') }}">
                @csrf
                <button type="submit" class="pp-btn-ghost w-full text-rose-700">ล็อกหน้าจอ Planner 🌙</button>
            </form>
        </div>
    </div>
</div>
