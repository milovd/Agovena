<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

/**
 * The request body for a destination: the signed JSON envelope for generic HTTPS webhooks, a
 * formatted message for Discord.
 */
final class WebhookPayloadFormatter
{
    /**
     * @return array<mixed>
     */
    public static function format(?string $destination, mixed $payload): array
    {
        $payload = is_array($payload) ? $payload : [];
        if ($destination !== 'discord') {
            return $payload;
        }

        return app(DiscordMessage::class)->build($payload);
    }
}
