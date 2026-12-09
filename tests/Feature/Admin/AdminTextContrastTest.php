<?php

declare(strict_types=1);

use Tests\Support\AdminColours;

// Found by the Admin browser accessibility specs (axe, WCAG 2.1 AA): secondary text, status badges and
// breadcrumb links were below 4.5:1 in light mode. These tests pin the shipped colours.

test('muted text reads at 4.5:1 on the page, a card, the muted surface and the tabs track in both colour modes', function (): void {
    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        $muted = AdminColours::resolve($tokens['--ag-color-text-muted'], $tokens);

        foreach (['--ag-color-bg', '--ag-color-surface', '--ag-color-surface-muted', '--ag-color-tabs-track-page'] as $surface) {
            expect(AdminColours::contrast($muted, AdminColours::resolve($tokens[$surface], $tokens)))
                ->toBeGreaterThanOrEqual(4.5, "muted text in {$mode} mode over {$surface}");
        }
    }
});

test('status badge text reads at 4.5:1 on its tint over a card and over the muted surface in both colour modes', function (string $kind): void {
    $css = (string) file_get_contents(resource_path('css/admin/components/_badge.css'));

    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        $rule = AdminColours::ruleBody($css, '.ag-badge--'.$kind);
        $tint = AdminColours::resolve(AdminColours::declaration($rule, 'background'), $tokens);
        $text = AdminColours::resolve(AdminColours::declaration($rule, 'color'), $tokens);

        foreach (['--ag-color-surface', '--ag-color-surface-muted'] as $surface) {
            $background = AdminColours::composite($tint, AdminColours::resolve($tokens[$surface], $tokens));

            expect(AdminColours::contrast($text, $background))
                ->toBeGreaterThanOrEqual(4.5, "{$kind} badge in {$mode} mode over {$surface}");
        }
    }
})->with(['success', 'info', 'warning', 'danger', 'muted']);

test('breadcrumb links read at 4.5:1 on the page background in both colour modes', function (): void {
    $css = (string) file_get_contents(base_path('themes/default/resources/css/admin/_breadcrumbs.css'));
    $link = AdminColours::declaration(AdminColours::ruleBody($css, '.admin-breadcrumbs__link'), 'color');

    foreach (AdminColours::modeTokens() as $mode => $tokens) {
        expect(AdminColours::contrast(AdminColours::resolve($link, $tokens), AdminColours::resolve($tokens['--ag-color-bg'], $tokens)))
            ->toBeGreaterThanOrEqual(4.5, "breadcrumb link in {$mode} mode");
    }
});

test('the Getting started toggle is named by its visible text', function (): void {
    $view = (string) file_get_contents(resource_path('views/livewire/admin/dashboard.blade.php'));

    expect(preg_match('/<button[^>]*class="ag-checklist__toggle"[^>]*>/s', $view, $match))->toBe(1)
        ->and($match[0])->not->toContain('aria-label');
});
