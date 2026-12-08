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
