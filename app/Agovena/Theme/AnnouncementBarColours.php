<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Colours of the announcement bar, derived from the accent colour so the bar text reads at WCAG AA
 * (4.5:1) for any brand colour.
 *
 * The bar is filled with the accent, so its text colour (and a darkened bar for a mid-tone accent)
 * come from {@see AccentColours}. The call to action button is a light tint of the text colour with
 * the label in the text colour, as the storefront has shown it since the first release.
 */
final class AnnouncementBarColours
{
    public const MIN_TEXT_RATIO = AccentColours::MIN_TEXT_RATIO;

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
