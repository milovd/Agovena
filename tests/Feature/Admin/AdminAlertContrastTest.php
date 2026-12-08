<?php

declare(strict_types=1);

use Tests\Support\AdminColours;

test('alert text reads at 4.5:1 or better on its tint in both colour modes, over the page and over a card', function (string $kind): void {
    $css = (string) file_get_contents(resource_path('css/admin/components/_alert.css'));

    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        $rule = AdminColours::ruleBody($css, '.ag-alert--'.$kind);
        $tint = AdminColours::resolve(AdminColours::declaration($rule, 'background'), $tokens);
        $textRules = [
            'alert' => AdminColours::declaration($rule, 'color'),
            'alert text' => AdminColours::declaration(AdminColours::ruleBody($css, '.ag-alert__text'), 'color'),
        ];

        foreach (['--ag-color-bg', '--ag-color-surface'] as $surface) {
            $background = AdminColours::composite($tint, AdminColours::resolve($tokens[$surface], $tokens));

            foreach ($textRules as $name => $colour) {
                expect(AdminColours::contrast(AdminColours::resolve($colour, $tokens), $background))
                    ->toBeGreaterThanOrEqual(4.5, "{$kind} {$name} in {$mode} mode over {$surface}");
            }
        }
    }
})->with(['success', 'danger', 'warning']);
