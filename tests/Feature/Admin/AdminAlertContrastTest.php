<?php

declare(strict_types=1);

use Tests\Support\AdminColours;

test('admin alerts have no border and no coloured edge and keep their text readable in both colour modes', function (): void {
    $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(resource_path('css/admin/components/_alert.css')));

    expect($css)->not->toMatch('/border(?!-radius)/')
        ->and($css)->not->toContain('box-shadow')
        ->and($css)->not->toContain('outline');

    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        $surface = AdminColours::resolve($tokens['--ag-color-surface'], $tokens);
        $text = AdminColours::resolve($tokens['--ag-color-text'], $tokens);

        foreach (['success', 'danger', 'warning', 'info'] as $tone) {
            $tint = AdminColours::resolve($tokens['--ag-color-'.$tone], $tokens);
            $tint[3] = 0.12; // color-mix(in srgb, tone 12%, surface)
            $background = AdminColours::composite($tint, $surface);
            $icon = AdminColours::resolve($tokens['--ag-color-'.$tone.'-text'], $tokens);

            expect(AdminColours::contrast($text, $background))->toBeGreaterThanOrEqual(4.5, "{$tone} alert text in {$mode} mode")
                ->and(AdminColours::contrast($icon, $background))->toBeGreaterThanOrEqual(4.5, "{$tone} alert icon in {$mode} mode");
        }
    }
});
