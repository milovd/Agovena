<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Colours of the announcement bar and its call to action button, derived from the accent colour
 * so the bar reads at WCAG AA (text 4.5:1, button surface against the bar 3:1) for any brand colour.
 *
 * The bar is filled with the accent, so its text colour (and a darkened bar for a mid-tone accent)
 * come from {@see AccentColours}. The button inverts the pair (surface in the text colour, label in
 * the bar colour), so it holds the same ratio against the bar as the text does.
 */
final class AnnouncementBarColours
{
    public const MIN_TEXT_RATIO = AccentColours::MIN_TEXT_RATIO;

    public const MIN_SURFACE_RATIO = 3.0;

    public const LIGHT_TEXT = AccentColours::LIGHT_TEXT;

    public const DARK_TEXT = AccentColours::DARK_TEXT;

    /** @return array{background: string, text: string} */
    public static function for(string $accent): array
    {
        return AccentColours::pair($accent);
    }

    /** WCAG contrast ratio between two hex colours. */
    public static function ratio(string $a, string $b): float
    {
        return AccentColours::ratio($a, $b);
    }

    public static function normalise(string $hex): ?string
    {
        return AccentColours::normalise($hex);
    }
}
