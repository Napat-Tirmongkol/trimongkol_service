<?php

namespace App\Models\Portfolio;

use App\Services\Notifications\DiscordNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class YouTubeChannel extends Model
{
    protected $table = 'portfolio_youtube_channels';

    protected $fillable = [
        'user_id',
        'channel_id',
        'name',
        'handle',
        'channel_url',
        'avatar_url',
        'discord_webhook_url',
        'custom_message',
        'is_active',
        'ignore_shorts',
        'last_checked_at',
        'last_notified_at',
        'fail_count',
        'last_error',
    ];

    protected $casts = [
        'user_id'          => 'integer',
        'is_active'        => 'boolean',
        'ignore_shorts'    => 'boolean',
        'fail_count'       => 'integer',
        'last_checked_at'  => 'datetime',
        'last_notified_at' => 'datetime',
    ];

    public function videos(): HasMany
    {
        return $this->hasMany(YouTubeVideo::class, 'youtube_channel_id');
    }

    public function latestVideo(): HasOne
    {
        return $this->hasOne(YouTubeVideo::class, 'youtube_channel_id')->latestOfMany('published_at');
    }

    public function feedUrl(): string
    {
        return 'https://www.youtube.com/feeds/videos.xml?channel_id=' . urlencode($this->channel_id);
    }

    public function effectiveWebhook(): ?string
    {
        $custom = trim((string) ($this->discord_webhook_url ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        return DiscordNotifier::youtubeWebhook();
    }
}
