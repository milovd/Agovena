<?php

declare(strict_types=1);

/**
 * Chrome paints its own tinted rectangle over an autofilled field. The Default Theme keeps the
 * surface the field sits on, in one place, for light and dark.
 */
test('every storefront field keeps its surface when the browser autofills it', function () {
    $forms = file_get_contents(base_path('themes/default/resources/css/components/store/_forms.css'));

    expect($forms)
        ->toContain('input:-webkit-autofill')
        ->toContain('input:autofill')
        ->toContain('-webkit-text-fill-color: var(--theme-color-text)')
        ->toContain('caret-color: var(--theme-color-text)')
        ->toContain('var(--theme-autofill-bg, var(--theme-color-surface))');
});

test('fields on a surface other than the page name it for the autofill rule', function () {
    $css = static fn (string $file): string => (string) file_get_contents(base_path('themes/default/resources/css/components/store/'.$file));

    expect($css('_domain-search.css'))->toContain('--theme-autofill-bg: var(--theme-color-surface)')
        ->and($css('_header.css'))->toContain('--theme-autofill-bg: var(--theme-color-surface-muted)')
        ->and($css('_header.css'))->not->toContain('-webkit-autofill');
});
