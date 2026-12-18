<?php

declare(strict_types=1);

use App\Agovena\Theme\AccentColours;
use App\Agovena\Theme\ThemeManager;

/**
 * The accent and the status colours as text (links, outline buttons, eyebrows, order status, badges) must
 * read at WCAG AA (4.5:1) in both colour modes. Surfaces keep the real brand colour; text uses a derived
 * token per mode. Status colours are fixed tokens, guarded here against the surfaces they sit on.
 */

/** @return list<string> */
function textAccents(): array
{
    $accents = [];
    foreach ([0, 60, 120, 180, 255] as $r) {
        foreach ([0, 60, 120, 180, 255] as $g) {
            foreach ([0, 60, 120, 180, 255] as $b) {
                $accents[] = sprintf('#%02x%02x%02x', $r, $g, $b);
            }
        }
    }

    return [...$accents, '#155eef', '#60a5fa', '#fde047', '#facc15', '#3b82f6', '#22c55e', '#ef4444', '#f97316', '#777777', '#797979', '#7e22ce', '#0f766e'];
}

/** @return array<string, string> custom property => hex, for the light (:root) or the dark block of the token file */
function statusTokens(bool $dark): array
{
    $css = (string) file_get_contents(base_path('themes/default/resources/css/settings/_tokens.css'));
    $block = $dark ? substr($css, (int) strpos($css, '[data-theme="dark"] {')) : substr($css, 0, (int) strpos($css, '[data-theme="dark"] {'));
    preg_match_all('/(--theme-color-[a-z-]+):\s*(#[0-9a-f]{6});/i', $block, $m, PREG_SET_ORDER);

    $tokens = [];
    foreach ($m as $pair) {
        $tokens[$pair[1]] = strtolower($pair[2]);
    }

    return $tokens;
}

/** @return array<string, string> "file | selector" => declaration block of the storefront stylesheets */
function storeTextRules(): array
{
    $rules = [];
    $files = [...(glob(base_path('themes/default/resources/css/components/store/*.css')) ?: []), base_path('themes/default/resources/css/generic/_reset.css')];
    foreach ($files as $file) {
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) file_get_contents($file), $m, PREG_SET_ORDER);
        foreach ($m as $rule) {
            $rules[basename($file).' | '.trim($rule[1])] = $rule[2];
        }
    }

    return $rules;
}

test('the accent as text reads at 4.5:1 on the surface, the page and the tints over them, for any brand colour', function () {
    foreach ([false, true] as $dark) {
        $surface = $dark ? '#111827' : '#ffffff';
        $page = $dark ? '#0b1220' : '#f3f7fe';
        foreach (textAccents() as $accent) {
            foreach ([$accent, '#1249c7', '#93c5fd', '#000000', '#ffffff'] as $hover) {
                $also = $dark ? ['#1f2937'] : [];
                $text = AccentColours::text($hover, $surface, $page, $dark, $also);
                $mode = $dark ? 'dark' : 'light';
                $backdrops = [$surface, $page, ...$also, AccentColours::mix($hover, $surface, $dark ? 0.16 : 0.10), AccentColours::mix($hover, $page, $dark ? 0.16 : 0.08)];

                foreach ($backdrops as $backdrop) {
                    expect(AccentColours::ratio($text, $backdrop))
                        ->toBeGreaterThanOrEqual(AccentColours::MIN_TEXT_RATIO, "{$hover} as {$mode} text ({$text}) on {$backdrop}");
                }
            }
        }
    }
});

