<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Agovena\Settings\SettingsRepository;

/**
 * Store presets for the demo, so Admin shows every selling intent the dataset covers.
 */
final class DemoStoreSetupSeeder
{
    /** @var list<string> */
    public const PRESETS = [
        'physical',
        'digital',
        'downloadable',
        'hosting',
        'events',
    ];

    public function seed(): void
    {
        $settings = app(SettingsRepository::class);
        $settings->set('store', 'presets', self::PRESETS);
        $settings->set('store', 'custom_modules', []);
    }
}
