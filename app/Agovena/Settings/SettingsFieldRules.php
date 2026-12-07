<?php

declare(strict_types=1);

namespace App\Agovena\Settings;

use App\Agovena\Admin\SettingsField;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

/**
 * Validation and storage casting for registered settings fields, shared by the
 * Admin settings hub and the management API so both accept exactly the same values.
 */
final class SettingsFieldRules
{
    /** Field types that only Admin may write: secrets and uploaded images. */
    public const ADMIN_ONLY_TYPES = ['password', 'secret', 'image'];

    /** @return list<string|In|Exists> */
    public function rules(SettingsField $field): array
    {
        return match ($field->type) {
            'boolean' => ['nullable', 'boolean'],
            'select' => ['required', 'string', Rule::in($this->optionValues($field))],
            'currency' => [
                'required',
                'string',
                'size:3',
                Rule::exists('currencies', 'code')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'timezone' => ['required', 'timezone'],
            'integer' => ['required', 'integer', 'min:'.($field->min ?? 0), 'max:'.($field->max ?? 365)],
            'percentage' => ['required', 'integer', 'min:'.($field->min ?? 0), 'max:'.($field->max ?? 100)],
            'email' => ['nullable', 'email', 'max:255'],
            'text' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:255'],
            default => ['nullable', 'string', 'max:255'],
        };
    }

    /**
     * @return list<string>
     */
    public function optionValues(SettingsField $field): array
    {
        $options = $field->options ?? [];
        if ($options === []) {
            return [];
        }

        if (array_is_list($options)) {
            /** @var list<string> $values */
            $values = array_map(static fn ($value): string => (string) $value, $options);

            return $values;
        }

        /** @var list<string> $keys */
        $keys = array_map(static fn ($value): string => (string) $value, array_keys($options));

        return $keys;
    }

    /** The value as it is stored for this field type. */
    public function cast(SettingsField $field, mixed $value): mixed
    {
        return match ($field->type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            'currency' => strtoupper((string) $value),
            default => $value,
        };
    }
}
