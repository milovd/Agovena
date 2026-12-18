<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Resolves the shipped Admin colour tokens for both colour modes and measures WCAG contrast the way a
 * reader sees it, so tests can check real colours instead of matching CSS strings.
 */
final class AdminColours
{
    /** @return array{light: array<string, string>, dark: array<string, string>} */
    public static function modeTokens(): array
    {
        $css = (string) file_get_contents(base_path('themes/default/resources/css/admin/_tokens.css'));
        $split = (int) strpos($css, '[data-theme="dark"]');
        $parse = static function (string $block): array {
            preg_match_all('/(--ag-[a-z0-9-]+):\s*([^;]+);/', $block, $matches, PREG_SET_ORDER);

            return collect($matches)->mapWithKeys(fn (array $match): array => [$match[1] => trim($match[2])])->all();
        };
        $light = $parse(substr($css, 0, $split));

        return ['light' => $light, 'dark' => array_merge($light, $parse(substr($css, $split)))];
    }

    /**
     * Resolve a token value to [r, g, b, alpha]. Supports hex, rgb(r g b / a), var(--token),
     * var(--theme-custom-x, fallback) and color-mix(in srgb, colour p%, transparent).
     *
     * @param  array<string, string>  $tokens
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function resolve(string $value, array $tokens): array
    {
        $value = trim($value);

        if (preg_match('/^var\(--theme-custom-[a-z-]+,\s*(.+)\)$/', $value, $match) === 1) {
            return self::resolve($match[1], $tokens);
        }
        if (preg_match('/^var\((--[a-z0-9-]+)\)$/', $value, $match) === 1) {
            return self::resolve($tokens[$match[1]] ?? throw new RuntimeException('Unknown token '.$match[1]), $tokens);
        }
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $value, $match) === 1) {
            return [(float) hexdec(substr($match[1], 0, 2)), (float) hexdec(substr($match[1], 2, 2)), (float) hexdec(substr($match[1], 4, 2)), 1.0];
        }
        if (preg_match('/^rgb\((\d+) (\d+) (\d+)(?: \/ ([\d.]+))?\)$/', $value, $match) === 1) {
            return [(float) $match[1], (float) $match[2], (float) $match[3], isset($match[4]) ? (float) $match[4] : 1.0];
        }
        if (preg_match('/^color-mix\(in srgb,\s*(.+?)\s+(\d+)%,\s*transparent\)$/', $value, $match) === 1) {
            $colour = self::resolve($match[1], $tokens);
            $colour[3] *= ((int) $match[2]) / 100;

            return $colour;
        }

        if (preg_match('/^color-mix\(in srgb,\s*(.+?)\s+(\d+)%,\s*(.+)\)$/', $value, $match) === 1) {
            $over = self::resolve($match[1], $tokens);
            $base = self::resolve($match[3], $tokens);
            $share = ((int) $match[2]) / 100;

            return [
                $over[0] * $share + $base[0] * (1 - $share),
                $over[1] * $share + $base[1] * (1 - $share),
                $over[2] * $share + $base[2] * (1 - $share),
                1.0,
            ];
        }

        throw new RuntimeException('Cannot resolve colour: '.$value);
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $top
     * @param  array{0: float, 1: float, 2: float, 3: float}  $base
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function composite(array $top, array $base): array
    {
        $alpha = $top[3];

        return [
            $top[0] * $alpha + $base[0] * (1 - $alpha),
            $top[1] * $alpha + $base[1] * (1 - $alpha),
            $top[2] * $alpha + $base[2] * (1 - $alpha),
            1.0,
        ];
    }

    /** @param  array{0: float, 1: float, 2: float, 3: float}  $colour */
    public static function luminance(array $colour): float
    {
        $channels = array_map(static function (float $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, array_slice($colour, 0, 3));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $a
     * @param  array{0: float, 1: float, 2: float, 3: float}  $b
     */
    public static function contrast(array $a, array $b): float
    {
        [$high, $low] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($high + 0.05) / ($low + 0.05);
    }

    public static function ruleBody(string $css, string $selector): string
    {
        expect(preg_match('/(?:^|\n)'.preg_quote($selector, '/').' \{(?<body>[^}]*)\}/', $css, $match))->toBe(1, 'Missing rule '.$selector);

        return $match['body'];
    }

    public static function declaration(string $body, string $property): string
    {
        expect(preg_match('/(?:^|\s)'.preg_quote($property, '/').':\s*([^;]+);/', $body, $match))->toBe(1, 'Missing declaration '.$property);

        return trim($match[1]);
    }
}
