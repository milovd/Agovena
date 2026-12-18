<?php

declare(strict_types=1);

namespace App\Agovena\Theme;

/**
 * Readable text on a brand colour, derived from the accent so any surface that is filled with it
 * (announcement bar, primary buttons, active navigation) reads at WCAG AA (text 4.5:1).
 *
 * Text on an accent fill is white. When white does not reach 4.5:1 on the accent, the fill is
 * deepened instead (same hue, lower lightness) until it does, so a light dark-mode
 * accent such as #60a5fa becomes a deeper blue with white text, like the buttons of the light mode.
 * Only a very light brand colour (yellow, pastels), which deepening would turn into a different
 * colour such as olive brown, keeps its fill and gets dark text. Hover fills keep the text colour.
 */
final class AccentColours
{
    public const MIN_TEXT_RATIO = 4.5;

    public const LIGHT_TEXT = '#ffffff';

    public const DARK_TEXT = '#0b1220';

    /**
     * Relative luminance from which an accent counts as very light and keeps dark text.
     *
     * White reaches 4.5:1 only on a fill with a luminance of at most 0.183. From 0.42 the deepened
     * fill would sit more than 2:1 away from the brand colour, which reads as another colour
     * (yellow #fde047 turns olive brown, amber brown, pastel blue a mid blue). Below it the
     * deepened fill stays the same colour a step darker (#60a5fa deepens to #1676dc, 1.8:1).
     */
    public const VERY_LIGHT_LUMINANCE = 0.42;

    /** Minimum contrast between a fill and its hover fill, so hover is a visible colour shift. */
    public const MIN_HOVER_SHIFT = 1.25;

    /** @var array<string, string> Derived colours per input; the maths is pure and runs a few times per page. */
    private static array $memo = [];

