<?php

namespace App\Services\Portfolio;

use App\Models\Portfolio\YouTubeChannel;
use App\Models\Portfolio\YouTubeVideo;
use App\Services\Notifications\DiscordNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class YouTubeFeedService
{
    private const ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'youtu.be',
    ];

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    /**
     * Resolve a user-provided YouTube channel URL, @handle, or UC... ID into
     * canonical channel metadata and its initial Atom feed entries.
     *
     * @return array{
     *     channel_id: string,
     *     name: string,
     *     handle: ?string,
     *     channel_url: string,
     *     avatar_url: ?string,
     *     videos: array<int, array<string, mixed>>
     * }
     */
    public function resolveChannel(string $input): array
    {
        $raw = trim($input);
        if ($raw === '') {
            throw new \RuntimeException('กรุณาใส่ลิงก์ช่อง YouTube, @handle หรือ Channel ID (UC...) ที่ถูกต้อง');
        }

        $channelId = null;
        $handle = null;
        $avatarUrl = null;

        if (preg_match('/^UC[a-zA-Z0-9_-]{22}$/', $raw)) {
            $channelId = $raw;
        } else {
            if (str_starts_with($raw, '@') && ! str_contains($raw, '/')) {
                $handle = mb_substr(rawurldecode($raw), 0, 120);
                $url = 'https://www.youtube.com/@' . rawurlencode(ltrim($handle, '@'));
            } elseif (preg_match('#^(?:youtube\.com|www\.youtube\.com|m\.youtube\.com|youtu\.be)/#i', $raw)) {
                $url = 'https://' . $raw;
            } else {
                $url = $raw;
            }

            $url = preg_replace_callback(
                '/[^\x20-\x7e]+/',
                fn (array $m): string => rawurlencode($m[0]),
                $url
            ) ?? $url;

            $parsed = parse_url($url);
            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
            $host = strtolower((string) ($parsed['host'] ?? ''));

            if (! in_array($scheme, ['http', 'https'], true) || ! in_array($host, self::ALLOWED_HOSTS, true)) {
                throw new \RuntimeException('กรุณาใส่ลิงก์ช่อง YouTube, @handle หรือ Channel ID (UC...) ที่ถูกต้อง');
            }

            $path = (string) ($parsed['path'] ?? '');
            if (! $handle && preg_match('#^/(@[^/?\#]+)#', $path, $m)) {
                $handle = mb_substr(rawurldecode($m[1]), 0, 120);
            }

            if (preg_match('#^/channel/(UC[a-zA-Z0-9_-]{22})#', $path, $m)) {
                $channelId = $m[1];
            } else {
                $page = Http::timeout(12)
                    ->withHeaders([
                        'Accept-Language' => 'en-US,en;q=0.9',
                        'Cookie'          => 'CONSENT=YES+cb.20210328-17-p0.en+FX+667',
                    ])
                    ->withUserAgent(self::USER_AGENT)
                    ->get($url);

                if (! $page->successful()) {
                    throw new \RuntimeException("เปิดหน้าช่อง YouTube ไม่สำเร็จ (HTTP {$page->status()})");
                }

                $html = $page->body();
                $channelId = $this->extractChannelIdFromHtml($html);
                $avatarUrl = $this->extractOgImageFromHtml($html);

                if (! $handle && preg_match('#https?://(?:www\.)?youtube\.com/(@[^"\'\s<?&]+)#i', $html, $hm)) {
                    $handle = mb_substr(rawurldecode($hm[1]), 0, 120);
                }
            }
        }

        if (! $channelId || ! preg_match('/^UC[a-zA-Z0-9_-]{22}$/', $channelId)) {
            throw new \RuntimeException('ไม่พบ Channel ID (UC...) จากลิงก์ที่ระบุ ลองคัดลอกลิงก์หน้าหลักของช่องหรือ @handle มาใหม่อีกครั้ง');
        }

        $feed = $this->fetchFeed($channelId);
        $name = trim($feed['channel_name'] ?? '') ?: ($handle ?: $channelId);

        return [
            'channel_id'  => $channelId,
            'name'        => $name,
            'handle'      => $handle,
            'channel_url' => "https://www.youtube.com/channel/{$channelId}",
            'avatar_url'  => $avatarUrl,
            'videos'      => $feed['videos'],
        ];
    }

    /**
     * Fetch and parse a YouTube channel's public Atom RSS feed.
     *
     * @return array{channel_name: string, videos: array<int, array<string, mixed>>}
     */
    public function fetchFeed(string $channelId): array
    {
        if (! preg_match('/^UC[a-zA-Z0-9_-]{22}$/', $channelId)) {
            throw new \RuntimeException('Channel ID ไม่ถูกต้อง');
        }

        $feedUrl = 'https://www.youtube.com/feeds/videos.xml?channel_id=' . urlencode($channelId);
        $response = Http::timeout(12)
            ->withUserAgent(self::USER_AGENT)
            ->get($feedUrl);

        if (! $response->successful()) {
            throw new \RuntimeException("ดึง RSS Feed ของช่องไม่สำเร็จ (HTTP {$response->status()})");
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if ($xml === false) {
            throw new \RuntimeException('อ่านข้อมูล XML จาก YouTube Feed ไม่สำเร็จ');
        }

        $channelName = html_entity_decode(
            trim((string) ($xml->author->name ?? $xml->title ?? '')),
            ENT_QUOTES | ENT_HTML5
        );

        $videos = [];
        if (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $yt = $entry->children('http://www.youtube.com/xml/schemas/2015');
                $videoId = trim((string) ($yt->videoId ?? ''));

                if ($videoId === '') {
                    $entryId = trim((string) ($entry->id ?? ''));
                    if (preg_match('/^yt:video:([a-zA-Z0-9_-]+)$/', $entryId, $m)) {
                        $videoId = $m[1];
                    }
                }

                $title = html_entity_decode(trim((string) ($entry->title ?? '')), ENT_QUOTES | ENT_HTML5);
                if ($videoId === '' || $title === '') {
                    continue;
                }

                $linkHref = '';
                if (isset($entry->link['href'])) {
                    $linkHref = trim((string) $entry->link['href']);
                }
                if ($linkHref === '') {
                    $linkHref = "https://www.youtube.com/watch?v={$videoId}";
                }

                $media = $entry->children('http://search.yahoo.com/mrss/');
                $thumbnailUrl = null;
                if (isset($media->group->thumbnail)) {
                    $attrs = $media->group->thumbnail->attributes();
                    $thumb = trim((string) ($attrs['url'] ?? ''));
                    if ($thumb !== '') {
                        $thumbnailUrl = $thumb;
                    }
                }
                if (! $thumbnailUrl) {
                    $thumbnailUrl = "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg";
                }

                $description = '';
                if (isset($media->group->description)) {
                    $description = trim((string) $media->group->description);
                }

                $publishedRaw = trim((string) ($entry->published ?? $entry->updated ?? ''));
                $publishedAt = null;
                if ($publishedRaw !== '') {
                    try {
                        $publishedAt = Carbon::parse($publishedRaw)->utc();
                    } catch (Throwable) {
                        $publishedAt = null;
                    }
                }

                $isShort = str_contains($linkHref, '/shorts/')
                    || (bool) preg_match('/#shorts?\b/i', $title . ' ' . $description);

                $videos[] = [
                    'video_id'      => $videoId,
                    'title'         => mb_substr($title, 0, 500),
                    'url'           => mb_substr($linkHref, 0, 500),
                    'thumbnail_url' => mb_substr($thumbnailUrl, 0, 500),
                    'is_short'      => $isShort,
                    'published_at'  => $publishedAt,
                ];
            }
        }

        return [
            'channel_name' => $channelName,
            'videos'       => $videos,
        ];
    }

    /**
     * Seed existing feed items quietly on initial subscribe so Discord is not flooded.
     *
     * @param  array<int, array<string, mixed>>  $videos
     */
    public function seedChannelVideos(YouTubeChannel $channel, array $videos): int
    {
        $seeded = 0;

        foreach ($videos as $video) {
            $record = YouTubeVideo::firstOrCreate(
                [
                    'youtube_channel_id' => $channel->id,
                    'video_id'           => $video['video_id'],
                ],
                [
                    'title'         => $video['title'],
                    'url'           => $video['url'],
                    'thumbnail_url' => $video['thumbnail_url'] ?? null,
                    'is_short'      => (bool) ($video['is_short'] ?? false),
                    'published_at'  => $video['published_at'] ?? null,
                    'was_notified'  => false,
                    'notified_at'   => null,
                ]
            );

            if ($record->wasRecentlyCreated) {
                $seeded++;
            }
        }

        return $seeded;
    }

    /**
     * Poll one channel's Atom feed and send Discord notifications for unseen videos.
     *
     * @return array{ok: bool, notified: int, skipped_shorts: int, failed: int, error: ?string}
     */
    public function checkChannel(YouTubeChannel $channel, int $maxNotifyPerRun = 3): array
    {
        try {
            $feed = $this->fetchFeed($channel->channel_id);
        } catch (Throwable $e) {
            $channel->fail_count = (int) $channel->fail_count + 1;
            $channel->last_checked_at = now();
            $channel->last_error = mb_substr($e->getMessage(), 0, 450);
            $channel->save();

            return [
                'ok'             => false,
                'notified'       => 0,
                'skipped_shorts' => 0,
                'failed'         => 0,
                'error'          => $e->getMessage(),
            ];
        }

        $wasNeverChecked = $channel->last_checked_at === null;

        $channel->last_checked_at = now();
        $channel->fail_count = 0;
        $channel->last_error = null;

        if (trim((string) $channel->name) === '' && trim((string) ($feed['channel_name'] ?? '')) !== '') {
            $channel->name = $feed['channel_name'];
        }

        $existingIds = $channel->videos()->pluck('video_id')->all();

        // Channels pre-seeded via migration/DB start with no baseline videos: seed quietly
        // on the first check so Discord is never flooded with old uploads.
        if ($wasNeverChecked && empty($existingIds)) {
            $this->seedChannelVideos($channel, $feed['videos']);
            $channel->save();

            return [
                'ok'             => true,
                'notified'       => 0,
                'skipped_shorts' => 0,
                'failed'         => 0,
                'error'          => null,
            ];
        }

        $existingMap = array_flip($existingIds);

        $unseen = array_values(array_filter(
            $feed['videos'],
            fn (array $v) => ! isset($existingMap[$v['video_id']])
        ));

        if (empty($unseen)) {
            $channel->save();

            return [
                'ok'             => true,
                'notified'       => 0,
                'skipped_shorts' => 0,
                'failed'         => 0,
                'error'          => null,
            ];
        }

        // Sort oldest-first so Discord receives chronological order
        usort($unseen, function (array $a, array $b): int {
            $ta = $a['published_at'] instanceof Carbon ? $a['published_at']->getTimestamp() : 0;
            $tb = $b['published_at'] instanceof Carbon ? $b['published_at']->getTimestamp() : 0;

            return $ta <=> $tb;
        });

        // Guard against feed catch-up bursts by seeding older overflow quietly
        $toProcess = $unseen;
        if (count($unseen) > $maxNotifyPerRun) {
            $overflow = array_slice($unseen, 0, count($unseen) - $maxNotifyPerRun);
            $this->seedChannelVideos($channel, $overflow);
            $toProcess = array_slice($unseen, -$maxNotifyPerRun);
        }

        $notified = 0;
        $skippedShorts = 0;
        $failed = 0;
        $lastError = null;

        foreach ($toProcess as $video) {
            if ($channel->ignore_shorts && ! empty($video['is_short'])) {
                YouTubeVideo::create([
                    'youtube_channel_id' => $channel->id,
                    'video_id'           => $video['video_id'],
                    'title'              => $video['title'],
                    'url'                => $video['url'],
                    'thumbnail_url'      => $video['thumbnail_url'] ?? null,
                    'is_short'           => true,
                    'published_at'       => $video['published_at'] ?? null,
                    'was_notified'       => false,
                    'notified_at'        => null,
                ]);
                $skippedShorts++;
                continue;
            }

            $webhook = $channel->effectiveWebhook();
            if (! filled($webhook)) {
                $failed++;
                $lastError = 'ยังไม่ได้ตั้งค่า Discord Webhook URL';
                continue;
            }

            [$ok, $reason] = $this->sendVideoNotification($channel, $video, $webhook);

            if ($ok) {
                YouTubeVideo::create([
                    'youtube_channel_id' => $channel->id,
                    'video_id'           => $video['video_id'],
                    'title'              => $video['title'],
                    'url'                => $video['url'],
                    'thumbnail_url'      => $video['thumbnail_url'] ?? null,
                    'is_short'           => (bool) ($video['is_short'] ?? false),
                    'published_at'       => $video['published_at'] ?? null,
                    'was_notified'       => true,
                    'notified_at'        => now(),
                ]);
                $channel->last_notified_at = now();
                $notified++;
            } else {
                $failed++;
                $lastError = 'Discord error: ' . DiscordNotifier::translateError($reason);
            }
        }

        if ($lastError !== null) {
            $channel->last_error = mb_substr($lastError, 0, 450);
        }
        $channel->save();

        return [
            'ok'             => $failed === 0,
            'notified'       => $notified,
            'skipped_shorts' => $skippedShorts,
            'failed'         => $failed,
            'error'          => $lastError,
        ];
    }

    /**
     * Send a Discord embed notification for a single YouTube video.
     *
     * @param  array<string, mixed>|YouTubeVideo  $video
     * @return array{0: bool, 1: string}
     */
    public function sendVideoNotification(
        YouTubeChannel $channel,
        array|YouTubeVideo $video,
        ?string $webhookUrl = null,
        bool $isTest = false
    ): array {
        $embed = $this->buildDiscordEmbed($channel, $video, $isTest);
        $content = trim((string) ($channel->custom_message ?? ''));
        if ($isTest) {
            $content = trim(($content !== '' ? $content . ' ' : '') . '🧪 ทดสอบแจ้งเตือน YouTube');
        }

        return DiscordNotifier::sendYoutubeEmbed(
            $embed,
            $webhookUrl ?? $channel->effectiveWebhook(),
            $content !== '' ? $content : null
        );
    }

    /**
     * Build a Discord rich embed card for a YouTube video.
     *
     * @param  array<string, mixed>|YouTubeVideo  $video
     * @return array<string, mixed>
     */
    public function buildDiscordEmbed(
        YouTubeChannel $channel,
        array|YouTubeVideo $video,
        bool $isTest = false
    ): array {
        $title = $video instanceof YouTubeVideo ? $video->title : (string) ($video['title'] ?? '');
        $url = $video instanceof YouTubeVideo ? $video->url : (string) ($video['url'] ?? '');
        $thumbnail = $video instanceof YouTubeVideo ? $video->thumbnail_url : ($video['thumbnail_url'] ?? null);
        $isShort = $video instanceof YouTubeVideo ? $video->is_short : (bool) ($video['is_short'] ?? false);
        $publishedAt = $video instanceof YouTubeVideo ? $video->published_at : ($video['published_at'] ?? null);

        $prefix = $isShort ? '⚡ [Shorts] ' : '🎬 ';
        if ($isTest) {
            $prefix = '[ทดสอบ] ' . $prefix;
        }

        $author = [
            'name' => $channel->name,
            'url'  => $channel->channel_url,
        ];
        if (filled($channel->avatar_url)) {
            $author['icon_url'] = $channel->avatar_url;
        }

        $timeText = $publishedAt instanceof Carbon
            ? $publishedAt->copy()->timezone('Asia/Bangkok')->format('d/m/Y H:i น.')
            : 'เพิ่งอัปโหลด';

        $embed = [
            'author'      => $author,
            'title'       => mb_substr($prefix . $title, 0, 250),
            'url'         => $url,
            'description' => "📺 ช่อง **{$channel->name}** อัปโหลด" . ($isShort ? 'คลิปสั้น (Shorts)' : 'คลิปใหม่') . "\n🕒 เผยแพร่เมื่อ: {$timeText}",
            'color'       => 16711680,
            'footer'      => ['text' => 'YouTube Watch · Portfolio Notifier'],
            'timestamp'   => ($publishedAt instanceof Carbon ? $publishedAt : now())->toIso8601String(),
        ];

        if (filled($thumbnail)) {
            $embed['image'] = ['url' => $thumbnail];
        }

        return $embed;
    }

    private function extractChannelIdFromHtml(string $html): ?string
    {
        $patterns = [
            '#<link[^>]+rel=["\']canonical["\'][^>]+href=["\']https?://(?:www\.)?youtube\.com/channel/(UC[a-zA-Z0-9_-]{22})["\']#i',
            '#<link[^>]+href=["\']https?://(?:www\.)?youtube\.com/channel/(UC[a-zA-Z0-9_-]{22})["\'][^>]+rel=["\']canonical["\']#i',
            '#<meta[^>]+itemprop=["\']identifier["\'][^>]+content=["\'](UC[a-zA-Z0-9_-]{22})["\']#i',
            '#"externalId"\s*:\s*"(UC[a-zA-Z0-9_-]{22})"#',
            '#"browseId"\s*:\s*"(UC[a-zA-Z0-9_-]{22})"#',
            '#"channelId"\s*:\s*"(UC[a-zA-Z0-9_-]{22})"#',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    private function extractOgImageFromHtml(string $html): ?string
    {
        if (preg_match('#<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $m)) {
            return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5);
        }

        if (preg_match('#<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']#i', $html, $m)) {
            return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5);
        }

        return null;
    }
}
