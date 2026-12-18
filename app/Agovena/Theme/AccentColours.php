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

    /**
     * The accent as a text colour on the page: links, outline buttons, eyebrows and icons.
     *
     * Surfaces keep the real brand colour; text uses this variant instead. The accent is moved
     * towards black (light mode) or white (dark mode) in the smallest step that reaches 4.5:1 on the
     * surface, the page background and the tints the Theme lays over them (muted surface, soft accent
     * fills), so any brand colour is readable as text. An accent that already reads is returned as it is.
     *
     * @param  string  $accent  Brand colour (or its hover colour) for this mode.
     * @param  string  $surface  Card and field background for this mode.
     * @param  string  $background  Page background for this mode.
     * @param  bool  $dark  True for the dark mode: lighten instead of darken.
     * @param  list<string>  $also  More backgrounds text sits on, such as the muted surface of the dark mode.
     */
    public static function text(string $accent, string $surface, string $background, bool $dark, array $also = []): string
    {
        $accent = self::normalise($accent) ?? '#155eef';
        $surface = self::normalise($surface) ?? ($dark ? '#111827' : '#ffffff');
        $background = self::normalise($background) ?? $surface;

        $backgrounds = [$surface, $background];
        foreach ($also as $extra) {
            $backgrounds[] = self::normalise($extra) ?? $surface;
        }
        // The Theme tints surfaces with the accent itself: 8% muted surface and page tint, 10% soft fill (16% in dark).
        foreach ($dark ? [0.16] : [0.08, 0.10] as $share) {
            foreach ([$surface, $background] as $base) {
                $backgrounds[] = self::mix($accent, self::normalise($base) ?? $surface, $share);
            }
        }

        $reads = static fn (string $colour): bool => min(array_map(
            static fn (string $backdrop): float => self::ratio($colour, $backdrop),
            $backgrounds,
        )) >= self::MIN_TEXT_RATIO;

        if ($reads($accent)) {
            return $accent;
        }

        $target = $dark ? '#ffffff' : '#000000';
        for ($step = 1; $step <= 100; $step++) {
            $candidate = self::mix($target, $accent, $step / 100);
            if ($reads($candidate)) {
                return $candidate;
            }
        }

        return $target;
    }

    /** Mix `$share` of `$colour` over `$base` (sRGB, like CSS color-mix). */
    public static function mix(string $colour, string $base, float $share): string
    {
        [$r, $g, $b] = self::channels(self::normalise($colour) ?? '#000000');
        [$br, $bg, $bb] = self::channels(self::normalise($base) ?? '#000000');

        return self::hex(
            round($r * $share + $br * (1 - $share)),
            round($g * $share + $bg * (1 - $share)),
            round($b * $share + $bb * (1 - $share)),
        );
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
