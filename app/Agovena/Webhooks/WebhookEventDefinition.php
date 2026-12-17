<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use InvalidArgumentException;

/**
 * Describes one webhook event: its stable name, schema version, group and data fields. Core
 * describes its own events in CoreWebhookEvents; Modules describe theirs in a WebhookEventSource.
 *
 * The name never changes once published. A field that changes meaning or type raises the
 * version; adding a field does not.
 */
final readonly class WebhookEventDefinition
{
    public const TONES = ['success', 'info', 'warning', 'danger', 'neutral'];

    /** @var list<WebhookField> */
    public array $fields;

    /**
     * @param  string  $label  translation key of the event name shown in Admin and Discord
     * @param  string  $groupLabel  translation key of the group heading
     * @param  array<mixed>  $fields  WebhookField objects; checked here because Modules build them
     * @param  string|null  $adminRoute  named Admin route that shows the subject, for links
     * @param  string|null  $adminRouteField  data field that holds the route parameter
     * @param  string|null  $headlineField  data field appended to the Discord title, such as an order number
     */
    public function __construct(
        public string $name,
        public string $group,
        public string $label,
        public string $groupLabel,
        public string $description,
        array $fields,
        public int $version = 1,
        public string $tone = 'info',
        public ?string $adminRoute = null,
        public ?string $adminRouteField = null,
        public ?string $headlineField = null,
        public bool $subscribable = true,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/', $name) !== 1 || strlen($name) > 64) {
            throw new InvalidArgumentException('Webhook event names look like [resource.action]: ['.$name.'].');
        }
        if (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $group) !== 1) {
            throw new InvalidArgumentException('Webhook event groups are snake_case: ['.$group.'].');
        }
        if ($version < 1) {
            throw new InvalidArgumentException('Webhook event versions start at 1.');
        }
        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException('Unknown webhook tone ['.$tone.'].');
        }

        $names = [];
        $validated = [];
        foreach ($fields as $field) {
            if (! $field instanceof WebhookField) {
                throw new InvalidArgumentException('Webhook event fields must be WebhookField objects.');
            }
            if (isset($names[$field->name])) {
                throw new InvalidArgumentException('Webhook event ['.$name.'] declares field ['.$field->name.'] twice.');
            }
            $names[$field->name] = true;
            $validated[] = $field;
        }
        foreach ($validated as $field) {
            if ($field->currencyField !== null && ! isset($names[$field->currencyField])) {
                throw new InvalidArgumentException('Money field ['.$field->name.'] of ['.$name.'] refers to a missing currency field.');
            }
        }
        foreach ([$adminRouteField, $headlineField] as $reference) {
            if ($reference !== null && ! isset($names[$reference])) {
                throw new InvalidArgumentException('Webhook event ['.$name.'] refers to a missing field ['.$reference.'].');
            }
        }

        $this->fields = $validated;
    }

    public function field(string $name): ?WebhookField
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    public function hasPersonalFields(): bool
    {
        foreach ($this->fields as $field) {
            if ($field->personal) {
                return true;
            }
        }

        return false;
    }

    /** The translated event name, or the stable name when the translation is missing. */
    public function translatedLabel(): string
    {
        $label = __($this->label);

        return is_string($label) && $label !== $this->label ? $label : $this->name;
    }

    public function translatedGroupLabel(): string
    {
        $label = __($this->groupLabel);

        return is_string($label) && $label !== $this->groupLabel ? $label : ucfirst(str_replace('_', ' ', $this->group));
    }

    /**
     * Only the fields this event declares, cast to their type. Personal fields are left out when
     * the webhook does not include customer details.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|int|bool|null>
     */
    public function payloadData(array $data, bool $includePersonal): array
    {
        $payload = [];
        foreach ($this->fields as $field) {
            if ($field->personal && ! $includePersonal) {
                continue;
            }
            $payload[$field->name] = $field->normalise($data[$field->name] ?? null);
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function toSchema(string $source): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version,
            'group' => $this->group,
            'label' => $this->translatedLabel(),
            'description' => $this->description,
            'source' => $source,
            'fields' => array_map(static fn (WebhookField $field): array => $field->toSchema(), $this->fields),
        ];
    }
}
