<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Readable text on a brand colour, derived from the accent so any surface that is filled with it
 * (announcement bar, primary buttons, active navigation) reads at WCAG AA (text 4.5:1).
 *
 * The text is white when the accent reaches 4.5:1 with it, otherwise near-black. When neither
 * does (a mid-tone accent) the fill is darkened just enough for white text, so the brand colour
 * only moves when it has to. Hover fills are nudged the same way, keeping the text colour.
 */
final class AccentColours
{
    public const MIN_TEXT_RATIO = 4.5;

    public const LIGHT_TEXT = '#ffffff';

    public const DARK_TEXT = '#0b1220';

    /** @return array{background: string, text: string} */
    public static function pair(string $accent): array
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

    /**
     * Fill, hover fill and text colour for a button or other surface filled with the accent.
     *
     * @return array{fill: string, hover: string, text: string}
     */
    public static function button(string $accent, string $hover): array
    {
        $pair = self::pair($accent);
        $text = $pair['text'];
        $hoverFill = self::normalise($hover) ?? $pair['background'];

        // Keep the text colour on hover: move the hover fill away from it until it reads.
        $target = $text === self::LIGHT_TEXT ? '#000000' : '#ffffff';
        [$r, $g, $b] = self::channels($hoverFill);
        [$tr, $tg, $tb] = self::channels($target);
        for ($step = 0; $step <= 100 && self::ratio($hoverFill, $text) < self::MIN_TEXT_RATIO; $step++) {
            $hoverFill = self::hex($r + ($tr - $r) * $step / 100, $g + ($tg - $g) * $step / 100, $b + ($tb - $b) * $step / 100);
        }

        return ['fill' => $pair['background'], 'hover' => $hoverFill, 'text' => $text];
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
