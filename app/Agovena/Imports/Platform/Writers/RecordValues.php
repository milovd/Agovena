<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Validation of canonical record values. Every failure is an InvalidArgumentException whose
 * message is safe to store on the import row (it names the field, never the value).
 */
final class RecordValues
{
    /** @param  array<string, mixed>  $data */
    public static function string(array $data, string $key, string $label, int $max = 255): string
    {
        $value = self::optionalString($data, $key, $max + 1);
        if ($value === null) {
            throw new InvalidArgumentException($label.' is required.');
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException($label.' is too long.');
        }

        return $value;
    }

    /** @param  array<string, mixed>  $data */
    public static function optionalString(array $data, string $key, int $max = 255): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || ! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** @param  array<string, mixed>  $data */
    public static function int(array $data, string $key, string $label, int $minimum = 0, ?int $maximum = null): int
    {
        $value = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || ($maximum !== null && $value > $maximum)) {
            throw new InvalidArgumentException($label.' is invalid.');
        }

        return $value;
    }

    /** @param  array<string, mixed>  $data */
    public static function optionalInt(array $data, string $key, string $label, int $minimum = 0, ?int $maximum = null): ?int
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }

        return self::int($data, $key, $label, $minimum, $maximum);
    }

    /** @param  array<string, mixed>  $data */
    public static function currency(array $data, string $key, string $label): string
    {
        $value = strtoupper(self::string($data, $key, $label, 3));
        if (preg_match('/\A[A-Z]{3}\z/', $value) !== 1) {
            throw new InvalidArgumentException($label.' is invalid.');
        }

        return $value;
    }

    /** @param  array<string, mixed>  $data */
    public static function date(array $data, string $key, string $label): ?Carbon
    {
        $value = self::optionalString($data, $key, 64);
        if ($value === null) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            throw new InvalidArgumentException($label.' is invalid.');
        }
    }

    /** @param  array<string, mixed>  $data */
    public static function bool(array $data, string $key, bool $default): bool
    {
        if (! array_key_exists($key, $data) || $data[$key] === null) {
            return $default;
        }

        return filter_var($data[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function list(array $data, string $key, string $label, bool $required = false): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException($label.' is invalid.');
        }
        if ($required && $value === []) {
            throw new InvalidArgumentException($label.' are required.');
        }
        $items = [];
        foreach ($value as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException($label.' are invalid.');
            }
            /** @var array<string, mixed> $item */
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /** Whether a model is untouched since the import created it. */
    public static function unchangedSince(Model $model, DateTimeInterface $importedAt): bool
    {
        $updatedAt = $model->getAttribute('updated_at');

        return ! $updatedAt instanceof DateTimeInterface || $updatedAt->getTimestamp() <= $importedAt->getTimestamp();
    }

    public static function refuse(string $what): never
    {
        throw new RuntimeException($what.' changed after the import or gained records of its own, so it cannot be rolled back safely.');
    }
}