    /** @return array{background: string, text: string} */
    public static function pair(string $accent): array
    {
        $background = self::normalise($accent) ?? '#155eef';

        if (self::ratio($background, self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
            return ['background' => $background, 'text' => self::LIGHT_TEXT];
        }
        if (self::isVeryLight($background)) {
            return ['background' => $background, 'text' => self::DARK_TEXT];
        }

        return ['background' => self::deepen($background), 'text' => self::LIGHT_TEXT];
    }

    /**
     * Fill, hover fill and text colour for a button or other surface filled with the accent.
     *
     * @return array{fill: string, hover: string, text: string}
     */
    public static function button(string $accent, string $hover): array
    {
        $pair = self::pair($accent);
        $fill = $pair['background'];
        $text = $pair['text'];
        $hoverFill = self::normalise($hover) ?? $fill;

        if ($text === self::LIGHT_TEXT) {
            $hoverFill = self::deepen($hoverFill);
        } else {
            // Very light accent with dark text: move the hover fill towards white until the text reads.
            [$r, $g, $b] = self::channels($hoverFill);
            for ($step = 0; $step <= 100 && self::ratio($hoverFill, $text) < self::MIN_TEXT_RATIO; $step++) {
                $hoverFill = self::hex($r + (255 - $r) * $step / 100, $g + (255 - $g) * $step / 100, $b + (255 - $b) * $step / 100);
            }
        }

        // A hover fill that looks the same as the fill (a deepened light hover, or hover set to the accent) gets a fuller step.
        if (self::ratio($hoverFill, $fill) < self::MIN_HOVER_SHIFT) {
            $hoverFill = self::shift($fill, $text);
        }

        return ['fill' => $fill, 'hover' => $hoverFill, 'text' => $text];
    }

    /** True for a brand colour so light that deepening it for white text would change its colour. */
    public static function isVeryLight(string $accent): bool
    {
        return self::luminance(self::normalise($accent) ?? '#155eef') >= self::VERY_LIGHT_LUMINANCE;
    }

    /**
     * The colour at the highest lightness on which white text reaches 4.5:1, with the same hue and
     * the same relative colourfulness (OKLCH lightness, chroma as a share of the most the hue holds
     * at that lightness, like a designed 400 to 600 palette step). A colour that already reads is
     * returned unchanged.
     */
    public static function deepen(string $colour): string
    {
        $colour = self::normalise($colour) ?? '#155eef';
        if (self::ratio($colour, self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
            return $colour;
        }

        return self::$memo['deepen'.$colour] ??= self::deepenUnreadable($colour);
    }

    private static function deepenUnreadable(string $colour): string
    {
        [$lightness] = self::oklch($colour);
        $low = 0.0;
        $high = $lightness;
        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            if (self::ratio(self::atLightness($colour, $mid), self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }
        // Hex rounding can land just under the ratio: step down until the rounded colour reads.
        for ($step = 0; $step <= 50; $step++) {
            $candidate = self::atLightness($colour, max(0.0, $low - $step / 1000));
            if (self::ratio($candidate, self::LIGHT_TEXT) >= self::MIN_TEXT_RATIO) {
                return $candidate;
            }
        }

        return '#000000';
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

    /**
     * A fuller hover step of the fill: lower lightness while the text still reads, else (a fill
     * that is already near black) higher lightness.
     */
    private static function shift(string $fill, string $text): string
    {
        return self::$memo['shift'.$fill.$text] ??= self::shiftUncached($fill, $text);
    }

    private static function shiftUncached(string $fill, string $text): string
    {
        [$lightness] = self::oklch($fill);
        foreach ([-1, 1] as $direction) {
            for ($step = 1; $step <= 100; $step++) {
                $target = $lightness + $direction * $step / 200;
                if ($target < 0 || $target > 1) {
                    break;
                }
                $candidate = self::atLightness($fill, $target);
                if (self::ratio($candidate, $text) < self::MIN_TEXT_RATIO) {
                    break;
                }
                if (self::ratio($candidate, $fill) >= self::MIN_HOVER_SHIFT) {
                    return $candidate;
                }
            }
        }

        return $fill;
    }

    /**
     * The colour moved to OKLCH lightness `$target`, same hue, chroma at the same share of the gamut
     * maximum (capped at 1.25 times the original chroma, so a pastel does not turn into a neon).
     */
    private static function atLightness(string $hex, float $target): string
    {
        [$lightness, $chroma, $hue] = self::oklch($hex);
        $max = self::maxChroma($lightness, $hue);
        $share = $max > 0.0 ? min(1.0, $chroma / $max) : 0.0;
        $targetChroma = min($share * self::maxChroma($target, $hue), $chroma * 1.25);

        return self::fromLinear(self::oklchToLinear($target, $targetChroma, $hue));
    }

    /** @return array{0: float, 1: float, 2: float} OKLCH lightness, chroma and hue (radians). */
    private static function oklch(string $hex): array
    {
        [$r, $g, $b] = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bAxis = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [$lightness, sqrt($a * $a + $bAxis * $bAxis), atan2($bAxis, $a)];
    }

    /** @return array{0: float, 1: float, 2: float} Linear sRGB, may fall outside 0..1 when out of gamut. */
    private static function oklchToLinear(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos($hue);
        $b = $chroma * sin($hue);
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    /** The highest chroma the hue holds at this lightness inside sRGB. */
    private static function maxChroma(float $lightness, float $hue): float
    {
        $low = 0.0;
        $high = 0.5;
        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            $inGamut = true;
            foreach (self::oklchToLinear($lightness, $mid, $hue) as $channel) {
                if ($channel < -0.00001 || $channel > 1.00001) {
                    $inGamut = false;
                }
            }
            if ($inGamut) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return $low;
    }

    /** @param  array{0: float, 1: float, 2: float}  $linear */
    private static function fromLinear(array $linear): string
    {
        $channels = array_map(static function (float $value): int {
            $value = max(0.0, min(1.0, $value));
            $encoded = $value <= 0.0031308 ? 12.92 * $value : 1.055 * ($value ** (1 / 2.4)) - 0.055;

            return (int) round(max(0.0, min(1.0, $encoded)) * 255);
        }, $linear);

        return sprintf('#%02x%02x%02x', ...$channels);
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
