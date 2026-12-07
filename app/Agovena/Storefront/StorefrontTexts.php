<?php

declare(strict_types=1);

namespace App\Agovena\Storefront;

use App\Agovena\Theme\ThemeManager;
use Illuminate\Support\Arr;

/**
 * Merchant overrides for storefront translation strings, per language.
 *
 * Overrides live in the active theme settings (key "texts") as a nested map that mirrors the lang
 * keys, ending in locale => text: texts.storefront.product.add_to_cart.nl. Stores keep the texts
 * they saved with earlier versions; there is no editor for them any more.
 *
 * Only the storefront and customer lang groups can be overridden. Keys that have their own
 * editor (homepage section defaults) are ignored so a text never has two sources.
 */
final class StorefrontTexts
{
    /** Lang groups a merchant may override. */
    public const GROUPS = ['storefront', 'customer'];

    /** Keys edited elsewhere in the customizer (homepage sections, benefits bar, footer). */
    private const EXCLUDED_PREFIXES = [
        'storefront.theme_defaults.',
        'storefront.highlights.defaults.',
        'storefront.faq.defaults.',
        'storefront.hero.default_promises.',
    ];

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    /** @var array<string, string>|null Overrides flattened to "key.locale" => text for O(1) lookups. */
    private ?array $flat = null;

    private bool $loading = false;

    /** Whether a lang key may be overridden by the merchant. */
    public function isEditable(string $key): bool
    {
        if (str_contains($key, '::')) {
            return false;
        }
        $group = strstr($key, '.', true);
        if ($group === false || ! in_array($group, self::GROUPS, true)) {
            return false;
        }
        foreach (self::EXCLUDED_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return false;
            }
        }

        return true;
    }

    /** Whether the merchant overrides any text at all; when not, translation takes the fast path. */
    public function hasOverrides(): bool
    {
        return $this->flat() !== [];
    }

    /** The merchant's text for a key in one language, or null to use the lang file. */
    public function lookup(string $key, string $locale): ?string
    {
        $flat = $this->flat();
        if ($flat === []) {
            return null;
        }

        return $flat[$key.'.'.$locale] ?? null;
    }

    /** Called when theme settings or the preview draft change. */
    public function forget(): void
    {
        $this->overrides = null;
        $this->flat = null;
    }

    /**
     * Non-empty overrides for editable keys as "key.locale" => text.
     *
     * @return array<string, string>
     */
    private function flat(): array
    {
        if ($this->flat !== null) {
            return $this->flat;
        }
        $flat = [];
        foreach (Arr::dot($this->overrides()) as $path => $text) {
            if (! is_string($path) || ! is_string($text) || trim($text) === '') {
                continue;
            }
            $cut = strrpos($path, '.');
            if ($cut !== false && $this->isEditable(substr($path, 0, $cut))) {
                $flat[$path] = $text;
            }
        }

        return $this->flat = $flat;
    }

    /** @return array<string, mixed> */
    private function overrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }
        // Reading settings must never translate again into this lookup.
        if ($this->loading) {
            return [];
        }
        $this->loading = true;
        try {
            $value = app(ThemeManager::class)->config()->get('texts', []);
            $this->overrides = is_array($value) ? $value : [];
        } catch (\Throwable) {
            // Settings are unavailable during install or before migrations.
            $this->overrides = [];
        } finally {
            $this->loading = false;
        }

        return $this->overrides;
    }
}
