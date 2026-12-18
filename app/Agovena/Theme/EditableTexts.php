<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use Illuminate\Support\Arr;

/**
 * Storefront lang strings the customizer edits beside the theme settings: the fixed texts on the
 * homepage sections, the header and the footer. Other pages (account, checkout) keep the lang files.
 *
 * Edits are stored in the theme setting "texts" (nested like the lang keys, ending in locale => text),
 * which StorefrontTexts applies on every __() call. Each key belongs to one place in the panel.
 */
final class EditableTexts
{
    public const MAX_LENGTH = 200;

    /** Keys per panel place: a homepage section type, "header", "footer" or "auth" (sign-in pages). Counters have an _one and _other key. */
    public const GROUPS = [
        'hero' => [
            'storefront.nav.browse_categories',
            'storefront.hero.account_heading',
            'storefront.hero.orders',
            'storefront.hero.support',
            'storefront.hero.account_settings',
            'storefront.hero.browse_catalog',
            'storefront.hero.categories_one',
            'storefront.hero.categories_other',
            'storefront.hero.spotlight_fallback',
        ],
        'featured_categories' => [
            'storefront.nav.all_categories',
            'storefront.home.category_products_one',
            'storefront.home.category_products_other',
        ],
        'featured_products' => [
            'storefront.catalog.empty_title',
            'storefront.catalog.section_empty_text',
        ],
        'header' => [
            'storefront.nav.categories',
            'storefront.nav.shop_all',
            'storefront.nav.browse_collection',
            'storefront.search.placeholder',
            'storefront.nav.login',
            'storefront.nav.register',
        ],
        'footer' => [
            'storefront.footer.shop',
            'storefront.nav.shop_products',
            'storefront.footer.account',
            'storefront.nav.dashboard',
            'storefront.nav.orders',
            'storefront.footer.support',
            'storefront.footer.legal',
            'storefront.cookie_consent.settings_link',
            'storefront.footer.rights',
        ],
        // The short line and the label above it on the panel beside the sign-in, register, password and two-factor forms.
        'auth' => [
            'storefront.auth_panel.login.eyebrow',
            'storefront.auth_panel.login.title',
            'storefront.auth_panel.register.eyebrow',
            'storefront.auth_panel.register.title',
            'storefront.auth_panel.recovery.eyebrow',
            'storefront.auth_panel.recovery.title',
            'storefront.auth_panel.verify.eyebrow',
            'storefront.auth_panel.verify.title',
            'storefront.auth_panel.two_factor.eyebrow',
            'storefront.auth_panel.two_factor.title',
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function isEditable(string $key): bool
    {
        return self::owner($key) !== null;
    }

    /** The panel place of a key: a section type, "header", "footer" or "auth". */
    public static function owner(string $key): ?string
    {
        foreach (self::GROUPS as $owner => $keys) {
            if (in_array($key, $keys, true)) {
                return $owner;
            }
        }

        return null;
    }

    /** The Admin label of a key's field. */
    public static function labelKey(string $key): string
    {
        return 'admin.appearance.customize.copy.'.str_replace('.', '_', substr($key, strlen('storefront.')));
    }

    /** A counter text for a number, e.g. "7 categories"; the one/other keys stay plain strings so they are easy to edit. */
    public static function count(string $base, int $count): string
    {
        return (string) __($base.'_'.($count === 1 ? 'one' : 'other'), ['count' => $count]);
    }

    /** The counter key a number uses, for the preview attribute. */
    public static function countKey(string $base, int $count): string
    {
        return $base.'_'.($count === 1 ? 'one' : 'other');
    }

    /** The text from the lang files, without the merchant's overrides: the default and placeholder. */
    public static function fileText(string $key, string $locale): string
    {
        // The app translator is the StorefrontTranslator; fileText skips the merchant's overrides.
        $text = app('translator')->fileText($key, $locale);

        return is_string($text) && $text !== $key ? $text : '';
    }

    /**
     * Only the editable keys of a stored "texts" map, as key => locale => text.
     *
     * @param  array<mixed>  $stored
     * @return array<string, mixed> Nested like the lang keys.
     */
    public static function extract(array $stored): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $value = Arr::get($stored, $key);
            if (is_array($value)) {
                Arr::set($out, $key, $value);
            }
        }

        return self::normalize($out);
    }

    /**
     * Cleans edited texts: known keys and languages, one plain line each. A text equal to the lang
     * file default is dropped, so it keeps following the file.
     *
     * @param  array<mixed>  $texts  Nested like the lang keys.
     * @return array<string, mixed>
     */
    public static function normalize(array $texts): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $value = Arr::get($texts, $key);
            if (! is_array($value)) {
                continue;
            }
            foreach (ThemeConfig::locales() as $locale) {
                $text = $value[$locale] ?? null;
                if (! is_string($text)) {
                    continue;
                }
                $clean = mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($text))), 0, self::MAX_LENGTH);
                if ($clean !== '' && $clean !== self::fileText($key, $locale)) {
                    Arr::set($out, $key.'.'.$locale, $clean);
                }
            }
        }

        return $out;
    }

    /**
     * The stored "texts" setting with the editable keys replaced by the edited ones; older
     * overrides of other keys stay as they were.
     *
     * @param  array<mixed>  $stored
     * @param  array<mixed>  $edited
     * @return array<string, mixed>
     */
    public static function merge(array $stored, array $edited): array
    {
        foreach (self::keys() as $key) {
            Arr::forget($stored, $key);
        }

        return array_replace_recursive(self::prune($stored), self::normalize($edited));
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, mixed>
     */
    private static function prune(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $value = self::prune($value);
                if ($value === []) {
                    continue;
                }
            }
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
