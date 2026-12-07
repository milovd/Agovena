<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Vite as ViteFacade;

/**
 * Presentation rules for the asset tags that theme layouts print with @vite.
 */
final class ViteTags
{
    /**
     * Layouts link the stylesheet right after the preload hint, so the hint saves nothing. After
     * a Livewire navigate the hint is added again next to a stylesheet that is already applied,
     * and the browser then warns that the resource was preloaded but not used. Script chunks keep
     * their modulepreload hints.
     */
    public static function withoutStylePreload(?Vite $vite = null): void
    {
        $resolver = static fn (?string $src, string $url): array|false => str_ends_with(
            strtolower((string) parse_url($url, PHP_URL_PATH)),
            '.css',
        ) ? false : [];

        if ($vite instanceof Vite) {
            $vite->usePreloadTagAttributes($resolver);

            return;
        }

        ViteFacade::usePreloadTagAttributes($resolver);
    }
}
