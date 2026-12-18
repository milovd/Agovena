<?php

declare(strict_types=1);

use App\Agovena\Theme\AccentColours;
use App\Agovena\Theme\ThemeManager;

/**
 * Text on a surface filled with the accent (primary buttons, active navigation, the Register
 * button) must read at WCAG AA in both colour modes, for the shipped colours and for any brand
 * colour a merchant picks. The text is white, as on the demo: when white does not read the fill is
 * deepened (same hue, lower lightness); only a very light brand colour keeps dark text. Derived
 * per colour mode by AccentColours, the same logic as the announcement bar.
 */

/** @return list<string> */
function fillAccents(): array
{
    $accents = [];
    foreach ([0, 40, 80, 120, 160, 200, 255] as $r) {
        foreach ([0, 64, 128, 192, 255] as $g) {
            foreach ([0, 64, 128, 192, 255] as $b) {
                $accents[] = sprintf('#%02x%02x%02x', $r, $g, $b);
            }
        }
    }

    return [...$accents, '#155eef', '#60a5fa', '#fde047', '#3b82f6', '#0ea5e9', '#22c55e', '#ef4444', '#f97316', '#797979', '#777777', '#7e22ce', '#0f766e'];
}

/** @return array<string, string> "file | selector" => declaration block of the store stylesheets */
function storeRules(): array
{
    $rules = [];
    $files = glob(base_path('themes/default/resources/css/components/store/*.css')) ?: [];
    foreach ($files as $file) {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) file_get_contents($file), $m, PREG_SET_ORDER);
        foreach ($m as $rule) {
            $rules[basename($file).' | '.trim($rule[1])] = $rule[2];
        }
    }

    return $rules;
}

test('text, fill and hover fill reach WCAG AA for any accent and any hover colour', function () {
    foreach (fillAccents() as $accent) {
        foreach ([$accent, '#1249c7', '#93c5fd', '#ffffff', '#000000', '#eab308'] as $hover) {
            $button = AccentColours::button($accent, $hover);

            expect(AccentColours::ratio($button['fill'], $button['text']))
                ->toBeGreaterThanOrEqual(AccentColours::MIN_TEXT_RATIO, "text on fill for {$accent}")
                ->and(AccentColours::ratio($button['hover'], $button['text']))
                ->toBeGreaterThanOrEqual(AccentColours::MIN_TEXT_RATIO, "text on hover fill for {$accent} / {$hover}");
        }
    }
});

test('text on a fill is white and the fill is deepened when white does not read, except on a very light accent', function () {
    expect(AccentColours::button('#155eef', '#1249c7'))->toBe(['fill' => '#155eef', 'hover' => '#1249c7', 'text' => '#ffffff'])
        // The default dark accent: a deeper blue with white text, hover a fuller step of it.
        ->and(AccentColours::button('#60a5fa', '#93c5fd'))->toBe(['fill' => '#1676dc', 'hover' => '#1266c0', 'text' => '#ffffff'])
        ->and(AccentColours::button('#fde047', '#eab308'))->toBe(['fill' => '#fde047', 'hover' => '#eab308', 'text' => '#0b1220']);

    $mid = AccentColours::button('#777777', '#888888');
    expect($mid['fill'])->not->toBe('#777777')
        ->and($mid['text'])->toBe('#ffffff')
        ->and(AccentColours::ratio($mid['fill'], '#777777'))->toBeLessThan(1.1);

    foreach (fillAccents() as $accent) {
        $button = AccentColours::button($accent, $accent);
        if ($button['text'] === AccentColours::LIGHT_TEXT) {
            continue;
        }
        expect(AccentColours::isVeryLight($accent))->toBeTrue("dark text only on a very light accent, not {$accent}")
            ->and($button['fill'])->toBe($accent);
    }
});

