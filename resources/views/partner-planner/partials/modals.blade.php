{{-- Add / Edit Planner Item Modal --}}
<div x-show="itemModalOpen" x-cloak class="pp-modal-backdrop" @keydown.escape.window="itemModalOpen = false">
    <div class="pp-modal-sheet space-y-4" @click.outside="itemModalOpen = false">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--pp-border);">
            <h3 class="text-base font-extrabold text-slate-800" x-text="editingItemId ? 'แก้ไขแพลน ✏️' : 'เพิ่มแพลนใหม่ ✨'"></h3>
            <button type="button" @click="itemModalOpen = false" class="pp-btn-ghost py-1 px-2 text-xs">✕</button>
        </div>

        <form method="POST"
              :action="editingItemId ? `/daily-planner/items/${editingItemId}` : '{{ route('partner-planner.items.store') }}'"
              class="space-y-3.5">
            @csrf
            <template x-if="editingItemId">
                <input type="hidden" name="_method" value="PATCH">
            </template>
            <input type="hidden" name="redirect_tab" :value="tab">

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ประเภท</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                    @foreach (\App\Models\PartnerPlanner\PlannerItem::TYPES as $tKey => $tLabel)
                        <button type="button" @click="itemForm.item_type = '{{ $tKey }}'"
                                :class="itemForm.item_type === '{{ $tKey }}' ? 'pp-btn-soft font-bold' : 'pp-btn-ghost'"
                                class="py-1.5 px-2 text-xs justify-center">
                            {{ $tLabel }}
                        </button>
                    @endforeach
                </div>
                <input type="hidden" name="item_type" x-model="itemForm.item_type">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">ชื่อกิจกรรม / นัดหมาย *</label>
                <input type="text" name="title" x-model="itemForm.title" required maxlength="180"
                       placeholder="เช่น ทำเล็บ, ประชุม, อ่านหนังสือ, กินข้าวกับโฟล์ค" class="pp-input">
            </div>

            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">วันที่</label>
                    <input type="date" name="plan_date" x-model="itemForm.plan_date" class="pp-input text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">เวลาเริ่ม</label>
                    <input type="time" name="start_time" x-model="itemForm.start_time" class="pp-input text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">เวลาจบ</label>
                    <input type="time" name="end_time" x-model="itemForm.end_time" class="pp-input text-xs">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">หมวดหมู่</label>
                    <select name="category" x-model="itemForm.category" class="pp-input text-xs">
                        @foreach (\App\Models\PartnerPlanner\PlannerItem::CATEGORIES as $cKey => $cMeta)
                            <option value="{{ $cKey }}">{{ $cMeta['emoji'] }} {{ $cMeta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">เตือนล่วงหน้า</label>
                    <select name="reminder_minutes" x-model="itemForm.reminder_minutes" class="pp-input text-xs">
                        <option value="">ไม่เตือน</option>
                        <option value="0">เมื่อถึงเวลา</option>
                        <option value="15">ก่อน 15 นาที</option>
                        <option value="30">ก่อน 30 นาที</option>
                        <option value="60">ก่อน 1 ชั่วโมง</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">สีการ์ดพาสเทล</label>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Models\PartnerPlanner\PlannerItem::COLOR_TAGS as $colKey => $colVal)
                        <button type="button" @click="itemForm.color_tag = '{{ $colKey }}'"
                                :class="itemForm.color_tag === '{{ $colKey }}' ? 'ring-2 ring-offset-1' : ''"
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-bold cursor-pointer"
                                style="background-color: {{ $colVal['bg'] }}; border-color: {{ $colVal['border'] }}; color: {{ $colVal['text'] }}; --tw-ring-color: var(--pp-accent);">
                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $colVal['dot'] }};"></span>
                            {{ $colVal['label'] }}
                        </button>
                    @endforeach
                </div>
                <input type="hidden" name="color_tag" x-model="itemForm.color_tag">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">สถานที่ (ถ้ามี)</label>
                <input type="text" name="location" x-model="itemForm.location" maxlength="180" placeholder="เช่น สยาม, คาเฟ่แถวบ้าน" class="pp-input text-xs">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">รายละเอียดเพิ่มเติม</label>
                <textarea name="notes" x-model="itemForm.notes" rows="2" class="pp-input text-xs"></textarea>
            </div>

            <div class="flex flex-wrap gap-4 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_top_priority" value="1" x-model="itemForm.is_top_priority" class="rounded border-slate-300">
                    <span>🌟 ปักเป็น Top 3 วันนี้</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="share_with_folk" value="1" x-model="itemForm.share_with_folk" class="rounded border-slate-300">
                    <span>💕 แชร์ตารางนี้ให้โฟล์คเห็น</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t" style="border-color: var(--pp-border);">
                <button type="button" @click="itemModalOpen = false" class="pp-btn-ghost">ยกเลิก</button>
                <button type="submit" class="pp-btn-primary">บันทึกแพลน ✨</button>
            </div>
        </form>
    </div>
</div>

{{-- Add Habit Modal --}}
<div x-show="habitModalOpen" x-cloak class="pp-modal-backdrop" @keydown.escape.window="habitModalOpen = false">
    <div class="pp-modal-sheet space-y-4" @click.outside="habitModalOpen = false">
        <div class="flex items-center justify-between pb-3 border-b" style="border-color: var(--pp-border);">
            <h3 class="text-base font-extrabold text-slate-800">เพิ่ม Habit ใหม่ ✨</h3>
            <button type="button" @click="habitModalOpen = false" class="pp-btn-ghost py-1 px-2 text-xs">✕</button>
        </div>

        <form method="POST" action="{{ route('partner-planner.habits.store') }}" class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-4 gap-2">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">ไอคอน</label>
                    <input type="text" name="icon" value="✨" maxlength="8" class="pp-input text-center text-lg">
                </div>
                <div class="col-span-3">
                    <label class="block text-xs font-bold text-slate-600 mb-1">ชื่อ Habit *</label>
                    <input type="text" name="title" required maxlength="100" placeholder="เช่น ทาครีมกันแดด, เดิน 6,000 ก้าว" class="pp-input">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t" style="border-color: var(--pp-border);">
                <button type="button" @click="habitModalOpen = false" class="pp-btn-ghost">ยกเลิก</button>
                <button type="submit" class="pp-btn-primary">สร้าง Habit 🌸</button>
            </div>
        </form>
    </div>
</div>
