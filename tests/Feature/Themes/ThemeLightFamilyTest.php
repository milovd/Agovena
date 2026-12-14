<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;

/**
 * Light mode of the Default Theme is one brand-tinted family (page, header, footer, fields),
 * the mirror of dark mode. The tints come from tokens and the merchant's accent, never from a
 * hardcoded blue, and dark mode keeps its own explicit values.
 */
function themeCss(string $file): string
{
    return (string) file_get_contents(base_path('themes/default/resources/css/'.$file));
}

/** @return array{0: float, 1: float, 2: float} */
function themeRgb(string $hex): array
{
    $hex = ltrim($hex, '#');

    return [hexdec(substr($hex, 0, 2)) / 1, hexdec(substr($hex, 2, 2)) / 1, hexdec(substr($hex, 4, 2)) / 1];
}

/** color-mix(in srgb, $over $percent%, $base) */
function themeMix(array $over, float $percent, array $base): array
{
    return array_map(fn (float $o, float $b): float => $b * (1 - $percent / 100) + $o * ($percent / 100), $over, $base);
}

function themeContrast(array $a, array $b): float
{
    $lum = function (array $rgb): float {
        [$r, $g, $bl] = array_map(function (float $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $bl;
    };
    [$hi, $lo] = $lum($a) >= $lum($b) ? [$lum($a), $lum($b)] : [$lum($b), $lum($a)];

    return ($hi + 0.05) / ($lo + 0.05);
}

test('light tokens derive the header, footer and fields from the page and the accent', function () {
    $tokens = themeCss('settings/_tokens.css');
    [$light] = explode('[data-theme="dark"]', $tokens);

    expect($light)
        ->toContain('--theme-color-header-bg: color-mix(in srgb, var(--theme-color-surface) 55%, var(--theme-color-bg));')
        ->toContain('--theme-color-footer-bg: color-mix(in srgb, var(--theme-color-accent) 3%, var(--theme-color-bg));')
        ->toContain('--theme-color-surface-muted: color-mix(in srgb, var(--theme-color-accent) 8%, var(--theme-color-surface));')
        ->not->toContain('#eef2f7')
        ->not->toContain('#f4f6fa');
});

test('dark mode keeps explicit header and footer surfaces', function () {
    $tokens = themeCss('settings/_tokens.css');
    $dark = explode('[data-theme="dark"]', $tokens)[1];

    expect($dark)
        ->toContain('--theme-color-header-bg: var(--theme-color-surface);')
        ->toContain('--theme-color-footer-bg: color-mix(in srgb, var(--theme-color-surface-muted) 55%, var(--theme-color-surface));');
});

test('header and footer read their surface from the tokens', function () {
    expect(themeCss('components/store/_header.css'))->toContain('background: var(--theme-color-header-bg, var(--theme-color-surface));')
        ->and(themeCss('components/store/_footer.css'))->toContain('background: var(--theme-color-footer-bg,');
});

test('default muted text stays readable on every light surface of the default look', function () {
    $schema = (string) file_get_contents(base_path('themes/default/settings.schema.php'));
    preg_match("/key: 'colors.text_muted'.*?default: '(#[0-9a-fA-F]{6})'/s", $schema, $muted);
    preg_match("/key: 'colors.accent',.*?default: '(#[0-9a-fA-F]{6})'/s", $schema, $accent);

    $white = [255.0, 255.0, 255.0];
    $accentRgb = themeRgb($accent[1]);
    $mutedRgb = themeRgb($muted[1]);
    $page = themeMix($accentRgb, 5, $white);

    $surfaces = [
        'page' => $page,
        'header' => themeMix($white, 55, $page),
        'footer' => themeMix($accentRgb, 3, $page),
        'field and chip' => themeMix($accentRgb, 8, $white),
        'accent soft panel' => themeMix($accentRgb, 12, $page),
    ];

    foreach ($surfaces as $name => $rgb) {
        expect(themeContrast($mutedRgb, $rgb))->toBeGreaterThanOrEqual(4.5, "muted text on the {$name} surface");
    }
});

test('the default background follows the accent and a custom background is kept', function () {
    $config = app(ThemeManager::class)->config();

    $this->get('/')->assertOk()
        ->assertSee('--theme-color-bg: color-mix(in srgb, #155EEF 5%, #ffffff);', false);

    $config->set('colors.accent', '#B91C1C');
    $this->get('/')->assertOk()
        ->assertSee('--theme-color-bg: color-mix(in srgb, #B91C1C 5%, #ffffff);', false);

    $config->set('colors.background', '#faf5ee');
    $this->get('/')->assertOk()
        ->assertSee('--theme-color-bg: #faf5ee;', false)
        ->assertDontSee('--theme-color-bg: color-mix', false);
});

test('the legacy default background also follows the accent', function () {
    app(ThemeManager::class)->config()->set('colors.background', '#f4f6fa');

    $this->get('/')->assertOk()
        ->assertSee('--theme-color-bg: color-mix(in srgb, #155EEF 5%, #ffffff);', false);
});

test('checkout and error layouts derive the same page colour', function () {
    foreach (['checkout', 'error'] as $layout) {
        expect((string) file_get_contents(base_path("themes/default/views/layouts/{$layout}.blade.php")))
            ->toContain("'#f4f6fa', '#f3f7fe'")
            ->toContain('--theme-color-bg: {{ $bgCss }};');
    }
});
