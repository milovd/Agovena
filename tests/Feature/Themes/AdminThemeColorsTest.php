<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemeManager;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('the admin keeps the shipped theme colours until the merchant changes one', function (): void {
    $staff = $this->createStaff([], ['dashboard.view']);

    $html = $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('id="ag-admin-theme-colors"')
        ->and(app(ThemeManager::class)->config()->customizedColors())->toBe(['light' => [], 'dark' => []]);
});

test('colours changed in the customizer reach the admin chrome, with readable text on the accent', function (): void {
    $staff = $this->createStaff([], ['dashboard.view']);
    $config = app(ThemeManager::class)->config();
    $config->setMany(['colors.accent' => '#B91C1C', 'colors.dark_accent' => '#FBBF24', 'colors.background' => '#fff7ed']);

    $colors = app(ThemeManager::class)->config()->customizedColors();
    expect($colors['light'])->toBe(['accent' => '#b91c1c', 'background' => '#fff7ed', 'accent_foreground' => '#ffffff'])
        ->and($colors['dark'])->toBe(['accent' => '#fbbf24', 'accent_foreground' => '#0b1220']);

    $html = $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()->getContent();
    expect($html)->toContain('id="ag-admin-theme-colors"')
        ->toContain('--theme-custom-light-accent: #b91c1c;')
        ->toContain('--theme-custom-light-accent-foreground: #ffffff;')
        ->toContain('--theme-custom-light-background: #fff7ed;')
        ->toContain('--theme-custom-dark-accent: #fbbf24;')
        ->toContain('--theme-custom-dark-accent-foreground: #0b1220;')
        ->not->toContain('--theme-custom-light-surface');
});

test('readable text on a colour follows its luminance', function (): void {
    expect(ThemeConfig::readableOn('#ffffff'))->toBe('#0b1220')
        ->and(ThemeConfig::readableOn('#155eef'))->toBe('#ffffff')
        ->and(ThemeConfig::readableOn('#fbbf24'))->toBe('#0b1220');
});
