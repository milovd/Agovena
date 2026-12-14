<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use App\Agovena\Media\ImageVariants;
use App\Agovena\Media\PublicMedia;
use App\Agovena\Settings\SettingsRepository;

/**
 * Resolves the storefront mark. Never returns a URL that 404s.
 */
final class StorefrontBrand
{
    public const BUNDLED_LOGO = 'vendor/agovena/logo.png';

    /** A 64 px PNG of the bundled logo, made like ImageVariants icons, for a favicon without the full logo. */
    public const BUNDLED_ICON = 'vendor/agovena/logo-icon.png';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ImageVariants $variants,
    ) {}

    public function siteName(): string
    {
        return (string) $this->settings->get('general', 'site_name', config('app.name', 'Agovena'));
    }

    public function logoUrl(): string
    {
        $configured = $this->settings->get('branding', 'logo_path');
        $url = is_string($configured) ? PublicMedia::url($configured) : null;

        return $url ?? '/'.ltrim(self::BUNDLED_LOGO, '/');
    }

    /**
     * The favicon upload, else the logo. Prefers the small PNG icon the image pipeline makes of it, so a
     * first visit does not download the full upload; without that icon the original is used as before.
     */
    public function faviconUrl(): ?string
    {
        foreach (['favicon_path', 'logo_path'] as $key) {
            $path = $this->settings->get('branding', $key);
            $url = is_string($path) ? PublicMedia::url($path) : null;
            if ($url === null) {
                continue;
            }

            $icon = $this->variants->find(ltrim(str_replace('\\', '/', (string) $path), '/'))?->icon;

            return ($icon !== null ? PublicMedia::url($icon) : null) ?? $url;
        }

        return null;
    }
}
