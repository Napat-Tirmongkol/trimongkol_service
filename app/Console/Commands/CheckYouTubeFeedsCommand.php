<?php

namespace App\Console\Commands;

use App\Models\Portfolio\YouTubeChannel;
use App\Services\Portfolio\YouTubeFeedService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class CheckYouTubeFeedsCommand extends Command
{
    protected $signature = 'youtube:check-feeds {--channel= : Check only this portfolio_youtube_channels ID}';

    protected $description = 'Check selected YouTube channels via RSS and send Discord notifications for new videos';

    public function handle(YouTubeFeedService $service): int
    {
        if (! Schema::hasTable('portfolio_youtube_channels')) {
            $this->info('YouTube tables are not migrated yet — skipping.');
            return self::SUCCESS;
        }

        $query = YouTubeChannel::query();

        if ($channelId = $this->option('channel')) {
            $query->where('id', (int) $channelId);
        } else {
            $query->where('is_active', true);
        }

        $channels = $query->orderBy('id')->get();

        if ($channels->isEmpty()) {
            $this->info('No active YouTube channels to check.');
            return self::SUCCESS;
        }

        $totalNotified = 0;
        $totalSkippedShorts = 0;
        $totalFailed = 0;

        foreach ($channels as $channel) {
            $result = $service->checkChannel($channel);
            $totalNotified += $result['notified'];
            $totalSkippedShorts += $result['skipped_shorts'];

            if (! $result['ok']) {
                $totalFailed += $result['failed'] > 0 ? $result['failed'] : 1;
                $this->warn("Channel #{$channel->id} ({$channel->name}): {$result['error']}");
            } else {
                $this->line("Channel #{$channel->id} ({$channel->name}): +{$result['notified']} notified, {$result['skipped_shorts']} Shorts skipped");
            }
        }

        $this->info("Checked {$channels->count()} channel(s): {$totalNotified} notified, {$totalSkippedShorts} Shorts skipped, {$totalFailed} failed.");

        return self::SUCCESS;
    }
}
