<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULT_CHANNELS = [
        [
            'channel_id'  => 'UCzf1EbXTHZHK6_G-Q-MT3vw',
            'name'        => 'Lung-A ลุงเอ',
            'handle'      => '@Lung-A',
            'channel_url' => 'https://www.youtube.com/channel/UCzf1EbXTHZHK6_G-Q-MT3vw',
            'avatar_url'  => 'https://yt3.googleusercontent.com/7qaDhYDzjPqCmfqK_6GAAMpBdlWJCExGvgnOB1jyr4ZFYNL_dC-aCtRpGMkP7pYS9aj43EFl=s900-c-k-c0x00ffffff-no-rj',
        ],
        [
            'channel_id'  => 'UCm1Cq3QjSZrgWWjn1WWDxfw',
            'name'        => 'คุณหนูเอ KhunnooA',
            'handle'      => '@คุณหนูเอKhunnooA',
            'channel_url' => 'https://www.youtube.com/channel/UCm1Cq3QjSZrgWWjn1WWDxfw',
            'avatar_url'  => 'https://yt3.googleusercontent.com/jUN6MRJxJ-COuyHYhUy7Y1FVEkXvXQhRiyMF2PcH69gnBIi19jS09lewcRjUkZH70tyajGm1J9I=s900-c-k-c0x00ffffff-no-rj',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('portfolio_youtube_channels')) {
            return;
        }

        $owner = $this->resolveOwnerUser();
        if (! $owner) {
            return;
        }

        $now = now();

        foreach (self::DEFAULT_CHANNELS as $ch) {
            $exists = DB::table('portfolio_youtube_channels')
                ->where('user_id', $owner->id)
                ->where('channel_id', $ch['channel_id'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('portfolio_youtube_channels')->insert([
                'user_id'             => $owner->id,
                'channel_id'          => $ch['channel_id'],
                'name'                => $ch['name'],
                'handle'              => $ch['handle'],
                'channel_url'         => $ch['channel_url'],
                'avatar_url'          => $ch['avatar_url'],
                'discord_webhook_url' => null,
                'custom_message'      => null,
                'is_active'           => true,
                'ignore_shorts'       => false,
                'last_checked_at'     => null,
                'last_notified_at'    => null,
                'fail_count'          => 0,
                'last_error'          => null,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('portfolio_youtube_channels')) {
            return;
        }

        $owner = $this->resolveOwnerUser();
        if (! $owner) {
            return;
        }

        DB::table('portfolio_youtube_channels')
            ->where('user_id', $owner->id)
            ->whereIn('channel_id', array_column(self::DEFAULT_CHANNELS, 'channel_id'))
            ->delete();
    }

    private function resolveOwnerUser(): ?object
    {
        $allowed = (array) config('portfolio.allowed_emails', []);
        $primaryEmail = ! empty($allowed) ? strtolower((string) $allowed[0]) : 'napatnom@gmail.com';

        return DB::table('users')
            ->whereRaw('LOWER(email) = ?', [$primaryEmail])
            ->first();
    }
};
