<?php

declare(strict_types=1);

use App\Agovena\Installation\InstallationState;
use App\Agovena\Installation\InstallPresetModules;
use App\Agovena\Modules\ModuleManager;
use App\Livewire\Installer\Wizard;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function (): void {
    app(InstallationState::class)->reset();
});

test('preset Modules that are already on the server are not downloaded again', function () {
    expect(app(InstallPresetModules::class)->handle(['physical', 'downloadable']))->toBe([]);
});

test('the web installer names a preset Module it cannot download and stays open', function () {
    $modules = app(ModuleManager::class);
    $empty = storage_path('framework/testing/no-optional-packages-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($empty);
    $previous = config('agovena.packages.optional_packages_path');

    try {
        config([
            'agovena.packages.optional_packages_path' => $empty,
            'agovena.packages.monorepo.repository' => 'https://example.invalid/optional-packages',
        ]);
        $modules->refresh();
        if ($modules->manifest('downloads') !== null) {
            $this->markTestSkipped('storage/app/packages already holds the downloads Module');
        }

        Livewire::test(Wizard::class)
            ->call('next')
            ->set('ownerName', 'Offline Owner')
            ->set('ownerEmail', 'offline-owner@example.com')
            ->set('ownerPassword', 'Secret-Pass-123')
            ->set('ownerPasswordConfirmation', 'Secret-Pass-123')
            ->call('next')
            ->set('siteName', 'Offline Shop')
            ->call('next')
            ->set('presetIds', ['downloadable'])
            ->call('next')
            ->call('next')
            ->call('skipBranding')
            ->call('install')
            ->assertSet('step', 'theme')
            ->assertSee('The downloads Module for what you sell could not be downloaded', false);

        expect(app(InstallationState::class)->installed())->toBeFalse();
    } finally {
        config(['agovena.packages.optional_packages_path' => $previous]);
        $modules->refresh();
        File::deleteDirectory($empty);
    }
});
