<?php

declare(strict_types=1);

namespace App\Agovena\Storefront;

use Illuminate\Translation\Translator;

/**
 * The application translator with the merchant's storefront texts on top of the lang files.
 */
final class StorefrontTranslator extends Translator
{
    /**
     * @param  string  $key
     * @param  array<string, mixed>  $replace
     * @param  string|null  $locale
     * @param  bool  $fallback
     * @return string|array<mixed>
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        if (! (str_starts_with($key, 'storefront.') || str_starts_with($key, 'customer.'))) {
            return parent::get($key, $replace, $locale, $fallback);
        }

        // Scoped per request, so resolve it every time; the fast path costs one container hit.
        $texts = app(StorefrontTexts::class);
        if (! $texts->hasOverrides()) {
            return parent::get($key, $replace, $locale, $fallback);
        }

        $override = $texts->lookup($key, (string) ($locale ?: $this->locale));
        if ($override === null) {
            return parent::get($key, $replace, $locale, $fallback);
        }

        return $replace === [] ? $override : $this->makeReplacements($override, $replace);
    }

    /**
     * The lang file text without the merchant's overrides.
     *
     * @return string|array<mixed>
     */
    public function fileText(string $key, string $locale)
    {
        return parent::get($key, [], $locale);
    }
}