test('a deepened fill keeps the hue of the brand colour and stays close to it', function () {
    foreach (fillAccents() as $accent) {
        $fill = AccentColours::pair($accent)['background'];
        if ($fill === $accent) {
            continue;
        }
        // Deepened only when white did not read, never further than the very light threshold allows (2:1).
        expect(AccentColours::ratio($accent, '#ffffff'))->toBeLessThan(AccentColours::MIN_TEXT_RATIO, $accent)
            ->and(AccentColours::ratio($accent, $fill))->toBeLessThanOrEqual(2.05, $accent);

        [$r, $g, $b] = sscanf($accent, '#%02x%02x%02x');
        if (max($r, $g, $b) - min($r, $g, $b) > 40) {
            // A coloured accent keeps its hue (HSL, within a few degrees of rounding).
            $hue = static function (string $hex): float {
                [$r, $g, $b] = array_map(static fn (int $c): float => $c / 255, sscanf($hex, '#%02x%02x%02x'));
                $max = max($r, $g, $b);
                $delta = $max - min($r, $g, $b);
                $h = match ($max) {
                    $r => fmod(($g - $b) / $delta + 6, 6),
                    $g => ($b - $r) / $delta + 2,
                    default => ($r - $g) / $delta + 4,
                };

                return $h * 60;
            };
            $difference = abs($hue($accent) - $hue($fill));
            expect(min($difference, 360 - $difference))->toBeLessThan(12.0, "hue of {$accent} -> {$fill}");
        }
    }

    // Red stays red and blue stays blue, as in a designed palette step.
    expect(AccentColours::pair('#ef4444')['background'])->toBe('#db3839')
        ->and(AccentColours::pair('#16a34a')['background'])->toBe('#11883d');
});

test('hover is always a visible shift of the fill, also when the hover colour equals the accent', function () {
    foreach (fillAccents() as $accent) {
        foreach ([$accent, '#93c5fd'] as $hover) {
            $button = AccentColours::button($accent, $hover);
            expect(AccentColours::ratio($button['hover'], $button['fill']))
                ->toBeGreaterThanOrEqual(AccentColours::MIN_HOVER_SHIFT - 0.02, "{$accent} / {$hover}");
        }
    }
});

test('no store rule fills a surface with the accent and keeps a hardcoded white label', function () {
    $offenders = [];
    foreach (storeRules() as $name => $body) {
        $filled = preg_match('/background(?:-color)?:\s*var\(--theme-color-accent(?:-fill)?(?:-hover)?\)/', $body) === 1;
        $white = preg_match('/(?<![-\w])color:\s*(?:#fff\b|#ffffff|white)/i', $body) === 1;
        if ($filled && $white) {
            $offenders[] = $name;
        }
    }

    expect($offenders)->toBe([]);
});

test('a rule with on-accent text fills with the derived fill token, not the raw accent', function () {
    $offenders = [];
    $withOnAccent = 0;
    foreach (storeRules() as $name => $body) {
        if (preg_match('/(?<![-\w])color:\s*var\(--theme-color-on-accent\)/', $body) !== 1) {
            continue;
        }
        $withOnAccent++;
        if (preg_match('/background(?:-color)?:\s*var\(--theme-color-accent(?:-hover)?\)/', $body) === 1) {
            $offenders[] = $name;
        }
    }

    expect($offenders)->toBe([])
        ->and($withOnAccent)->toBeGreaterThan(8);

    $forms = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_forms.css'));
    expect($forms)
        ->toMatch('/\.store-btn--primary \{[^}]*background: var\(--theme-color-accent-fill\);[^}]*color: var\(--theme-color-on-accent\);/s')
        ->toContain('background: var(--theme-color-accent-fill-hover);');

    $tokens = (string) file_get_contents(base_path('themes/default/resources/css/settings/_tokens.css'));
    expect($tokens)
        ->toContain('--theme-color-on-accent: var(--theme-custom-light-on-accent, #ffffff);')
        ->toContain('--theme-color-on-accent: var(--theme-custom-dark-on-accent, #ffffff);')
        ->toContain('--theme-color-accent-fill: var(--theme-custom-dark-accent-fill, #1676dc);');
});

test('the storefront and the error layout print fill and on-accent colours per mode for a merchant accent', function () {
    $config = app(ThemeManager::class)->config();
    $config->set('colors.accent', '#fde047');
    $config->set('colors.accent_hover', '#eab308');
    $config->set('colors.dark_accent', '#1e3a8a');
    $config->set('colors.dark_accent_hover', '#1e40af');

    $this->get('/')
        ->assertOk()
        ->assertSee('--theme-custom-light-accent-fill: #fde047', false)
        ->assertSee('--theme-custom-light-on-accent: #0b1220', false)
        ->assertSee('--theme-custom-dark-accent-fill: #1e3a8a', false)
        ->assertSee('--theme-custom-dark-on-accent: #ffffff', false);

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('--theme-custom-light-on-accent: #0b1220', false)
        ->assertSee('--theme-custom-dark-on-accent: #ffffff', false);
});

test('every theme layout prints the accent fill tokens for both modes', function () {
    foreach (['storefront', 'checkout', 'error'] as $layout) {
        $source = (string) file_get_contents(base_path("themes/default/views/layouts/{$layout}.blade.php"));

        expect(substr_count($source, 'theme::partials.accent-fill-tokens'))->toBe(2, $layout);
    }
});
