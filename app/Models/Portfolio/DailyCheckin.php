<?php

namespace App\Models\Portfolio;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyCheckin extends Model
{
    protected $table = 'portfolio_daily_checkins';

    protected $fillable = [
        'user_id',
        'checkin_date',
        'mood_score',
        'energy_score',
        'context_tags',
        'top_focus',
        'gratitude',
        'on_your_mind',
    ];

    protected $casts = [
        'checkin_date' => 'date',
        'mood_score'   => 'integer',
        'energy_score' => 'integer',
        'context_tags' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser(Builder $query, User|int $user): Builder
    {
        return $query->where('user_id', $user instanceof User ? $user->id : $user);
    }
}
