<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Support\MoneyFormatter;

/**
 * Turns a stored webhook payload into a Discord message: one embed with the event name as the
 * title, a colour per kind of event, the declared fields with readable values (amounts with
 * their currency, times in the reader's own time zone) and a link to Admin.
 *
 * The message stays within Discord's limits (title 256, description 4096, 25 fields, field
 * name 256 and value 1024, footer 2048, 6000 characters in total), never mentions anyone, and
 * escapes text written by customers so it cannot add links or formatting.
 */
final class DiscordMessage
{
    public const TITLE_LIMIT = 256;

    public const DESCRIPTION_LIMIT = 4096;

    public const FIELD_COUNT_LIMIT = 25;

    public const FIELD_NAME_LIMIT = 256;

    public const FIELD_VALUE_LIMIT = 1024;

    public const FOOTER_LIMIT = 2048;

    public const TOTAL_LIMIT = 6000;

    /** Embed colours per tone, as Discord integers. */
    public const COLOURS = [
        'success' => 0x16A34A,
        'info' => 0x155EEF,
        'warning' => 0xD97706,
        'danger' => 0xDC2626,
        'neutral' => 0x64748B,
    ];

    public function __construct(
        private readonly WebhookEventCatalog $catalog,
        private readonly SettingsRepository $settings,
        private readonly StorefrontPreferences $preferences,
    ) {}

