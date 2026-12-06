<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

final class ThemeSettingsSchema
{
    /**
     * @param  list<ThemeSettingField>  $fields
     * @param  list<array<string, mixed>>  $colorPresets  Named color looks the theme ships: key, label (lang key),
     *                                                    colors (field key => #rrggbb) and optional swatches (four field keys).
     */
    public function __construct(
        public readonly array $fields,
        public readonly array $colorPresets = [],
    ) {}

    /**
     * The theme's color looks, cleaned: only color fields of this schema with a valid #rrggbb value,
     * and four swatch colors for the preview card. Invalid presets are dropped.
     *
     * @return list<array{key: string, label: string, colors: array<string, string>, swatches: list<string>}>
     */
    public function looks(): array
    {
        $looks = [];
        foreach ($this->colorPresets as $preset) {
            $key = $preset['key'] ?? null;
            if (! is_string($key) || preg_match('/^[a-z0-9_-]{1,40}$/', $key) !== 1 || isset($looks[$key])) {
                continue;
            }
            $colors = [];
            foreach (is_array($preset['colors'] ?? null) ? $preset['colors'] : [] as $field => $value) {
                if (is_string($field) && $this->field($field)?->type === 'color' && is_string($value) && self::isHexColor($value)) {
                    $colors[$field] = strtolower($value);
                }
            }
            if ($colors === []) {
                continue;
            }
            $swatchKeys = is_array($preset['swatches'] ?? null) ? $preset['swatches'] : [];
            $swatches = array_values(array_filter(array_map(
                static fn (mixed $field): ?string => is_string($field) ? ($colors[$field] ?? null) : null,
                $swatchKeys,
            )));
            if (count($swatches) < 4) {
                $swatches = array_slice(array_values($colors), 0, 4);
            }
            $label = $preset['label'] ?? null;
            $looks[$key] = [
                'key' => $key,
                'label' => is_string($label) && $label !== '' ? $label : $key,
                'colors' => $colors,
                'swatches' => array_slice($swatches, 0, 4),
            ];
        }

        return array_values($looks);
    }

    /**
     * The look whose colors all match the given flat values (case-insensitive), or null.
     *
     * @param  array<string, mixed>  $values
     */
    public function activeLook(array $values): ?string
    {
        foreach ($this->looks() as $look) {
            $matches = true;
            foreach ($look['colors'] as $field => $color) {
                $current = $values[$field] ?? $this->field($field)?->default;
                if (! is_string($current) || strtolower($current) !== $color) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return $look['key'];
            }
        }

        return null;
    }

    /**
     * Four current colors in the swatch order of the theme's looks, for a compact palette strip.
     * Empty when the theme ships no looks.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public function palette(array $values): array
    {
        foreach ($this->colorPresets as $preset) {
            $palette = [];
            foreach (is_array($preset['swatches'] ?? null) ? $preset['swatches'] : [] as $field) {
                $definition = is_string($field) ? $this->field($field) : null;
                if ($definition === null || $definition->type !== 'color') {
                    continue;
                }
                $color = $values[$definition->key] ?? $definition->default;
                if (is_string($color) && self::isHexColor($color)) {
                    $palette[] = strtolower($color);
                }
            }
            if (count($palette) >= 4) {
                return array_slice($palette, 0, 4);
            }
        }

        return [];
    }

    public static function isHexColor(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $defaults = [];
        foreach ($this->fields as $field) {
            $defaults[$field->key] = $field->default;
        }

        return $defaults;
    }

    public function field(string $key): ?ThemeSettingField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @return array<string, list<ThemeSettingField>>
     */
    public function grouped(): array
    {
        $groups = [];
        $sorted = $this->fields;
        usort($sorted, fn (ThemeSettingField $a, ThemeSettingField $b): int => $a->sort <=> $b->sort);

        foreach ($sorted as $field) {
            $groups[$field->group][] = $field;
        }

        return $groups;
    }
}
