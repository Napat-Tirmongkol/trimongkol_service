<?php

namespace App\Models\PartnerPlanner;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannerDailyLog extends Model
{
    protected $table = 'partner_planner_daily_logs';

    protected $fillable = [
        'profile_id',
        'log_date',
        'mood',
        'energy_level',
        'water_ml',
        'sleep_hours',
        'diary_text',
        'gratitude_text',
        'period_flow',
        'symptoms',
    ];

    protected $casts = [
        'log_date' => 'date',
        'energy_level' => 'integer',
        'water_ml' => 'integer',
        'sleep_hours' => 'decimal:1',
        'symptoms' => 'array',
    ];

    public const MOODS = [
        'happy' => ['emoji' => '🥰', 'label' => 'แฮปปี้', 'bg' => '#fce7f3', 'text' => '#9d174d'],
        'loved' => ['emoji' => '💖', 'label' => 'อบอุ่นใจ', 'bg' => '#ffe4e6', 'text' => '#be123c'],
        'calm' => ['emoji' => '🌿', 'label' => 'สบายใจ', 'bg' => '#d1fae5', 'text' => '#065f46'],
        'energetic' => ['emoji' => '✨', 'label' => 'สดชื่นมาก', 'bg' => '#fef3c7', 'text' => '#92400e'],
        'tired' => ['emoji' => '🥱', 'label' => 'ง่วง / เหนื่อย', 'bg' => '#ede9fe', 'text' => '#5b21b6'],
        'anxious' => ['emoji' => '🌧️', 'label' => 'กังวลนิดหน่อย', 'bg' => '#e0f2fe', 'text' => '#075985'],
        'sad' => ['emoji' => '🫂', 'label' => 'นอยด์ / อยากกอด', 'bg' => '#f1f5f9', 'text' => '#334155'],
    ];

    public const PERIOD_FLOWS = [
        'none' => ['label' => 'ไม่มี', 'dot' => '#e2e8f0'],
        'spotting' => ['label' => 'กระปริดกระปรอย', 'dot' => '#fbcfe8'],
        'light' => ['label' => 'น้อย', 'dot' => '#f472b6'],
        'medium' => ['label' => 'ปานกลาง', 'dot' => '#ec4899'],
        'heavy' => ['label' => 'มาก', 'dot' => '#be185d'],
    ];

    public const SYMPTOM_OPTIONS = [
        'ปวดท้องน้อย',
        'ปวดหัว',
        'ปวดหลัง',
        'เหนื่อยง่าย',
        'อยากของหวาน',
        'ท้องอืด',
        'อารมณ์อ่อนไหว',
        'นอนไม่หลับ',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PlannerProfile::class, 'profile_id');
    }
}
