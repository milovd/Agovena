<?php

declare(strict_types=1);

use App\Agovena\Theme\AccentColours;
use App\Agovena\Theme\SurfaceColours;
use App\Agovena\Theme\ThemeManager;

/**
 * The header search and the domain search take every colour from theme tokens, so they follow the
 * look and the colour mode like the rest of the header: no literal colours, a dark muted surface
 * derived from the look itself (not a fixed slate), and placeholder, icon and text readable on it
 * for every shipped look.
 */

/** @return array<string, string> "file | selector" => declaration block, for rules whose selector matches $pattern */
function searchRules(string $pattern): array
{
    $rules = [];
    foreach (['_header.css', '_responsive.css', '_domain-search.css'] as $file) {
        $css = (string) file_get_contents(base_path("themes/default/resources/css/components/store/{$file}"));
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        // Flatten media queries: their inner rules are matched like top-level rules.
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
        foreach ($m as $rule) {
            $selector = trim($rule[1]);
            if (preg_match($pattern, $selector) === 1) {
                $rules[$file.' | '.$selector] = $rule[2];
            }
        }
    }

    return $rules;
}

/** @return array<string, array<string, string>> look key => colour field => hex */
function shippedLooks(): array
{
    $schema = require base_path('themes/default/settings.schema.php');
    $looks = [];
    foreach ($schema->looks() as $look) {
        foreach ($look['colors'] as $field => $hex) {
            $looks[$look['key']][substr($field, strlen('colors.'))] = strtolower($hex);
        }
    }

    return $looks;
}

test('the header search and the domain search use theme tokens for every colour', function () {
    $colourProperty = '/^\s*(color|background(?:-color)?|border(?:-[a-z]+)*-color|border(?:-(?:top|right|bottom|left))?|outline(?:-color)?|box-shadow|caret-color|--theme-autofill-bg)\s*:\s*(.+?)\s*;?\s*$/';
    $offenders = [];
    $checked = 0;

    foreach (searchRules('/\.store-header__search|\.store-header__mobile-search|\.store-domain-bar/') as $name => $body) {
        foreach (explode(';', $body) as $declaration) {
            if (preg_match($colourProperty, $declaration, $m) !== 1) {
                continue;
            }
            $checked++;
            $value = $m[2];
            // A literal colour (hex, rgb, hsl, named white or black) bypasses the look.
            if (preg_match('/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(|\b(?:white|black)\b/i', $value) === 1) {
                $offenders[] = "{$name}: {$m[1]}: {$value}";
            }
        }
    }

    expect($offenders)->toBe([])
        ->and($checked)->toBeGreaterThan(20);
});

test('the search field rests on the muted surface, focuses to the surface and shows keyboard focus in the accent text colour', function () {
    $rules = searchRules('/^\.store-header__search(?:--mobile)?(?::focus-within|:has\(\.store-header__search-input:focus-visible\))?$/');

    expect($rules['_header.css | .store-header__search'])->toContain('background: var(--theme-color-surface-muted)')
        ->and($rules['_header.css | .store-header__search:focus-within'])->toContain('background: var(--theme-color-surface)')
        ->and($rules['_header.css | .store-header__search:has(.store-header__search-input:focus-visible)'])
        ->toContain('outline: 2px solid var(--theme-color-accent-text)')
        ->and($rules['_header.css | .store-header__search--mobile'])->toContain('background: var(--theme-color-surface-muted)')
        ->and($rules['_header.css | .store-header__search--mobile:focus-within'])->toContain('border-color: var(--theme-color-accent-text)');

    $input = searchRules('/^\.store-header__search-input(?:::placeholder)?$/');
    expect($input['_header.css | .store-header__search-input'])->toContain('color: var(--theme-color-text)')
        ->and($input['_header.css | .store-header__search-input::placeholder'])->toContain('color: var(--theme-color-text-muted)');
});

test('the dark muted surface follows the look instead of a fixed slate', function () {
    $looks = shippedLooks();

    expect($looks)->toHaveKeys(['agovena', 'meadow', 'ember', 'plum', 'lagoon', 'graphite'])
        ->and(SurfaceColours::darkMuted($looks['agovena']['dark_surface'], $looks['agovena']['dark_border_strong']))
        ->toBe(SurfaceColours::DEFAULT_DARK_MUTED);

    foreach ($looks as $key => $colors) {
        if ($key === 'agovena') {
            continue;
        }
        $muted = SurfaceColours::darkMuted($colors['dark_surface'], $colors['dark_border_strong']);

        expect($muted)->not->toBe(SurfaceColours::DEFAULT_DARK_MUTED, $key)
            ->and($muted)->toBe(AccentColours::mix($colors['dark_border_strong'], $colors['dark_surface'], 0.4), $key)
            // One visible step up from the header surface, like the default (#1f2937 on #111827 is 1.2:1).
            ->and(AccentColours::ratio($muted, $colors['dark_surface']))->toBeGreaterThan(1.1, $key);
    }

    $tokens = (string) file_get_contents(base_path('themes/default/resources/css/settings/_tokens.css'));
    expect($tokens)->toContain('--theme-color-surface-muted: var(--theme-custom-dark-surface-muted, #1f2937);');
});

test('text, placeholder and icon read on the search field of every shipped look in both modes', function () {
    foreach (shippedLooks() as $key => $colors) {
        $fields = [
            'light' => [
                'rest' => AccentColours::mix($colors['accent'], $colors['surface'], 0.08),
                'focus' => $colors['surface'],
                'text' => $colors['text'],
                'muted' => $colors['text_muted'],
            ],
            'dark' => [
                'rest' => SurfaceColours::darkMuted($colors['dark_surface'], $colors['dark_border_strong']),
                'focus' => $colors['dark_surface'],
                'text' => $colors['dark_text'],
                'muted' => $colors['dark_text_muted'],
            ],
        ];

        foreach ($fields as $mode => $field) {
            foreach (['rest', 'focus'] as $state) {
                expect(AccentColours::ratio($field['text'], $field[$state]))->toBeGreaterThanOrEqual(4.5, "{$key} {$mode} text {$state}")
                    ->and(AccentColours::ratio($field['muted'], $field[$state]))->toBeGreaterThanOrEqual(4.5, "{$key} {$mode} placeholder {$state}");
            }
        }
    }
});

test('the storefront prints the dark muted surface of the active look', function () {
    $colors = shippedLooks()['meadow'];
    $config = app(ThemeManager::class)->config();
    foreach ($colors as $field => $hex) {
        $config->set('colors.'.$field, $hex);
    }

    $muted = SurfaceColours::darkMuted($colors['dark_surface'], $colors['dark_border_strong']);

    $this->get('/')
        ->assertOk()
        ->assertSee('--theme-custom-dark-surface-muted: '.$muted, false);

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('--theme-custom-dark-surface-muted: '.$muted, false);
});

test('every theme layout prints the dark muted surface', function () {
    foreach (['storefront', 'checkout', 'error'] as $layout) {
        $source = (string) file_get_contents(base_path("themes/default/views/layouts/{$layout}.blade.php"));

        expect($source)->toContain('--theme-custom-dark-surface-muted: {{ $darkSurfaceMuted }};', $layout)
            ->and($source)->toContain("'muted' => \$darkSurfaceMuted", $layout);
    }
});
