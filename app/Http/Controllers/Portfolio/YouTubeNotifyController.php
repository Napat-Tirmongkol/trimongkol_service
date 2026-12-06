<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Models\Portfolio\YouTubeChannel;
use App\Models\Portfolio\YouTubeVideo;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Portfolio\YouTubeFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class YouTubeNotifyController extends Controller
{
    private function resolvePortfolioUserId(): int
    {
        $allowed = (array) config('portfolio.allowed_emails', []);
        $primaryEmail = ! empty($allowed) ? strtolower($allowed[0]) : null;
        if ($primaryEmail) {
            $owner = User::where('email', $primaryEmail)->first();
            if ($owner) {
                return $owner->id;
            }
        }

        return (int) (auth()->id() ?? 1);
    }

    public function index(): View
    {
        $userId = $this->resolvePortfolioUserId();
        $channels = collect();
        $recentVideos = collect();

        if (Schema::hasTable('portfolio_youtube_channels')) {
            $channels = YouTubeChannel::query()
                ->where('user_id', $userId)
                ->with('latestVideo')
                ->withCount(['videos as notified_count' => fn ($q) => $q->where('was_notified', true)])
                ->orderByDesc('is_active')
                ->orderByDesc('created_at')
                ->get();
        }

        if (Schema::hasTable('portfolio_youtube_videos')) {
            $recentVideos = YouTubeVideo::query()
                ->with('channel')
                ->whereHas('channel', fn ($q) => $q->where('user_id', $userId))
                ->where('was_notified', true)
                ->orderByDesc('notified_at')
                ->limit(15)
                ->get();
        }

        return view('portfolio.youtube', [
            'channels'              => $channels,
            'recentVideos'          => $recentVideos,
            'youtubeDiscordWebhook' => DiscordNotifier::youtubeWebhookOverride(),
            'youtubeDiscordActive'  => DiscordNotifier::youtubeEnabled(),
            'youtubeDiscordSource'  => DiscordNotifier::youtubeWebhookSource(),
        ]);
    }

    public function updateDiscord(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'youtube_discord_webhook' => ['nullable', 'url', 'max:400'],
        ]);

        $webhook = trim((string) ($data['youtube_discord_webhook'] ?? ''));

        if ($webhook !== '' && ! DiscordNotifier::isValidWebhookUrl($webhook)) {
            return back()
                ->withInput()
                ->withErrors(['youtube_discord_webhook' => 'กรุณาใส่ Discord Webhook URL ที่ขึ้นต้นด้วย https://discord.com/api/webhooks/']);
        }

        Setting::updateOrCreate(
            ['key' => 'youtube.discord_webhook'],
            ['value' => $webhook]
        );

        if ($webhook !== '') {
            $statusMsg = 'บันทึก YouTube Discord Webhook เรียบร้อยแล้ว';
        } elseif (DiscordNotifier::youtubeEnabled()) {
            $statusMsg = 'ล้าง Webhook แยกแล้ว — ระบบจะกลับไปใช้ Discord Webhook ที่มีอยู่เดิมอัตโนมัติ';
        } else {
            $statusMsg = 'ล้างค่า YouTube Discord Webhook เรียบร้อยแล้ว';
        }

        return back()->with('status', $statusMsg);
    }

    public function testDiscord(): RedirectResponse
    {
        [$ok, $message] = DiscordNotifier::sendYoutube(
            '🔔 ทดสอบการแจ้งเตือน YouTube → Discord จาก ' . config('app.name') . ' เรียบร้อย ✅'
        );

        return $ok
            ? back()->with('status', 'ส่งข้อความทดสอบเข้า Discord แล้ว')
            : back()->with('error', 'ส่งไม่สำเร็จ: ' . DiscordNotifier::translateError($message));
    }

    public function store(Request $request, YouTubeFeedService $service): RedirectResponse
    {
        $data = $request->validate([
            'channel_input'       => ['required', 'string', 'max:2000'],
            'ignore_shorts'       => ['nullable', 'boolean'],
            'custom_message'      => ['nullable', 'string', 'max:200'],
            'discord_webhook_url' => ['nullable', 'url', 'max:400'],
        ]);

        $customWebhook = trim((string) ($data['discord_webhook_url'] ?? ''));
        if ($customWebhook !== '' && ! DiscordNotifier::isValidWebhookUrl($customWebhook)) {
            return back()
                ->withInput()
                ->withErrors(['discord_webhook_url' => 'กรุณาใส่ Discord Webhook URL ที่ถูกต้อง']);
        }

        $inputs = array_values(array_unique(
            preg_split('/[\s,]+/', trim($data['channel_input']), -1, PREG_SPLIT_NO_EMPTY) ?: []
        ));

        if (empty($inputs)) {
            return back()
                ->withInput()
                ->with('error', 'กรุณาใส่ลิงก์ช่อง YouTube, @handle หรือ Channel ID (UC...) ที่ถูกต้อง');
        }

        $userId = $this->resolvePortfolioUserId();
        $ignoreShorts = $request->boolean('ignore_shorts');
        $customMessage = trim((string) ($data['custom_message'] ?? '')) ?: null;

        $addedNames = [];
        $totalSeeded = 0;
        $duplicates = [];
        $errors = [];

        foreach ($inputs as $rawInput) {
            try {
                $resolved = $service->resolveChannel($rawInput);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                continue;
            }

            $exists = YouTubeChannel::query()
                ->where('user_id', $userId)
                ->where('channel_id', $resolved['channel_id'])
                ->exists();

            if ($exists) {
                $duplicates[] = $resolved['name'];
                continue;
            }

            $channel = YouTubeChannel::create([
                'user_id'             => $userId,
                'channel_id'          => $resolved['channel_id'],
                'name'                => $resolved['name'],
                'handle'              => $resolved['handle'],
                'channel_url'         => $resolved['channel_url'],
                'avatar_url'          => $resolved['avatar_url'],
                'discord_webhook_url' => $customWebhook !== '' ? $customWebhook : null,
                'custom_message'      => $customMessage,
                'is_active'           => true,
                'ignore_shorts'       => $ignoreShorts,
                'last_checked_at'     => now(),
            ]);

            $totalSeeded += $service->seedChannelVideos($channel, $resolved['videos']);
            $addedNames[] = $channel->name;
        }

        if (! empty($addedNames)) {
            $msg = 'เพิ่มช่อง ' . implode(', ', $addedNames)
                . " แล้ว (บันทึกคลิปเก่า {$totalSeeded} รายการกันแจ้งเตือนย้อนหลัง พร้อมรอคลิปใหม่ทันที)";
            if (! empty($duplicates)) {
                $msg .= ' · มีอยู่แล้ว: ' . implode(', ', $duplicates);
            }
            if (! empty($errors)) {
                $msg .= ' · ไม่สำเร็จ: ' . implode('; ', array_unique($errors));
            }

            return back()->with('status', $msg);
        }

        if (! empty($duplicates) && empty($errors)) {
            return back()
                ->withInput()
                ->with('error', 'ช่อง ' . implode(', ', $duplicates) . ' อยู่ในรายการติดตามแล้ว');
        }

        return back()
            ->withInput()
            ->with('error', implode(' · ', array_unique($errors)) ?: 'ไม่สามารถเพิ่มช่องที่ระบุได้');
    }

    public function update(Request $request, YouTubeChannel $channel): RedirectResponse
    {
        abort_unless($channel->user_id === $this->resolvePortfolioUserId(), 403);

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'is_active'           => ['nullable', 'boolean'],
            'ignore_shorts'       => ['nullable', 'boolean'],
            'custom_message'      => ['nullable', 'string', 'max:200'],
            'discord_webhook_url' => ['nullable', 'url', 'max:400'],
        ]);

        $customWebhook = trim((string) ($data['discord_webhook_url'] ?? ''));
        if ($customWebhook !== '' && ! DiscordNotifier::isValidWebhookUrl($customWebhook)) {
            return back()->with('error', 'Webhook URL เฉพาะช่องไม่ถูกต้อง (ต้องขึ้นต้นด้วย https://discord.com/api/webhooks/)');
        }

        $channel->update([
            'name'                => trim($data['name']),
            'is_active'           => $request->boolean('is_active'),
            'ignore_shorts'       => $request->boolean('ignore_shorts'),
            'custom_message'      => trim((string) ($data['custom_message'] ?? '')) ?: null,
            'discord_webhook_url' => $customWebhook !== '' ? $customWebhook : null,
        ]);

        return back()->with('status', "อัปเดตการตั้งค่าช่อง {$channel->name} แล้ว");
    }

    public function toggle(YouTubeChannel $channel): RedirectResponse
    {
        abort_unless($channel->user_id === $this->resolvePortfolioUserId(), 403);

        $channel->is_active = ! $channel->is_active;
        $channel->save();

        $state = $channel->is_active ? 'เปิด' : 'พัก';

        return back()->with('status', "{$state}การแจ้งเตือนช่อง {$channel->name} แล้ว");
    }

    public function destroy(YouTubeChannel $channel): RedirectResponse
    {
        abort_unless($channel->user_id === $this->resolvePortfolioUserId(), 403);

        $name = $channel->name;
        $channel->delete();

        return back()->with('status', "ลบช่อง {$name} ออกจากรายการติดตามแล้ว");
    }

    public function checkNow(Request $request, YouTubeFeedService $service): RedirectResponse
    {
        $userId = $this->resolvePortfolioUserId();

        if ($channelId = $request->input('channel_id')) {
            $channel = YouTubeChannel::query()
                ->where('user_id', $userId)
                ->findOrFail((int) $channelId);

            $channels = collect([$channel]);
        } else {
            $channels = YouTubeChannel::query()
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();
        }

        if ($channels->isEmpty()) {
            return back()->with('error', 'ยังไม่มีช่องที่เปิดแจ้งเตือนอยู่');
        }

        $notified = 0;
        $skippedShorts = 0;
        $failed = 0;
        $lastError = null;

        foreach ($channels as $channel) {
            $result = $service->checkChannel($channel);
            $notified += $result['notified'];
            $skippedShorts += $result['skipped_shorts'];
            if (! $result['ok']) {
                $failed += $result['failed'] > 0 ? $result['failed'] : 1;
                $lastError = $result['error'];
            }
        }

        if ($failed > 0 && $notified === 0) {
            return back()->with('error', "เช็ค {$channels->count()} ช่องไม่สำเร็จ: " . ($lastError ?: 'เกิดข้อผิดพลาด'));
        }

        return back()->with(
            'status',
            "เช็ค {$channels->count()} ช่องเรียบร้อย: แจ้งเตือนใหม่ {$notified} คลิป"
            . ($skippedShorts > 0 ? " (ข้าม Shorts {$skippedShorts} คลิป)" : '')
            . ($failed > 0 ? " · ส่งไม่สำเร็จ {$failed} รายการ" : '')
        );
    }

    public function testChannel(YouTubeChannel $channel, YouTubeFeedService $service): RedirectResponse
    {
        abort_unless($channel->user_id === $this->resolvePortfolioUserId(), 403);

        $video = $channel->videos()->orderByDesc('published_at')->first();

        if (! $video) {
            try {
                $feed = $service->fetchFeed($channel->channel_id);
                $video = $feed['videos'][0] ?? null;
            } catch (Throwable $e) {
                return back()->with('error', 'ดึงคลิปล่าสุดสำหรับทดสอบไม่สำเร็จ: ' . $e->getMessage());
            }
        }

        if (! $video) {
            $video = [
                'video_id'      => 'test',
                'title'         => "ตัวอย่างการแจ้งเตือนจากช่อง {$channel->name}",
                'url'           => $channel->channel_url,
                'thumbnail_url' => null,
                'is_short'      => false,
                'published_at'  => now(),
            ];
        }

        [$ok, $reason] = $service->sendVideoNotification($channel, $video, null, true);

        return $ok
            ? back()->with('status', "ส่งตัวอย่างแจ้งเตือนของช่อง {$channel->name} เข้า Discord แล้ว")
            : back()->with('error', 'ส่งตัวอย่างไม่สำเร็จ: ' . DiscordNotifier::translateError($reason));
    }

    /**
     * Token-protected HTTP endpoint for external cron schedulers (e.g. cron-job.org).
     */
    public function cron(Request $request, YouTubeFeedService $service): JsonResponse
    {
        $expected = trim((string) config('services.youtube_discord.cron_token', ''));
        $provided = trim((string) ($request->query('token') ?: $request->bearerToken() ?: ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok'      => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        if (! Schema::hasTable('portfolio_youtube_channels')) {
            return response()->json([
                'ok'       => false,
                'migrated' => false,
                'message'  => 'YouTube tables are not migrated yet',
            ], 503);
        }

        $channels = YouTubeChannel::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $totalNotified = 0;
        $totalSkippedShorts = 0;
        $totalFailed = 0;
        $channelSummaries = [];

        foreach ($channels as $channel) {
            $result = $service->checkChannel($channel);
            $totalNotified += $result['notified'];
            $totalSkippedShorts += $result['skipped_shorts'];

            $failedCount = 0;
            if (! $result['ok']) {
                $failedCount = $result['failed'] > 0 ? $result['failed'] : 1;
                $totalFailed += $failedCount;
            }

            $channelSummaries[] = [
                'id'             => $channel->id,
                'name'           => $channel->name,
                'ok'             => $result['ok'],
                'notified'       => $result['notified'],
                'skipped_shorts' => $result['skipped_shorts'],
                'failed'         => $failedCount,
                'error'          => $result['error'],
            ];
        }

        return response()->json([
            'ok'             => $totalFailed === 0,
            'migrated'       => true,
            'checked'        => $channels->count(),
            'notified'       => $totalNotified,
            'skipped_shorts' => $totalSkippedShorts,
            'failed'         => $totalFailed,
            'channels'       => $channelSummaries,
        ]);
    }
}
