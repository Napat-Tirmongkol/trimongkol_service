<?php

namespace App\Models\PartnerPlanner;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannerExpense extends Model
{
    protected $table = 'partner_planner_expenses';

    protected $fillable = [
        'profile_id',
        'entry_date',
        'type',
        'amount',
        'category',
        'title',
        'note',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public const EXPENSE_CATEGORIES = [
        'food' => ['label' => 'อาหาร', 'emoji' => '🍜', 'bg' => '#ffedd5', 'text' => '#9a3412'],
        'cafe' => ['label' => 'คาเฟ่ & ขนม', 'emoji' => '🧋', 'bg' => '#fce7f3', 'text' => '#9d174d'],
        'shopping' => ['label' => 'ช้อปปิ้ง', 'emoji' => '🛍️', 'bg' => '#ede9fe', 'text' => '#5b21b6'],
        'beauty' => ['label' => 'บิวตี้ & สกินแคร์', 'emoji' => '💄', 'bg' => '#ffe4e6', 'text' => '#be123c'],
        'transport' => ['label' => 'เดินทาง', 'emoji' => '🚕', 'bg' => '#e0f2fe', 'text' => '#075985'],
        'bills' => ['label' => 'บิล & ของใช้', 'emoji' => '🧾', 'bg' => '#fef3c7', 'text' => '#92400e'],
        'health' => ['label' => 'สุขภาพ', 'emoji' => '💊', 'bg' => '#d1fae5', 'text' => '#065f46'],
        'other' => ['label' => 'อื่นๆ', 'emoji' => '🌷', 'bg' => '#f1f5f9', 'text' => '#334155'],
    ];

    public const INCOME_CATEGORIES = [
        'salary' => ['label' => 'เงินเดือน', 'emoji' => '💼', 'bg' => '#d1fae5', 'text' => '#065f46'],
        'allowance' => ['label' => 'รายรับพิเศษ', 'emoji' => '🎁', 'bg' => '#fce7f3', 'text' => '#9d174d'],
        'other' => ['label' => 'รายรับอื่นๆ', 'emoji' => '✨', 'bg' => '#e0f2fe', 'text' => '#075985'],
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PlannerProfile::class, 'profile_id');
    }

    public function categoryMeta(): array
    {
        $pool = $this->type === 'income' ? self::INCOME_CATEGORIES : self::EXPENSE_CATEGORIES;

        return $pool[$this->category] ?? $pool['other'];
    }
}
