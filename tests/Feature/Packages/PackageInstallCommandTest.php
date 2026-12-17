<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Models\AgovenaPackage;
use Illuminate\Support\Facades\File;
use Tests\Support\FakeMonorepoCheckout;

uses()->group('packages');

beforeEach(function (): void {
    config([
        'agovena.packages.monorepo.repository' => 'https://github.com/agovena/packages-fixture',
        'agovena.packages.monorepo.default_ref' => 'main',
        'agovena.packages.monorepo.packages' => [
            'sample' => ['kind' => 'module', 'path' => 'modules/sample'],
            'sample-gateway' => ['kind' => 'extension', 'path' => 'extensions/sample-gateway'],
        ],
    ]);

    $this->fakeMonorepo = new FakeMonorepoCheckout(app(MonorepoPackageMap::class));
    $this->fakeMonorepo->map('https://github.com/agovena/packages-fixture', base_path('tests/fixtures/packages/monorepo'));
    app()->forgetInstance(MonorepoCheckout::class);
    app()->instance(MonorepoCheckout::class, $this->fakeMonorepo);
});

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
});

test('package-install installs and enables a Module and an Extension from the package repository', function () {
    $this->artisan('agovena:package-install', ['packages' => ['sample', 'sample-gateway'], '--enable' => true])
        ->expectsOutputToContain('Package repository ref: main')
        ->expectsOutputToContain('Installed: module sample')
        ->expectsOutputToContain('Installed: extension sample-gateway')
        ->assertSuccessful();

    expect(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(app(ExtensionManager::class)->isEnabled('sample-gateway'))->toBeTrue()
        ->and(AgovenaPackage::query()->where('agovena_id', 'sample')->value('version_constraint'))->toBe('main')
        ->and(collect($this->fakeMonorepo->resolved)->pluck('ref')->unique()->all())->toBe(['main']);
});

test('package-install is safe to run again', function () {
    $this->artisan('agovena:package-install', ['packages' => ['sample']])->assertSuccessful();
    $resolved = count($this->fakeMonorepo->resolved);

    $this->artisan('agovena:package-install', ['packages' => ['sample']])
        ->expectsOutputToContain('Already installed: module sample')
        ->assertSuccessful();

    expect($this->fakeMonorepo->resolved)->toHaveCount($resolved)
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeFalse();
});

test('package-install accepts comma-separated ids', function () {
    $this->artisan('agovena:package-install', ['packages' => ['sample,sample-gateway']])->assertSuccessful();

    expect(app(ModuleManager::class)->isInstalled('sample'))->toBeTrue()
        ->and(app(ExtensionManager::class)->isInstalled('sample-gateway'))->toBeTrue();
});

test('package-install refuses unknown packages and presets before installing anything', function () {
    $this->artisan('agovena:package-install', ['packages' => ['sample', 'not-a-package']])
        ->assertFailed();

    $this->artisan('agovena:package-install', ['--presets' => 'physical,not-a-preset'])
        ->expectsOutputToContain('Unknown store preset: not-a-preset')
        ->assertFailed();

    expect($this->fakeMonorepo->resolved)->toBe([])
        ->and(app(ModuleManager::class)->isInstalled('sample'))->toBeFalse();
});

test('package-install with a preset that needs no Module has nothing to do', function () {
    $this->artisan('agovena:package-install', ['--presets' => 'physical'])
        ->expectsOutputToContain('No packages requested.')
        ->assertSuccessful();
});

test('package-install lists the packages of the repository', function () {
    $this->artisan('agovena:package-install', ['--list' => true])
        ->expectsTable(['Package', 'Kind'], [['sample', 'module'], ['sample-gateway', 'extension']])
        ->assertSuccessful();
});
