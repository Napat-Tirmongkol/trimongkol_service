<?php

namespace App\Models\PartnerPlanner;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlannerHabit extends Model
{
    protected $table = 'partner_planner_habits';

    protected $fillable = [
        'profile_id',
        'title',
        'icon',
        'color_tag',
        'target_days_per_week',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'target_days_per_week' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PlannerProfile::class, 'profile_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PlannerHabitLog::class, 'habit_id');
    }
}