    /**
     * The message in the store's Admin language, also when a queue worker sends it.
     *
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    public function build(array $payload): array
    {
        $previous = app()->getLocale();
        app()->setLocale($this->preferences->siteLocale());

        try {
            return $this->compose($payload);
        } finally {
            app()->setLocale($previous);
        }
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    private function compose(array $payload): array
    {
        $type = is_string($payload['type'] ?? null) ? $payload['type'] : 'event';
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $definition = $this->catalog->find($type);

        $title = $definition?->translatedLabel() ?? $type;
        $headline = $definition?->headlineField !== null ? ($data[$definition->headlineField] ?? null) : null;
        if (is_scalar($headline) && (string) $headline !== '') {
            // Titles do not render markdown, so the headline is not escaped here.
            $title .= ' · '.str_replace(["\r", "\n"], ' ', (string) $headline);
        }

        $embed = [
            'title' => self::cut($title, self::TITLE_LIMIT),
            'color' => self::COLOURS[$definition->tone ?? 'neutral'] ?? self::COLOURS['neutral'],
            'fields' => $definition !== null ? $this->definedFields($definition, $data) : $this->fallbackFields($data),
            'footer' => ['text' => self::cut($this->storeName().' · '.$type, self::FOOTER_LIMIT)],
        ];

        $adminUrl = $payload['links']['admin'] ?? null;
        if (is_string($adminUrl) && self::isLinkable($adminUrl)) {
            $embed['url'] = $adminUrl;
        }

        $createdAt = $payload['created_at'] ?? null;
        if (is_string($createdAt) && strtotime($createdAt) !== false) {
            $embed['timestamp'] = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($createdAt));
        }

        if ($type === CoreWebhookEvents::TEST_EVENT && is_string($data['message'] ?? null)) {
            $embed['description'] = self::cut($this->plain($data['message']), self::DESCRIPTION_LIMIT);
            $embed['fields'] = array_values(array_filter($embed['fields'], static fn (array $field): bool => $field['name'] !== __('admin.webhooks.fields.message')));
        }

        $embed = self::fitTotal($embed);

        return [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [$embed],
        ];
    }

    /**
     * Discord rejects embed URLs it cannot open, such as a local development host.
     */
    public static function isLinkable(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && $host !== ''
            && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            && ! str_ends_with($host, '.localhost')
            && ! str_ends_with($host, '.test');
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array{name: string, value: string, inline: bool}>
     */
    private function definedFields(WebhookEventDefinition $definition, array $data): array
    {
        $fields = [];
        foreach ($definition->fields as $field) {
            if ($field->label === null || ! array_key_exists($field->name, $data)) {
                continue;
            }
            if ($definition->headlineField === $field->name) {
                continue;
            }

            $value = $this->value($field, $data[$field->name], $data);
            if ($value === null) {
                continue;
            }

            $label = __($field->label);
            $fields[] = [
                'name' => self::cut(is_string($label) && $label !== $field->label ? $label : $field->name, self::FIELD_NAME_LIMIT),
                'value' => self::cut($value, self::FIELD_VALUE_LIMIT),
                'inline' => $field->inline,
            ];
        }

        return array_slice($fields, 0, self::FIELD_COUNT_LIMIT);
    }

    /**
     * An event whose definition is gone (its Module was disabled after the event was queued):
     * show its scalar data as is. The data was already filtered when it was published.
     *
     * @param  array<mixed>  $data
     * @return list<array{name: string, value: string, inline: bool}>
     */
    private function fallbackFields(array $data): array
    {
        $fields = [];
        foreach ($data as $name => $value) {
            if (! is_string($name) || ! is_scalar($value) || (string) $value === '') {
                continue;
            }
            $fields[] = [
                'name' => self::cut($name, self::FIELD_NAME_LIMIT),
                'value' => self::cut($this->plain(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value), self::FIELD_VALUE_LIMIT),
                'inline' => true,
            ];
        }

        return array_slice($fields, 0, self::FIELD_COUNT_LIMIT);
    }

    /** @param array<mixed> $data */
    private function value(WebhookField $field, mixed $value, array $data): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field->type) {
            'money' => is_numeric($value)
                ? MoneyFormatter::format((int) $value, is_string($data[$field->currencyField ?? 'currency'] ?? null) ? $data[$field->currencyField ?? 'currency'] : null)
                : null,
            'boolean' => (string) __($value ? 'admin.webhooks.values.yes' : 'admin.webhooks.values.no'),
            'datetime' => is_string($value) && strtotime($value) !== false ? '<t:'.strtotime($value).':f>' : null,
            'enum' => is_scalar($value) ? $this->enumLabel((string) $value) : null,
            'integer' => is_numeric($value) ? (string) (int) $value : null,
            'email' => is_string($value) ? $this->plain($value, keepAt: true) : null,
            default => is_scalar($value) ? $this->plain((string) $value) : null,
        };
    }

    private function enumLabel(string $value): string
    {
        $key = 'admin.webhooks.values.'.$value;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $this->plain(ucfirst(str_replace('_', ' ', $value)));
    }

    /**
     * Escape Discord markdown so text from customers cannot add links, mentions or formatting.
     */
    private function plain(string $value, bool $keepAt = false): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        if ($keepAt) {
            return (string) preg_replace('/([\\\\`*_~|>#\[\]()<])/u', '\\\\$1', $value);
        }

        return (string) preg_replace('/([\\\\`*_~|>#\[\]()<@])/u', '\\\\$1', $value);
    }

    private function storeName(): string
    {
        $name = $this->settings->get('general', 'site_name', config('app.name'));

        return is_string($name) && trim($name) !== '' ? trim($name) : 'Agovena';
    }

    private static function cut(string $value, int $limit): string
    {
        return mb_strlen($value) <= $limit ? $value : rtrim(mb_substr($value, 0, $limit - 1)).'…';
    }

    /**
     * Drop fields from the end until title, description, fields and footer fit in 6000 characters.
     *
     * @param  array<string, mixed>  $embed
     * @return array<string, mixed>
     */
    private static function fitTotal(array $embed): array
    {
        $length = static function (array $embed): int {
            $total = mb_strlen((string) ($embed['title'] ?? '')) + mb_strlen((string) ($embed['description'] ?? ''))
                + mb_strlen((string) ($embed['footer']['text'] ?? ''));
            foreach ($embed['fields'] as $field) {
                $total += mb_strlen($field['name']) + mb_strlen($field['value']);
            }

            return $total;
        };

        while ($length($embed) > self::TOTAL_LIMIT && $embed['fields'] !== []) {
            array_pop($embed['fields']);
        }

        return $embed;
    }
}
