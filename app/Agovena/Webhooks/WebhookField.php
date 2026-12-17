<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One field in the data of a webhook event. The publisher only sends fields that the event
 * declares, so a schema is also the allowlist of what leaves the store.
 *
 * Values are always scalars. Personal fields (names, email addresses) are only sent to webhooks
 * that include customer details. A field with a label is shown in Discord messages.
 */
final readonly class WebhookField
{
    public const TYPES = ['string', 'integer', 'boolean', 'money', 'currency', 'datetime', 'date', 'enum', 'email'];

    /**
     * Name parts that never belong in a webhook payload: secrets, credentials and payment data.
     */
    public const FORBIDDEN_NAME_PARTS = [
        'password', 'passwd', 'secret', 'secrets', 'token', 'tokens', 'key', 'keys', 'apikey',
        'credential', 'credentials', 'authorization', 'auth', 'card', 'pan', 'cvc', 'cvv', 'iban',
        'bic', 'pin', 'otp', 'totp', 'recovery', 'signature', 'hash', 'session', 'cookie',
    ];

    public function __construct(
        public string $name,
        public string $type,
        public string $description,
        public bool $personal = false,
        public bool $nullable = false,
        public ?string $label = null,
        public ?string $currencyField = null,
        public bool $inline = true,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $name) !== 1) {
            throw new InvalidArgumentException('Webhook field names are snake_case: ['.$name.'].');
        }
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Unknown webhook field type ['.$type.'] for ['.$name.'].');
        }
        if (self::isForbiddenName($name)) {
            throw new InvalidArgumentException('Webhook field ['.$name.'] looks like a secret or payment detail and cannot be sent.');
        }
        if ($type === 'money' && $currencyField === null) {
            throw new InvalidArgumentException('Money field ['.$name.'] needs the name of its currency field.');
        }
    }

    public static function isForbiddenName(string $name): bool
    {
        foreach (explode('_', strtolower($name)) as $part) {
            if (in_array($part, self::FORBIDDEN_NAME_PARTS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cast a raw value to the declared type. Returns null for values that do not fit.
     */
    public function normalise(mixed $value): string|int|bool|null
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        return match ($this->type) {
            'integer', 'money' => is_numeric($value) ? (int) $value : null,
            'boolean' => (bool) $value,
            'currency' => is_string($value) && preg_match('/^[A-Za-z]{3}$/', $value) === 1 ? strtoupper($value) : null,
            'datetime' => $this->dateString($value, true),
            'date' => $this->dateString($value, false),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? mb_substr($value, 0, 254) : null,
            default => is_scalar($value) ? mb_substr(trim((string) $value), 0, 500) : null,
        };
    }

    /** @return array<string, mixed> */
    public function toSchema(): array
    {
        return array_filter([
            'name' => $this->name,
            'type' => $this->type,
            'description' => $this->description,
            'nullable' => $this->nullable,
            'personal' => $this->personal,
            'currency_field' => $this->currencyField,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function dateString(mixed $value, bool $withTime): ?string
    {
        try {
            $date = match (true) {
                $value instanceof \DateTimeInterface => CarbonImmutable::instance($value),
                is_string($value) && $value !== '' => CarbonImmutable::parse($value),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        if ($date === null) {
            return null;
        }

        return $withTime ? $date->utc()->toIso8601String() : $date->toDateString();
    }
}
