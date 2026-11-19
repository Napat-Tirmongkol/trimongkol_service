<?php

namespace App\Models\PartnerPlanner;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannerItem extends Model
{
    protected $table = 'partner_planner_items';

    protected $fillable = [
        'profile_id',
        'plan_date',
        'item_type',
        'title',
        'notes',
        'category',
        'color_tag',
        'start_time',
        'end_time',
        'location',
        'is_top_priority',
        'priority_rank',
        'is_done',
        'done_at',
        'share_with_folk',
        'reminder_minutes',
        'sort_order',
    ];

    protected $casts = [
        'plan_date' => 'date',
        'is_top_priority' => 'boolean',
        'priority_rank' => 'integer',
        'is_done' => 'boolean',
        'done_at' => 'datetime',
        'share_with_folk' => 'boolean',
        'reminder_minutes' => 'integer',
        'sort_order' => 'integer',
    ];

    public const TYPES = [
        'timeblock' => 'จัดเวลา (Time-Block)',
        'todo' => 'สิ่งที่ต้องทำ (To-Do)',
        'appointment' => 'นัดหมาย',
        'reminder' => 'เตือนความจำ',
    ];

    public const CATEGORIES = [
        'personal' => ['label' => 'ส่วนตัว', 'emoji' => '🌷'],
        'work' => ['label' => 'งาน / เรียน', 'emoji' => '💻'],
        'selfcare' => ['label' => 'ดูแลตัวเอง', 'emoji' => '🧴'],
        'health' => ['label' => 'สุขภาพ / ออกกำลัง', 'emoji' => '🧘‍♀️'],
        'errand' => ['label' => 'ธุระ / ช้อปปิ้ง', 'emoji' => '🛍️'],
        'date' => ['label' => 'นัดกับโฟล์ค', 'emoji' => '💕'],
    ];

    public const COLOR_TAGS = [
        'rose' => ['bg' => '#fce7f3', 'border' => '#f9a8d4', 'text' => '#9d174d', 'dot' => '#db2777', 'label' => 'ชมพู'],
        'lavender' => ['bg' => '#ede9fe', 'border' => '#c4b5fd', 'text' => '#5b21b6', 'dot' => '#7c3aed', 'label' => 'ม่วงลาเวนเดอร์'],
        'mint' => ['bg' => '#d1fae5', 'border' => '#6ee7b7', 'text' => '#065f46', 'dot' => '#059669', 'label' => 'เขียวมินต์'],
        'peach' => ['bg' => '#ffedd5', 'border' => '#fdba74', 'text' => '#9a3412', 'dot' => '#ea580c', 'label' => 'พีช'],
        'sky' => ['bg' => '#e0f2fe', 'border' => '#7dd3fc', 'text' => '#075985', 'dot' => '#0284c7', 'label' => 'ฟ้าสดใส'],
        'lemon' => ['bg' => '#fef3c7', 'border' => '#fcd34d', 'text' => '#92400e', 'dot' => '#d97706', 'label' => 'เหลืองนวล'],
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PlannerProfile::class, 'profile_id');
    }

    public function scopeForDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('plan_date', $date);
    }

    public function scopeSharedWithFolk(Builder $query): Builder
    {
        return $query->where('share_with_folk', true);
    }

    public function colorPalette(): array
    {
        return self::COLOR_TAGS[$this->color_tag] ?? self::COLOR_TAGS['rose'];
    }

    public function categoryMeta(): array
    {
        return self::CATEGORIES[$this->category] ?? self::CATEGORIES['personal'];
    }

    public function formattedTimeRange(): ?string
    {
        if (! $this->start_time) {
            return null;
        }

        return $this->end_time ? "{$this->start_time} – {$this->end_time}" : $this->start_time;
    }
}
