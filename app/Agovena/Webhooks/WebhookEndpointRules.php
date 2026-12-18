<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Models\WebhookEndpoint;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the Admin form and the management API, so both accept the same webhooks.
 *
 * Events are names from the catalog, or "*" for every event including later ones. Events a
 * webhook already stores stay valid while the Module that registered them is disabled, so the
 * webhook can still be saved. Discord webhooks need a Discord webhook URL and no signing secret.
 */
final class WebhookEndpointRules
{
    public const DISCORD_HOSTS = ['discord.com', 'discordapp.com', 'ptb.discord.com', 'canary.discord.com'];

    public function __construct(private readonly WebhookEventCatalog $catalog) {}

    /**
     * @return array<string, mixed>
     */
    public function livewire(?WebhookEndpoint $endpoint, bool $allEvents, string $destination): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'destination' => ['required', 'string', Rule::in(WebhookEndpoint::DESTINATIONS)],
            // Editing never loads the stored URL into the form; an empty field keeps it.
            'url' => [$endpoint === null ? 'required' : 'nullable', 'url:https', 'max:2000', $this->discordUrlRule($destination)],
            'secret' => [$endpoint === null && $destination !== 'discord' ? 'required' : 'nullable', 'string', 'max:500'],
            'events' => $allEvents ? ['array'] : ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in($this->allowedEvents($endpoint))],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function api(?WebhookEndpoint $endpoint, ?string $destination): array
    {
        $creating = $endpoint === null;
        $required = $creating ? 'required' : 'sometimes';
        $destination ??= $endpoint->destination ?? 'http';

        return [
            'name' => [$required, 'string', 'max:120'],
            'destination' => ['sometimes', 'string', Rule::in(WebhookEndpoint::DESTINATIONS)],
            'url' => [$required, 'url:https', 'max:2000', $this->discordUrlRule($destination)],
            'secret' => [$creating && $destination !== 'discord' ? 'required' : 'nullable', 'string', 'max:500'],
            'events' => [$required, 'array', 'min:1'],
            'events.*' => ['string', Rule::in([WebhookEventCatalog::ALL, ...$this->allowedEvents($endpoint)])],
            'include_personal_data' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => __('admin.webhooks.name'),
            'destination' => __('admin.webhooks.destination'),
            'url' => __('admin.webhooks.url'),
            'secret' => __('admin.webhooks.secret'),
            'events' => __('admin.webhooks.events'),
        ];
    }

    /**
     * Unique event names, "*" alone when it is present.
     *
     * @param  array<int|string, mixed>  $events
     * @return list<string>
     */
    public function normaliseEvents(array $events): array
    {
        $events = array_values(array_unique(array_filter($events, 'is_string')));

        return in_array(WebhookEventCatalog::ALL, $events, true) ? [WebhookEventCatalog::ALL] : $events;
    }

    public static function isDiscordWebhookUrl(string $url): bool
    {
        $parts = parse_url($url);

        return strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && in_array(strtolower((string) ($parts['host'] ?? '')), self::DISCORD_HOSTS, true)
            && preg_match('#^/api(?:/v\d+)?/webhooks/\d+/[A-Za-z0-9_-]+/?$#', (string) ($parts['path'] ?? '')) === 1;
    }

    /** @return list<string> */
    private function allowedEvents(?WebhookEndpoint $endpoint): array
    {
        $stored = array_values(array_filter($endpoint->events ?? [], static fn (string $event): bool => $event !== WebhookEventCatalog::ALL));

        return array_values(array_unique([...$this->catalog->all(), ...$stored]));
    }

    private function discordUrlRule(string $destination): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($destination): void {
            if ($destination === 'discord' && is_string($value) && ! self::isDiscordWebhookUrl($value)) {
                $fail(__('admin.webhooks.validation_discord_url'));
            }
        };
    }
}
