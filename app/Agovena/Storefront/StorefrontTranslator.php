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
        $preview = $texts->previewActive();
        if (! $preview && ! $texts->hasOverrides()) {
            return parent::get($key, $replace, $locale, $fallback);
        }

        $override = $texts->lookup($key, (string) ($locale ?: $this->locale));
        $line = $override !== null ? $override : parent::get($key, [], $locale, $fallback);

        if (! is_string($line)) {
            return $line;
        }
        if ($replace === [] && $preview) {
            $texts->record($key, $line);
        }

        return $replace === [] ? $line : $this->makeReplacements($line, $replace);
    }

    /** The text from the lang files, ignoring merchant overrides. */
    public function fromFiles(string $key, string $locale): string
    {
        $line = parent::get($key, [], $locale);

        return is_string($line) ? $line : $key;
    }
}
