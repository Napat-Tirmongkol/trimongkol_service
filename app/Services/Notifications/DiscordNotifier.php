<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;

/**
 * Post notifications to a Discord channel via an incoming webhook URL.
 * Platform-level channel — configured once in /admin → Notifications and
 * reusable by any product.
 *
 * A single webhook URL is all that's needed (no token, no recipient ID).
 * Every send is best-effort: any failure is logged and swallowed.
 */
class DiscordNotifier
{
    public static function enabled(): bool
    {
        return filled(self::webhook());
    }

    public static function webhook(): ?string
    {
        // Not encrypted: a Discord webhook URL is a capability, not a secret
        // credential, and storing it as plain text keeps the admin form able
        // to show/verify it. Still server-side only.
        return setting('discord.webhook') ?: config('services.discord.webhook');
    }

    public static function healthEnabled(): bool
    {
        return filled(self::healthWebhook());
    }

    /** Dedicated webhook for /portfolio/health shift alerts so Spidey Bot stays payment-only. */
    public static function healthWebhook(): ?string
    {
        return setting('health.discord_webhook') ?: config('services.health_discord.webhook');
    }

    public static function youtubeEnabled(): bool
    {
        return filled(self::youtubeWebhook());
    }

    /** Optional YouTube-specific webhook override (does not include health/global fallbacks). */
    public static function youtubeWebhookOverride(): ?string
    {
        return setting('youtube.discord_webhook') ?: config('services.youtube_discord.webhook');
    }

    /**
     * Resolve YouTube webhook in priority order:
     * 1. Dedicated YouTube override (`youtube.discord_webhook` / `YOUTUBE_DISCORD_WEBHOOK_URL`)
     * 2. Existing personal Portfolio/Health Discord webhook (`health.discord_webhook` / `HEALTH_DISCORD_WEBHOOK_URL`)
     * 3. Global Discord webhook (`discord.webhook` / `DISCORD_WEBHOOK_URL`)
     */
    public static function youtubeWebhook(): ?string
    {
        return self::youtubeWebhookOverride()
            ?: self::healthWebhook()
            ?: self::webhook();
    }

    /** Identify which config layer supplies the active YouTube webhook: youtube | health | global | null. */
    public static function youtubeWebhookSource(): ?string
    {
        if (filled(self::youtubeWebhookOverride())) {
            return 'youtube';
        }
        if (filled(self::healthWebhook())) {
            return 'health';
        }
        if (filled(self::webhook())) {
            return 'global';
        }

        return null;
    }

    public static function isValidWebhookUrl(?string $url): bool
    {
        return filled($url) && (bool) preg_match('#^https://(\w+\.)?discord(app)?\.com/api/webhooks/#', $url);
    }

    /**
     * Post a plain-text message. Returns [ok, message] for the admin test
     * button. Never throws. Pass $webhookUrl to target a dedicated channel.
     */
    public static function send(string $text, ?string $webhookUrl = null): array
    {
        return self::postPayload([
            'content' => mb_substr($text, 0, 1900),
        ], $webhookUrl ?? self::webhook());
    }

    /** Fire-and-forget: send if configured, ignore the result. */
    public static function notify(string $text, ?string $webhookUrl = null): void
    {
        $url = $webhookUrl ?? self::webhook();
        if (filled($url)) {
            self::send($text, $url);
        }
    }

    /** Send strictly to the dedicated SOC Health Radar Discord channel (never falls back to global webhook). */
    public static function sendHealth(string $text): array
    {
        return self::send($text, self::healthWebhook() ?? '');
    }

    /** Fire-and-forget strictly to the dedicated SOC Health Radar Discord channel. */
    public static function notifyHealth(string $text): void
    {
        if (self::healthEnabled()) {
            self::sendHealth($text);
        }
    }

    /**
     * Post a rich embed card. Never throws.
     * Pass $webhookUrl to use a specific channel instead of the global one.
     */
    public static function sendEmbed(array $embed, ?string $webhookUrl = null): array
    {
        return self::postPayload(['embeds' => [$embed]], $webhookUrl ?? self::webhook());
    }

    /**
     * Fire-and-forget embed.
     * Pass $webhookUrl to override the global webhook (e.g. per-product channel).
     */
    public static function notifyEmbed(array $embed, ?string $webhookUrl = null): void
    {
        $url = $webhookUrl ?? self::webhook();
        if (filled($url)) {
            self::sendEmbed($embed, $url);
        }
    }

    /** Send a rich embed card strictly to the dedicated SOC Health Radar Discord channel. */
    public static function sendHealthEmbed(array $embed): array
    {
        return self::sendEmbed($embed, self::healthWebhook() ?? '');
    }

    /** Fire-and-forget rich embed strictly to the dedicated SOC Health Radar Discord channel. */
    public static function notifyHealthEmbed(array $embed): void
    {
        if (self::healthEnabled()) {
            self::sendHealthEmbed($embed);
        }
    }

    /** Send a plain-text message strictly to a YouTube Discord webhook (never falls back to global webhook). */
    public static function sendYoutube(string $text, ?string $webhookUrl = null): array
    {
        return self::send($text, $webhookUrl ?: (self::youtubeWebhook() ?? ''));
    }

    /** Send a rich embed (with optional mention/prefix content) strictly to a YouTube Discord webhook. */
    public static function sendYoutubeEmbed(array $embed, ?string $webhookUrl = null, ?string $content = null): array
    {
        $payload = ['embeds' => [$embed]];
        if (filled($content)) {
            $payload['content'] = mb_substr(trim((string) $content), 0, 1900);
        }

        return self::postPayload($payload, $webhookUrl ?: (self::youtubeWebhook() ?? ''));
    }

    private static function postPayload(array $payload, ?string $url): array
    {
        if (! filled($url)) {
            return [false, 'not_configured'];
        }

        if (! self::isValidWebhookUrl($url)) {
            return [false, 'bad_url'];
        }

        try {
            $res = Http::timeout(10)->post($url, $payload);
        } catch (\Throwable $e) {
            report($e);
            return [false, 'unreachable'];
        }

        if ($res->successful()) {
            return [true, 'ok'];
        }

        $reason = match ($res->status()) {
            401, 403, 404 => 'bad_url',
            429 => 'rate_limited',
            default => 'http_'.$res->status(),
        };

        return [false, $reason];
    }

    /** Translate a Discord channel error token into user-facing text. */
    public static function translateError(string $token): string
    {
        $key = "app.admin.notifications.discord_err_{$token}";
        $translated = __($key);

        return $translated !== $key ? $translated : $token;
    }
}
