<?php

namespace App\Models\PartnerPlanner;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannerHabitLog extends Model
{
    protected $table = 'partner_planner_habit_logs';

    protected $fillable = [
        'habit_id',
        'log_date',
        'completed',
    ];

    protected $casts = [
        'log_date' => 'date',
        'completed' => 'boolean',
    ];

    public function habit(): BelongsTo
    {
        return $this->belongsTo(PlannerHabit::class, 'habit_id');
    }
}
