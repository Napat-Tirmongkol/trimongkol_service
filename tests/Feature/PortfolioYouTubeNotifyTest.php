<?php

namespace Tests\Feature;

use App\Models\Portfolio\YouTubeChannel;
use App\Models\Portfolio\YouTubeVideo;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\DiscordNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortfolioYouTubeNotifyTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL_ID_1 = 'UC1234567890123456789012';
    private const CHANNEL_ID_2 = 'UCABCDEFGHIJKLMNOPQRSTUV';
    private const WEBHOOK_MAIN = 'https://discord.com/api/webhooks/111111/main-token';
    private const WEBHOOK_ALT = 'https://discord.com/api/webhooks/222222/alt-token';

    private function actingOwner(): User
    {
        Cache::forget('site_settings.all');
        config(['portfolio.allowed_emails' => ['owner@example.com']]);

        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->actingAs($user);

        return $user;
    }

    private function atomXml(string $channelName, array $entries): string
    {
        $itemsXml = '';
        foreach ($entries as $e) {
            $id = $e['id'];
            $title = htmlspecialchars($e['title'], ENT_XML1);
            $url = htmlspecialchars($e['url'] ?? "https://www.youtube.com/watch?v={$id}", ENT_XML1);
            $thumb = htmlspecialchars($e['thumb'] ?? "https://i.ytimg.com/vi/{$id}/hqdefault.jpg", ENT_XML1);
            $pub = $e['published'] ?? '2026-12-05T00:00:00+00:00';
            $desc = htmlspecialchars($e['description'] ?? 'Video description', ENT_XML1);

            $itemsXml .= <<<XML
  <entry>
    <id>yt:video:{$id}</id>
    <yt:videoId>{$id}</yt:videoId>
    <yt:channelId>{$channelName}</yt:channelId>
    <title>{$title}</title>
    <link rel="alternate" href="{$url}"/>
    <author><name>{$channelName}</name></author>
    <published>{$pub}</published>
    <updated>{$pub}</updated>
    <media:group>
      <media:title>{$title}</media:title>
      <media:thumbnail url="{$thumb}" width="480" height="360"/>
      <media:description>{$desc}</media:description>
    </media:group>
  </entry>
XML;
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">
  <title>{$channelName}</title>
  <author><name>{$channelName}</name></author>
{$itemsXml}
</feed>
XML;
    }

    public function test_unauthenticated_and_unauthorized_users_are_blocked(): void
    {
        config(['portfolio.allowed_emails' => ['owner@example.com']]);

        $this->get(route('portfolio.youtube.index'))
            ->assertRedirect(route('portfolio.login'));

        $intruder = User::factory()->create(['email' => 'stranger@example.com']);
        $this->actingAs($intruder);

        $this->get(route('portfolio.youtube.index'))
            ->assertForbidden();
    }

    public function test_owner_can_save_and_test_youtube_discord_webhook_and_reject_invalid_urls(): void
    {
        $this->actingOwner();
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        $this->post(route('portfolio.youtube.discord.update'), [
            'youtube_discord_webhook' => 'https://evil.example.com/webhook',
        ])->assertSessionHasErrors('youtube_discord_webhook');

        $this->post(route('portfolio.youtube.discord.update'), [
            'youtube_discord_webhook' => self::WEBHOOK_MAIN,
        ])->assertSessionHas('status');

        $this->assertSame(self::WEBHOOK_MAIN, Setting::get('youtube.discord_webhook'));

        $this->post(route('portfolio.youtube.discord.test'))
            ->assertSessionHas('status');

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_MAIN && str_contains($req['content'], 'ทดสอบ'));
    }

    public function test_youtube_webhook_falls_back_to_existing_health_then_global_discord_webhook(): void
    {
        $this->actingOwner();
        config(['services.youtube_discord.webhook' => null, 'services.health_discord.webhook' => null, 'services.discord.webhook' => null]);

        $this->assertNull(DiscordNotifier::youtubeWebhookSource());
        $this->assertFalse(DiscordNotifier::youtubeEnabled());

        Setting::updateOrCreate(['key' => 'discord.webhook'], ['value' => self::WEBHOOK_MAIN]);
        $this->assertSame('global', DiscordNotifier::youtubeWebhookSource());
        $this->assertSame(self::WEBHOOK_MAIN, DiscordNotifier::youtubeWebhook());

        Setting::updateOrCreate(['key' => 'health.discord_webhook'], ['value' => self::WEBHOOK_ALT]);
        $this->assertSame('health', DiscordNotifier::youtubeWebhookSource());
        $this->assertSame(self::WEBHOOK_ALT, DiscordNotifier::youtubeWebhook());

        $this->get(route('portfolio.youtube.index'))
            ->assertOk()
            ->assertSee('ใช้ Discord ส่วนตัวที่มีอยู่แล้ว');

        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);
        $this->assertSame('youtube', DiscordNotifier::youtubeWebhookSource());
        $this->assertSame(self::WEBHOOK_MAIN, DiscordNotifier::youtubeWebhook());
    }

    public function test_adding_channel_by_handle_and_id_seeds_existing_videos_without_discord_spam(): void
    {
        $owner = $this->actingOwner();
        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);

        $handleHtml = '<html><head>'
            . '<link rel="canonical" href="https://www.youtube.com/channel/' . self::CHANNEL_ID_1 . '">'
            . '<meta property="og:image" content="https://yt3.googleusercontent.com/avatar1.jpg">'
            . '</head></html>';

        Http::fake([
            'https://www.youtube.com/@testcreator' => Http::response($handleHtml, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_1 => Http::response(
                $this->atomXml('Test Creator', [
                    ['id' => 'vidOld1', 'title' => 'Old Video 1'],
                    ['id' => 'vidOld2', 'title' => 'Old Video 2'],
                ]),
                200
            ),
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_2 => Http::response(
                $this->atomXml('Direct ID Channel', [
                    ['id' => 'vidOld3', 'title' => 'Old Video 3'],
                ]),
                200
            ),
        ]);

        // Add via @handle
        $this->post(route('portfolio.youtube.channels.store'), [
            'channel_input'  => '@testcreator',
            'ignore_shorts'  => '1',
            'custom_message' => '<@999888777>',
        ])->assertSessionHas('status');

        // Add via raw UC... ID
        $this->post(route('portfolio.youtube.channels.store'), [
            'channel_input' => self::CHANNEL_ID_2,
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'        => $owner->id,
            'channel_id'     => self::CHANNEL_ID_1,
            'name'           => 'Test Creator',
            'handle'         => '@testcreator',
            'avatar_url'     => 'https://yt3.googleusercontent.com/avatar1.jpg',
            'ignore_shorts'  => 1,
            'custom_message' => '<@999888777>',
        ]);

        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'    => $owner->id,
            'channel_id' => self::CHANNEL_ID_2,
            'name'       => 'Direct ID Channel',
        ]);

        $this->assertSame(3, YouTubeVideo::count());
        $this->assertSame(0, YouTubeVideo::where('was_notified', true)->count());

        // Never sent any Discord messages during initial seeding
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'discord.com'));
    }

    public function test_ssrf_non_youtube_urls_are_rejected(): void
    {
        $this->actingOwner();
        Http::fake();

        $this->post(route('portfolio.youtube.channels.store'), [
            'channel_input' => 'http://127.0.0.1:8080/admin',
        ])->assertSessionHas('error');

        $this->assertSame(0, YouTubeChannel::count());
        Http::assertNothingSent();
    }

    public function test_check_feeds_command_notifies_new_videos_once_and_respects_shorts_webhook_and_active_flag(): void
    {
        $owner = $this->actingOwner();
        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);

        $ch1 = YouTubeChannel::create([
            'user_id'        => $owner->id,
            'channel_id'     => self::CHANNEL_ID_1,
            'name'           => 'Creator One',
            'handle'         => '@creator1',
            'channel_url'    => 'https://www.youtube.com/channel/' . self::CHANNEL_ID_1,
            'custom_message' => '<@111222333>',
            'is_active'      => true,
            'ignore_shorts'  => true,
        ]);

        YouTubeVideo::create([
            'youtube_channel_id' => $ch1->id,
            'video_id'           => 'seenVid1',
            'title'              => 'Seen Video',
            'url'                => 'https://www.youtube.com/watch?v=seenVid1',
            'was_notified'       => false,
        ]);

        $ch2 = YouTubeChannel::create([
            'user_id'             => $owner->id,
            'channel_id'          => self::CHANNEL_ID_2,
            'name'                => 'Creator Two',
            'channel_url'         => 'https://www.youtube.com/channel/' . self::CHANNEL_ID_2,
            'discord_webhook_url' => self::WEBHOOK_ALT,
            'is_active'           => true,
            'ignore_shorts'       => false,
            'last_checked_at'     => now()->subMinutes(10),
        ]);

        $paused = YouTubeChannel::create([
            'user_id'     => $owner->id,
            'channel_id'  => 'UCZZZZZZZZZZZZZZZZZZZZZZ',
            'name'        => 'Paused Channel',
            'channel_url' => 'https://www.youtube.com/channel/UCZZZZZZZZZZZZZZZZZZZZZZ',
            'is_active'   => false,
        ]);

        Http::fake([
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_1 => Http::response(
                $this->atomXml('Creator One', [
                    ['id' => 'newNormal1', 'title' => 'Brand New Normal Video', 'published' => '2026-12-05T02:00:00+00:00'],
                    ['id' => 'newShort1', 'title' => 'Quick Short', 'url' => 'https://www.youtube.com/shorts/newShort1', 'published' => '2026-12-05T01:00:00+00:00'],
                    ['id' => 'seenVid1', 'title' => 'Seen Video', 'published' => '2026-12-04T00:00:00+00:00'],
                ]),
                200
            ),
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_2 => Http::response(
                $this->atomXml('Creator Two', [
                    ['id' => 'altVideo1', 'title' => 'Alt Channel Video', 'published' => '2026-12-05T03:00:00+00:00'],
                ]),
                200
            ),
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        // First run: 1 normal from ch1 (Short skipped), 1 from ch2 to alt webhook, paused skipped
        $this->artisan('youtube:check-feeds')->assertExitCode(0);

        $this->assertDatabaseHas('portfolio_youtube_videos', [
            'youtube_channel_id' => $ch1->id,
            'video_id'           => 'newNormal1',
            'was_notified'       => 1,
        ]);
        $this->assertDatabaseHas('portfolio_youtube_videos', [
            'youtube_channel_id' => $ch1->id,
            'video_id'           => 'newShort1',
            'is_short'           => 1,
            'was_notified'       => 0,
        ]);
        $this->assertDatabaseHas('portfolio_youtube_videos', [
            'youtube_channel_id' => $ch2->id,
            'video_id'           => 'altVideo1',
            'was_notified'       => 1,
        ]);

        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_MAIN
            && $req['content'] === '<@111222333>'
            && str_contains($req['embeds'][0]['title'], 'Brand New Normal Video')
            && $req['embeds'][0]['image']['url'] === 'https://i.ytimg.com/vi/newNormal1/hqdefault.jpg');

        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_ALT
            && str_contains($req['embeds'][0]['title'], 'Alt Channel Video'));

        Http::assertNotSent(fn ($req) => str_contains($req->url(), $paused->channel_id));

        // Second run: nothing new, no duplicate Discord posts
        $this->artisan('youtube:check-feeds')->assertExitCode(0);
        Http::assertSentCount(6);
        $discordCalls = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'discord.com'));
        $this->assertCount(2, $discordCalls);

        // Blade view renders cleanly with tracked channels & recent notifications
        $this->get(route('portfolio.youtube.index'))
            ->assertOk()
            ->assertSee('Creator One')
            ->assertSee('Brand New Normal Video');
    }

    public function test_toggle_update_test_check_now_and_delete_channel(): void
    {
        $owner = $this->actingOwner();
        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);

        $channel = YouTubeChannel::create([
            'user_id'     => $owner->id,
            'channel_id'  => self::CHANNEL_ID_1,
            'name'        => 'Original Name',
            'channel_url' => 'https://www.youtube.com/channel/' . self::CHANNEL_ID_1,
            'is_active'   => true,
        ]);

        $video = YouTubeVideo::create([
            'youtube_channel_id' => $channel->id,
            'video_id'           => 'latestVid1',
            'title'              => 'Latest Video',
            'url'                => 'https://www.youtube.com/watch?v=latestVid1',
            'thumbnail_url'      => 'https://i.ytimg.com/vi/latestVid1/hqdefault.jpg',
            'published_at'       => now(),
            'was_notified'       => false,
        ]);

        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
            'https://www.youtube.com/feeds/videos.xml*' => Http::response(
                $this->atomXml('Original Name', [
                    ['id' => 'latestVid1', 'title' => 'Latest Video'],
                    ['id' => 'freshVid2', 'title' => 'Fresh Video 2'],
                ]),
                200
            ),
        ]);

        // Toggle pause & resume
        $this->post(route('portfolio.youtube.channels.toggle', $channel))->assertSessionHas('status');
        $this->assertFalse($channel->fresh()->is_active);
        $this->post(route('portfolio.youtube.channels.toggle', $channel))->assertSessionHas('status');
        $this->assertTrue($channel->fresh()->is_active);

        // Update settings
        $this->patch(route('portfolio.youtube.channels.update', $channel), [
            'name'           => 'Renamed Channel',
            'is_active'      => '1',
            'ignore_shorts'  => '1',
            'custom_message' => 'Hey!',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'id'             => $channel->id,
            'name'           => 'Renamed Channel',
            'ignore_shorts'  => 1,
            'custom_message' => 'Hey!',
        ]);

        // Test latest video
        $this->post(route('portfolio.youtube.channels.test', $channel))->assertSessionHas('status');
        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_MAIN
            && str_contains($req['embeds'][0]['title'], '[ทดสอบ]')
            && str_contains($req['embeds'][0]['title'], $video->title));

        // Check now endpoint
        $this->post(route('portfolio.youtube.check-now'), ['channel_id' => $channel->id])
            ->assertSessionHas('status');
        $this->assertDatabaseHas('portfolio_youtube_videos', [
            'youtube_channel_id' => $channel->id,
            'video_id'           => 'freshVid2',
            'was_notified'       => 1,
        ]);

        // Delete cascades videos
        $this->delete(route('portfolio.youtube.channels.destroy', $channel))->assertSessionHas('status');
        $this->assertDatabaseMissing('portfolio_youtube_channels', ['id' => $channel->id]);
        $this->assertSame(0, YouTubeVideo::where('youtube_channel_id', $channel->id)->count());
    }

    public function test_thai_percent_encoded_handles_and_multi_url_paste_work(): void
    {
        $owner = $this->actingOwner();

        $html1 = '<html><head><link rel="canonical" href="https://www.youtube.com/channel/' . self::CHANNEL_ID_1 . '"></head></html>';
        $html2 = '<html><head><link rel="canonical" href="https://www.youtube.com/channel/' . self::CHANNEL_ID_2 . '"></head></html>';

        Http::fake([
            'https://www.youtube.com/@Lung-A' => Http::response($html1, 200),
            'https://www.youtube.com/@%E0%B8%84%E0%B8%B8%E0%B8%93%E0%B8%AB%E0%B8%99%E0%B8%B9%E0%B9%80%E0%B8%ADKhunnooA' => Http::response($html2, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_1 => Http::response(
                $this->atomXml('Lung-A ลุงเอ', [['id' => 'v1', 'title' => 'Ep 1']]),
                200
            ),
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_2 => Http::response(
                $this->atomXml('คุณหนูเอ KhunnooA', [['id' => 'v2', 'title' => 'Ep 2']]),
                200
            ),
        ]);

        $this->post(route('portfolio.youtube.channels.store'), [
            'channel_input' => "https://www.youtube.com/@Lung-A https://www.youtube.com/@%E0%B8%84%E0%B8%B8%E0%B8%93%E0%B8%AB%E0%B8%99%E0%B8%B9%E0%B9%80%E0%B8%ADKhunnooA",
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'    => $owner->id,
            'channel_id' => self::CHANNEL_ID_1,
            'handle'     => '@Lung-A',
        ]);
        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'    => $owner->id,
            'channel_id' => self::CHANNEL_ID_2,
            'handle'     => '@คุณหนูเอKhunnooA',
        ]);
    }

    public function test_preseeded_channel_seeds_quietly_on_first_check_and_migration_seeds_default_channels(): void
    {
        $owner = $this->actingOwner();
        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);

        $migration = require database_path('migrations/2026_12_05_000002_seed_default_youtube_channels.php');
        $migration->up();

        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'         => $owner->id,
            'channel_id'      => 'UCzf1EbXTHZHK6_G-Q-MT3vw',
            'name'            => 'Lung-A ลุงเอ',
            'handle'          => '@Lung-A',
            'last_checked_at' => null,
        ]);
        $this->assertDatabaseHas('portfolio_youtube_channels', [
            'user_id'         => $owner->id,
            'channel_id'      => 'UCm1Cq3QjSZrgWWjn1WWDxfw',
            'name'            => 'คุณหนูเอ KhunnooA',
            'handle'          => '@คุณหนูเอKhunnooA',
            'last_checked_at' => null,
        ]);

        Http::fake([
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCzf1EbXTHZHK6_G-Q-MT3vw' => Http::sequence()
                ->push($this->atomXml('Lung-A ลุงเอ', [['id' => 'seedOld1', 'title' => 'Old Stream']]), 200)
                ->push($this->atomXml('Lung-A ลุงเอ', [
                    ['id' => 'newLive2', 'title' => 'New Stream Live', 'published' => '2026-12-05T04:00:00+00:00'],
                    ['id' => 'seedOld1', 'title' => 'Old Stream'],
                ]), 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCm1Cq3QjSZrgWWjn1WWDxfw' => Http::response(
                $this->atomXml('คุณหนูเอ KhunnooA', [['id' => 'seedOld2', 'title' => 'Old Vlog']]),
                200
            ),
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        // First poll seeds existing videos silently (0 Discord alerts)
        $this->artisan('youtube:check-feeds')->assertExitCode(0);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'discord.com'));

        // Second poll notifies only the brand new video
        $this->artisan('youtube:check-feeds')->assertExitCode(0);
        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_MAIN
            && str_contains($req['embeds'][0]['title'], 'New Stream Live'));
    }

    public function test_api_youtube_cron_requires_valid_token_and_checks_active_channels(): void
    {
        $owner = $this->actingOwner();
        config(['services.youtube_discord.cron_token' => 'secret-cron-token-123']);
        Setting::updateOrCreate(['key' => 'youtube.discord_webhook'], ['value' => self::WEBHOOK_MAIN]);

        $channel = YouTubeChannel::create([
            'user_id'         => $owner->id,
            'channel_id'      => self::CHANNEL_ID_1,
            'name'            => 'Cron Channel',
            'channel_url'     => 'https://www.youtube.com/channel/' . self::CHANNEL_ID_1,
            'is_active'       => true,
            'last_checked_at' => now()->subMinutes(10),
        ]);

        YouTubeVideo::create([
            'youtube_channel_id' => $channel->id,
            'video_id'           => 'cronOld1',
            'title'              => 'Old Video',
            'url'                => 'https://www.youtube.com/watch?v=cronOld1',
            'was_notified'       => false,
        ]);

        Http::fake([
            'https://www.youtube.com/feeds/videos.xml?channel_id=' . self::CHANNEL_ID_1 => Http::response(
                $this->atomXml('Cron Channel', [
                    ['id' => 'cronNew2', 'title' => 'Cron New Live', 'published' => '2026-12-06T02:15:00+07:00'],
                    ['id' => 'cronOld1', 'title' => 'Old Video', 'published' => '2026-12-05T02:15:00+07:00'],
                ]),
                200
            ),
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        // Missing / wrong token -> 401
        $this->getJson(route('api.youtube.cron'))->assertUnauthorized();
        $this->getJson(route('api.youtube.cron', ['token' => 'wrong']))->assertUnauthorized();

        // Valid token -> 200 and notifies new video
        $this->getJson(route('api.youtube.cron', ['token' => 'secret-cron-token-123']))
            ->assertOk()
            ->assertJson([
                'ok'       => true,
                'migrated' => true,
                'checked'  => 1,
                'notified' => 1,
                'failed'   => 0,
            ]);

        Http::assertSent(fn ($req) => $req->url() === self::WEBHOOK_MAIN
            && str_contains($req['embeds'][0]['title'], 'Cron New Live'));
    }
}