test('the accent text only moves as far as it has to', function () {
    // Already readable: unchanged.
    expect(AccentColours::text('#60a5fa', '#111827', '#0b1220', true, ['#1f2937']))->toBe('#60a5fa')
        ->and(AccentColours::text('#fde047', '#111827', '#0b1220', true))->toBe('#fde047')
        ->and(AccentColours::text('#1249c7', '#ffffff', '#f3f7fe', false))->toBe('#1249c7');

    // The shipped light accent is within a hair of itself.
    $default = AccentColours::text('#155eef', '#ffffff', AccentColours::mix('#155eef', '#ffffff', 0.05), false);
    expect(AccentColours::ratio($default, '#155eef'))->toBeLessThan(1.05);

    // A pale accent turns dark in light mode and keeps its hue direction (never flips to white or black outright).
    $yellow = AccentColours::text('#fde047', '#ffffff', '#fffdf0', false);
    expect($yellow)->not->toBe('#fde047')
        ->and(AccentColours::ratio($yellow, '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        ->and($yellow)->not->toBe('#000000');

    // A dark brand colour lightens in dark mode.
    $navy = AccentColours::text('#1e3a8a', '#111827', '#0b1220', true);
    expect(AccentColours::ratio($navy, '#111827'))->toBeGreaterThanOrEqual(4.5);
});

test('status colours as text read at 4.5:1 on every surface they sit on, in both modes', function () {
    // The plain colours are what badges and notices tint their background with.
    $plain = ['success' => '#059669', 'warning' => '#d97706', 'danger' => '#dc2626', 'info' => '#0284c7'];

    foreach ([false, true] as $dark) {
        $tokens = statusTokens($dark);
        $mode = $dark ? 'dark' : 'light';
        // Surface, page and muted surface of the default Theme in this mode.
        $surfaces = $dark ? ['#111827', '#0b1220', '#1f2937'] : ['#ffffff', '#f3f7fe', '#ecf2fe'];

        foreach ($plain as $status => $fill) {
            $key = "--theme-color-{$status}-text";
            expect($tokens)->toHaveKey($key);

            foreach ($surfaces as $surface) {
                foreach ([$surface, AccentColours::mix($fill, $surface, 0.14)] as $backdrop) {
                    expect(AccentColours::ratio($tokens[$key], $backdrop))
                        ->toBeGreaterThanOrEqual(AccentColours::MIN_TEXT_RATIO, "{$key} ({$tokens[$key]}) {$mode} on {$backdrop}");
                }
            }
        }
    }
});

test('no storefront rule sets text with the raw accent or a raw status colour', function () {
    $offenders = [];
    $withText = 0;
    foreach (storeTextRules() as $name => $body) {
        if (preg_match('/(?<![-\w])color:\s*var\(--theme-color-(?:accent|accent-hover|success|warning|danger)\b(?!-)/', $body) === 1) {
            $offenders[] = $name;
        }
        if (preg_match('/(?<![-\w])color:\s*var\(--theme-color-accent-text/', $body) === 1) {
            $withText++;
        }
    }

    expect($offenders)->toBe([])
        ->and($withText)->toBeGreaterThan(40);
});

test('account badges take their text colour from the status tokens, not a fixed hex', function () {
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_account-overview.css'));

    foreach (['success', 'info', 'warning', 'danger'] as $status) {
        expect($css)->toMatch('/\.store-account \.ag-badge--'.$status.' \{[^}]*color: var\(--theme-color-'.$status.'-text\);/s');
    }
});

test('the layouts print the accent text per mode, readable for a merchant accent', function () {
    $config = app(ThemeManager::class)->config();
    $config->set('colors.accent', '#fde047');
    $config->set('colors.accent_hover', '#eab308');
    $config->set('colors.dark_accent', '#1e3a8a');
    $config->set('colors.dark_accent_hover', '#1e40af');

    foreach (['/', '/this-page-does-not-exist'] as $path) {
        $html = (string) $this->get($path)->getContent();

        expect(preg_match('/--theme-custom-light-accent-text: (#[0-9a-f]{6});/', $html, $light))->toBe(1)
            ->and(preg_match('/--theme-custom-dark-accent-text: (#[0-9a-f]{6});/', $html, $dark))->toBe(1)
            ->and($html)->toContain('--theme-custom-light-accent-text-hover:')
            ->and($html)->toContain('--theme-custom-dark-accent-text-hover:')
            ->and($light[1])->not->toBe('#fde047')
            ->and(AccentColours::ratio($light[1], '#ffffff'))->toBeGreaterThanOrEqual(4.5)
            ->and($dark[1])->not->toBe('#1e3a8a')
            ->and(AccentColours::ratio($dark[1], '#111827'))->toBeGreaterThanOrEqual(4.5);
    }
});

test('the token file reads the derived accent text with a fallback to the accent', function () {
    $tokens = (string) file_get_contents(base_path('themes/default/resources/css/settings/_tokens.css'));

    expect($tokens)
        ->toContain('--theme-color-accent-text: var(--theme-custom-light-accent-text, var(--theme-color-accent));')
        ->toContain('--theme-color-accent-text: var(--theme-custom-dark-accent-text, var(--theme-color-accent));')
        ->toContain('--theme-color-accent-text-hover: var(--theme-custom-light-accent-text-hover, var(--theme-color-accent-hover));')
        ->toContain('--theme-color-accent-text-hover: var(--theme-custom-dark-accent-text-hover, var(--theme-color-accent-hover));');
});

test('every theme layout prints the accent text tokens through the shared partial', function () {
    $partial = (string) file_get_contents(base_path('themes/default/views/partials/accent-fill-tokens.blade.php'));
    expect($partial)->toContain('accent-text:')->toContain('accent-text-hover:');

    foreach (['storefront', 'checkout', 'error'] as $layout) {
        $source = (string) file_get_contents(base_path("themes/default/views/layouts/{$layout}.blade.php"));

        $page = $layout === 'error' ? '$background' : '$bg';

        expect($source)->toContain("'surface' => \$surface, 'background' => {$page}")
            ->toContain("'surface' => \$darkSurface, 'background' => \$darkBackground");
    }
});

test('the muted labels on the account welcome card read in every shipped look', function () {
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_account-overview.css'));
    foreach (['kicker', 'customer-no'] as $label) {
        expect($css)->toMatch('/\.store-account-dashboard__'.$label.' \{[^}]*color: color-mix\(in srgb, var\(--theme-color-text-muted\) 70%, var\(--theme-color-text\)\);/s');
    }
    expect($css)->toContain('background: color-mix(in srgb, var(--theme-color-accent) 14%, var(--theme-color-surface));');

    $schema = require base_path('themes/default/settings.schema.php');
    foreach ($schema->looks() as $look) {
        $c = $look['colors'];
        foreach ([['colors.accent', 'colors.surface', 'colors.text_muted', 'colors.text'], ['colors.dark_accent', 'colors.dark_surface', 'colors.dark_text_muted', 'colors.dark_text']] as [$accent, $surface, $muted, $text]) {
            $card = AccentColours::mix($c[$accent], $c[$surface], 0.14);
            $label = AccentColours::mix($c[$muted], $c[$text], 0.7);

            expect(AccentColours::ratio($label, $card))->toBeGreaterThanOrEqual(4.5, "{$look['key']} {$muted}");
        }
    }
});
