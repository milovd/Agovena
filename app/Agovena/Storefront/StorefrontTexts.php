<?php

declare(strict_types=1);

namespace App\Agovena\Storefront;

use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use Illuminate\Support\Arr;

/**
 * Merchant overrides for storefront translation strings, per language.
 *
 * Overrides live in the active theme settings (key "texts") as a nested map that mirrors the lang
 * keys, ending in locale => text: texts.storefront.product.add_to_cart.nl. The customizer edits
 * them as a draft like every other theme setting, so the preview shows unsaved changes.
 *
 * Only the storefront and customer lang groups are editable. Keys that already have their own
 * editor (homepage section defaults) are left out so a text is never edited in two places.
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

    private ?bool $preview = null;

    private bool $loading = false;

    /** @var array<string, string> Texts rendered in this request (preview only), key => text. */
    private array $rendered = [];

    /** @var list<string>|null */
    private ?array $keys = null;

    /** @var array<string, int>|null */
    private ?array $keySet = null;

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

    /** Whether the customizer preview is active for this request (resolved once per request). */
    public function previewActive(): bool
    {
        return $this->preview ??= app(ThemePreview::class)->isActive();
    }

    /** The lang file text for a key in one language, without the merchant's override. */
    public function defaultText(string $key, string $locale): string
    {
        /** @var StorefrontTranslator $translator Registered in AgovenaServiceProvider. */
        $translator = app('translator');

        return $translator->fromFiles($key, $locale);
    }

    /**
     * Editable keys grouped for the customizer: storefront.cart, customer.orders and so on.
     *
     * @return array<string, list<string>>
     */
    public function grouped(): array
    {
        $groups = [];
        foreach ($this->keys() as $key) {
            $parts = explode('.', $key);
            $group = count($parts) > 2 ? $parts[0].'.'.$parts[1] : $parts[0].'.general';
            $groups[$group][] = $key;
        }

        return $groups;
    }

    /** Remembers a text shown in the preview, so the editor can make it editable in place. */
    public function record(string $key, string $text): void
    {
        if ($this->isEditable($key) && trim($text) !== '' && ! str_contains($text, '<') && isset($this->keySet()[$key])) {
            $this->rendered[$key] ??= $text;
        }
    }

    /** @return array<string, string> */
    public function rendered(): array
    {
        return $this->rendered;
    }

    /**
     * Every editable key (string leaves of the lang groups), in the order of the lang files.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        $keys = [];
        foreach (self::GROUPS as $group) {
            $lines = trans($group, [], 'en');
            if (! is_array($lines)) {
                continue;
            }
            foreach (Arr::dot($lines) as $path => $line) {
                $key = $group.'.'.$path;
                if (is_string($line) && $this->isEditable($key)) {
                    $keys[] = $key;
                }
            }
        }

        return $this->keys = $keys;
    }

    /** @return array<string, int> */
    private function keySet(): array
    {
        return $this->keySet ??= array_flip($this->keys());
    }

    /** Called when theme settings or the preview draft change. */
    public function forget(): void
    {
        $this->overrides = null;
        $this->flat = null;
        $this->preview = null;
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
