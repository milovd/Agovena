<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Colours of the announcement bar and its call to action button, derived from the accent colour
 * so the bar reads at WCAG AA (text 4.5:1, button surface against the bar 3:1) for any brand colour.
 *
 * The bar uses the accent as its background. The text is white when that reaches 4.5:1, otherwise
 * near-black. When neither does (a mid-tone accent) the background is darkened just enough for
 * white text. The button inverts the pair (surface in the text colour, label in the bar colour),
 * so it holds the same ratio against the bar as the text does.
 */
final class AnnouncementBarColours
{
    public const MIN_TEXT_RATIO = 4.5;

    public const MIN_SURFACE_RATIO = 3.0;

    public const LIGHT_TEXT = '#ffffff';

    public const DARK_TEXT = '#0b1220';

    /** @return array{background: string, text: string} */
    public static function for(string $accent): array
    {
        $background = self::normalise($accent) ?? '#155eef';

        if (self::ratio($background, self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
            return ['background' => $background, 'text' => self::LIGHT_TEXT];
        }
        if (self::ratio($background, self::DARK_TEXT) >= self::MIN_TEXT_RATIO) {
            return ['background' => $background, 'text' => self::DARK_TEXT];
        }

        // Mid-tone accent: neither text colour reaches 4.5:1, so keep white text and darken the bar.
        [$r, $g, $b] = self::channels($background);
        for ($keep = 99; $keep >= 0; $keep--) {
            $candidate = self::hex($r * $keep / 100, $g * $keep / 100, $b * $keep / 100);
            if (self::ratio($candidate, self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
                return ['background' => $candidate, 'text' => self::LIGHT_TEXT];
            }
        }

        return ['background' => '#000000', 'text' => self::LIGHT_TEXT];
    }

    /** WCAG contrast ratio between two hex colours. */
    public static function ratio(string $a, string $b): float
    {
        $first = self::luminance($a);
        $second = self::luminance($b);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    public static function normalise(string $hex): ?string
    {
        $hex = strtolower(trim($hex));
        if (preg_match('/\A#([0-9a-f])([0-9a-f])([0-9a-f])\z/', $hex, $m) === 1) {
            return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];
        }

        return preg_match('/\A#[0-9a-f]{6}\z/', $hex) === 1 ? $hex : null;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function channels(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private static function hex(float $r, float $g, float $b): string
    {
        return sprintf('#%02x%02x%02x', (int) floor($r), (int) floor($g), (int) floor($b));
    }

    private static function luminance(string $hex): float
    {
        $hex = self::normalise($hex) ?? '#000000';
        [$r, $g, $b] = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
