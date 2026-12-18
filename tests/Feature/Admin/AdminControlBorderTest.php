<?php

declare(strict_types=1);

use Tests\Support\AdminColours;

test('control borders have their own token that reaches 3:1 against the surface in both colour modes', function (): void {
    $core = (string) file_get_contents(resource_path('css/admin/settings/_tokens.css'));

    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        expect($tokens)->toHaveKey('--ag-color-control-border');

        $ratio = AdminColours::contrast(AdminColours::resolve($tokens['--ag-color-control-border'], $tokens), AdminColours::resolve($tokens['--ag-color-surface'], $tokens));

        expect($ratio)->toBeGreaterThanOrEqual(3.0, "control border in {$mode} mode")
            // Text fields keep their quiet border: the stronger token is for checkboxes and radios.
            ->and(AdminColours::contrast(AdminColours::resolve($tokens['--ag-color-input'], $tokens), AdminColours::resolve($tokens['--ag-color-surface'], $tokens)))->toBeLessThan($ratio);
    }

    expect($core)->toContain('--ag-color-control-border:');
});

test('the control border reaches 3:1 on every muted surface of the page in both colour modes', function (): void {
    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        $border = AdminColours::resolve($tokens['--ag-color-control-border'], $tokens);

        foreach (['--ag-color-bg', '--ag-color-surface', '--ag-color-surface-muted', '--ag-color-tabs-track-page'] as $surface) {
            expect(AdminColours::contrast($border, AdminColours::resolve($tokens[$surface], $tokens)))
                ->toBeGreaterThanOrEqual(3.0, "control border over {$surface} in {$mode} mode");
        }
    }
});

test('the light muted surfaces follow the Admin accent like the storefront family', function (): void {
    $light = AdminColours::modeTokens()['light'];

    expect($light['--ag-color-surface-muted'])->toContain('var(--ag-color-primary)')
        ->and($light['--ag-color-tabs-track-page'])->toContain('var(--ag-color-primary)')
        ->and($light['--ag-color-sidebar-hover'])->toContain('var(--ag-color-primary)');
});

test('checkboxes and radios draw their empty box with the control border token', function (): void {
    $controls = (string) file_get_contents(resource_path('css/admin/components/_controls.css'));
    $table = (string) file_get_contents(resource_path('css/admin/components/_table.css'));
    $tokens = (string) file_get_contents(resource_path('css/admin/screens/_api-tokens.css'));

    $plain = AdminColours::ruleBody($controls, '.admin-shell :is(input[type="checkbox"], input[type="radio"]):not([class*="__input"])');

    expect(AdminColours::declaration($plain, 'border'))->toBe('1px solid var(--ag-color-control-border)')
        ->and(AdminColours::declaration(AdminColours::ruleBody($controls, '.ag-checkbox__box'), 'border'))->toBe('1px solid var(--ag-color-control-border)')
        ->and(AdminColours::declaration(AdminColours::ruleBody($table, '.ag-bulk-selection__select'), 'border'))->toBe('1px solid var(--ag-color-control-border)')
        ->and(AdminColours::declaration(AdminColours::ruleBody($tokens, '.ag-access-check__box'), 'border'))->toBe('1px solid var(--ag-color-control-border)');
});
