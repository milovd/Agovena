<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Storefront\StorefrontTexts;
use App\Agovena\Storefront\StorefrontTranslator;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemePreview;
use App\Agovena\Theme\ThemeViews;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Translation\Translator;

/**
 * Binds the theme services and swaps in the storefront translator.
 */
final class ThemeBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->singleton(ThemeManager::class);
        $this->app->singleton(ThemeViews::class);
        $this->app->scoped(ThemePreview::class);
        $this->app->scoped(StorefrontTexts::class);
        // Merchant storefront texts sit on top of the lang files.
        $this->app->extend('translator', static function (Translator $translator): StorefrontTranslator {
            $storefront = new StorefrontTranslator($translator->getLoader(), $translator->getLocale());
            $storefront->setFallback($translator->getFallback());

            return $storefront;
        });
    }
}
