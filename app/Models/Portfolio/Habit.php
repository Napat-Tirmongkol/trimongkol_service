<?php

namespace App\Models\Portfolio;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Habit extends Model
{
    protected $table = 'portfolio_habits';

    protected $fillable = [
        'user_id',
        'title',
        'icon',
        'category',
        'exp_reward',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'exp_reward' => 'integer',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public const CATEGORIES = [
        'health'   => 'สุขภาพ',
        'focus'    => 'โฟกัส/งาน',
        'learning' => 'เรียนรู้',
        'finance'  => 'การเงิน',
        'rest'     => 'พักผ่อน',
        'personal' => 'วินัยส่วนตัว',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(HabitLog::class, 'habit_id');
    }

    public function scopeForUser(Builder $query, User|int $user): Builder
    {
        return $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
