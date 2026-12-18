<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Surface steps the Default Theme derives from the colours of a look, so fields and muted panels
 * follow the look instead of a fixed slate.
 */
final class SurfaceColours
{
    /** The muted dark surface of the shipped default colours (search field, table heads, order cards). */
    public const DEFAULT_DARK_MUTED = '#1f2937';

    private const DEFAULT_DARK_SURFACE = '#111827';

    private const DEFAULT_DARK_BORDER_STRONG = '#334155';

    /**
     * Muted surface of the dark mode: 40% of the strong border over the surface, one step up from
     * the surface in the hue of the look. The shipped default colours keep their exact #1f2937.
     */
    public static function darkMuted(string $surface, string $borderStrong): string
    {
        $surface = AccentColours::normalise($surface) ?? self::DEFAULT_DARK_SURFACE;
        $borderStrong = AccentColours::normalise($borderStrong) ?? self::DEFAULT_DARK_BORDER_STRONG;

        if ($surface === self::DEFAULT_DARK_SURFACE && $borderStrong === self::DEFAULT_DARK_BORDER_STRONG) {
            return self::DEFAULT_DARK_MUTED;
        }

        return AccentColours::mix($borderStrong, $surface, 0.4);
    }
}
