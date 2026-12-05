<?php

namespace App\Models\Portfolio;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YouTubeVideo extends Model
{
    protected $table = 'portfolio_youtube_videos';

    protected $fillable = [
        'youtube_channel_id',
        'video_id',
        'title',
        'url',
        'thumbnail_url',
        'is_short',
        'published_at',
        'was_notified',
        'notified_at',
    ];

    protected $casts = [
        'youtube_channel_id' => 'integer',
        'is_short'           => 'boolean',
        'was_notified'       => 'boolean',
        'published_at'       => 'datetime',
        'notified_at'        => 'datetime',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(YouTubeChannel::class, 'youtube_channel_id');
    }
}
