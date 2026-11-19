@php
    $expCats = \App\Models\PartnerPlanner\PlannerExpense::EXPENSE_CATEGORIES;
    $incCats = \App\Models\PartnerPlanner\PlannerExpense::INCOME_CATEGORIES;
    $balance = $totalIncome - $totalExpense;
    $budgetLimit = (float) ($profile->monthly_budget_limit ?? 0);
    $budgetPct = $budgetLimit > 0 ? min(100, (int) round(($totalExpense / $budgetLimit) * 100)) : 0;
    $prevExpMonth = $activeMonth->copy()->subMonth()->format('Y-m');
    $nextExpMonth = $activeMonth->copy()->addMonth()->format('Y-m');
@endphp

<div class="space-y-5" x-data="{ txType: 'expense' }">
    {{-- Month Switcher + Summary Cards --}}
    <div class="pp-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-extrabold text-slate-800">รายรับ-รายจ่ายส่วนตัว 🧋</h2>
            <p class="text-xs text-slate-500">จดแบบเบาๆ สบายใจ ดูภาพรวมประจำเดือน {{ $thaiMonthHeading }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('partner-planner.index', ['date' => $dateStr, 'month' => $prevExpMonth, 'tab' => 'money']) }}" class="pp-btn-ghost py-1.5 px-2.5 text-xs">◀</a>
            <span class="text-xs font-extrabold text-slate-700 px-1">{{ $thaiMonthHeading }}</span>
            <a href="{{ route('partner-planner.index', ['date' => $dateStr, 'month' => $nextExpMonth, 'tab' => 'money']) }}" class="pp-btn-ghost py-1.5 px-2.5 text-xs">▶</a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="pp-card p-4">
            <div class="text-xs font-bold text-emerald-700">รายรับเดือนนี้ ✨</div>
            <div class="mt-1 text-2xl font-extrabold text-slate-800 tabular-nums">+{{ number_format($totalIncome, 0) }} ฿</div>
        </div>
        <div class="pp-card p-4">
            <div class="text-xs font-bold" style="color: var(--pp-accent-text);">รายจ่ายเดือนนี้ 🛍️</div>
            <div class="mt-1 text-2xl font-extrabold text-slate-800 tabular-nums">-{{ number_format($totalExpense, 0) }} ฿</div>
            @if ($budgetLimit > 0)
                <div class="mt-2 space-y-1">
                    <div class="flex justify-between text-[11px] text-slate-500 tabular-nums">
                        <span>ใช้ไป {{ $budgetPct }}%</span>
                        <span>งบ {{ number_format($budgetLimit, 0) }} ฿</span>
                    </div>
                    <div class="pp-progress-track">
                        <div class="pp-progress-fill" style="width: {{ $budgetPct }}%; {{ $totalExpense > $budgetLimit ? 'background-color: #e11d48;' : '' }}"></div>
                    </div>
                </div>
            @endif
        </div>
        <div class="pp-card p-4">
            <div class="text-xs font-bold text-slate-500">คงเหลือสุทธิ 💕</div>
            <div class="mt-1 text-2xl font-extrabold tabular-nums {{ $balance >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                {{ $balance >= 0 ? '+' : '' }}{{ number_format($balance, 0) }} ฿
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {{-- Quick Add Expense / Income Form --}}
        <form method="POST" action="{{ route('partner-planner.expenses.store') }}" class="pp-card p-5 lg:col-span-5 space-y-3.5">
            @csrf
            <h3 class="text-sm font-extrabold text-slate-800">จดรายการใหม่ +</h3>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="txType = 'expense'"
                        :class="txType === 'expense' ? 'pp-btn-primary' : 'pp-btn-ghost'"
                        class="w-full py-2 text-xs">💸 รายจ่าย</button>
                <button type="button" @click="txType = 'income'"
                        :class="txType === 'income' ? 'pp-btn-primary' : 'pp-btn-ghost'"
                        class="w-full py-2 text-xs">✨ รายรับ</button>
            </div>
            <input type="hidden" name="type" :value="txType">

            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">วันที่</label>
                    <input type="date" name="entry_date" value="{{ $dateStr }}" required class="pp-input text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">จำนวนเงิน (บาท) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required placeholder="0.00" class="pp-input text-sm font-bold tabular-nums">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">รายการ *</label>
                <input type="text" name="title" required maxlength="160" placeholder="เช่น ชาไข่มุก, ข้าวเที่ยง, ลิปสติก" class="pp-input text-xs sm:text-sm">
            </div>

            <div x-show="txType === 'expense'">
                <label class="block text-xs font-bold text-slate-600 mb-1.5">หมวดหมู่รายจ่าย</label>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($expCats as $cKey => $cMeta)
                        <label class="cursor-pointer">
                            <input type="radio" name="category" value="{{ $cKey }}" class="sr-only pp-chip-input"
                                   :disabled="txType !== 'expense'"
                                   {{ $cKey === 'food' ? 'checked' : '' }}>
                            <span class="pp-chip-pill inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-semibold"
                                  style="background-color: {{ $cMeta['bg'] }}; color: {{ $cMeta['text'] }}; border-color: var(--pp-border);">
                                {{ $cMeta['emoji'] }} {{ $cMeta['label'] }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div x-show="txType === 'income'" x-cloak>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">หมวดหมู่รายรับ</label>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($incCats as $cKey => $cMeta)
                        <label class="cursor-pointer">
                            <input type="radio" name="category" value="{{ $cKey }}" class="sr-only pp-chip-input"
                                   :disabled="txType !== 'income'"
                                   {{ $cKey === 'allowance' ? 'checked' : '' }}>
                            <span class="pp-chip-pill inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-semibold"
                                  style="background-color: {{ $cMeta['bg'] }}; color: {{ $cMeta['text'] }}; border-color: var(--pp-border);">
                                {{ $cMeta['emoji'] }} {{ $cMeta['label'] }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">โน้ตสั้นๆ (ถ้ามี)</label>
                <input type="text" name="note" maxlength="255" placeholder="เช่น จ่ายผ่าน PromptPay" class="pp-input text-xs">
            </div>

            <button type="submit" class="pp-btn-primary w-full py-2.5">บันทึกรายการ 🌷</button>
        </form>

        {{-- Right: Category Breakdown + Recent Entries --}}
        <div class="pp-card p-5 lg:col-span-7 space-y-4">
            <h3 class="text-sm font-extrabold text-slate-800">สรุปหมวดใช้จ่ายเดือนนี้ 📊</h3>

            @if ($expenseByCategory->isEmpty())
                <div class="pp-card-soft p-4 text-center text-xs text-slate-500">
                    ยังไม่มีรายจ่ายในเดือนนี้ — จดแก้วแรกทางซ้ายได้เลย 🧋
                </div>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach ($expenseByCategory as $catRow)
                        @php $pct = $totalExpense > 0 ? round(($catRow['total'] / $totalExpense) * 100) : 0; @endphp
                        <div class="rounded-2xl border p-2.5" style="background-color: {{ $catRow['meta']['bg'] }}; border-color: var(--pp-border);">
                            <div class="text-xs font-bold" style="color: {{ $catRow['meta']['text'] }};">
                                {{ $catRow['meta']['emoji'] }} {{ $catRow['meta']['label'] }}
                            </div>
                            <div class="mt-1 text-sm font-extrabold text-slate-800 tabular-nums">{{ number_format($catRow['total'], 0) }} ฿</div>
                            <div class="text-[10px] text-slate-600">{{ $pct }}% ({{ $catRow['count'] }} รายการ)</div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="pt-2 border-t space-y-2" style="border-color: var(--pp-border);">
                <div class="text-xs font-bold text-slate-600">รายการล่าสุด ({{ $monthExpenses->count() }})</div>
                @forelse ($monthExpenses as $exp)
                    @php $cm = $exp->categoryMeta(); @endphp
                    <div class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2 bg-white" style="border-color: var(--pp-border);">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-sm"
                                  style="background-color: {{ $cm['bg'] }}; color: {{ $cm['text'] }};">
                                {{ $cm['emoji'] }}
                            </span>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-slate-800 truncate">{{ $exp->title }}</div>
                                <div class="text-[11px] text-slate-500">
                                    {{ $exp->entry_date->format('d/m') }} · {{ $cm['label'] }}{{ $exp->note ? ' · '.$exp->note : '' }}
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-sm font-extrabold tabular-nums {{ $exp->type === 'income' ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $exp->type === 'income' ? '+' : '-' }}{{ number_format($exp->amount, 0) }} ฿
                            </span>
                            <form method="POST" action="{{ route('partner-planner.expenses.destroy', $exp) }}"
                                  data-confirm="ลบรายการ '{{ $exp->title }}' ?" data-confirm-danger="1">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-slate-400 hover:text-rose-600 cursor-pointer">✕</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 py-2 text-center">ยังไม่มีรายการในเดือนนี้</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
