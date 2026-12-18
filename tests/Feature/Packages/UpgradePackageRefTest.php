<?php

declare(strict_types=1);

use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Support\Facades\File;
use Tests\Support\FakeMonorepoCheckout;

uses()->group('packages');

/*
 * DI-01: Core v0.0.1 installed monorepo packages on its default ref `v0.0.1`. Those releases declare
 * "^0.0.1", which Core reads as ">=0.0.1 <0.1.0", so they keep running on later patch releases and
 * stay on their ref. Only when Core really cannot run them (a minimum_versions entry for a broken
 * contract) does agovena:upgrade move them to the new default ref, while a ref the merchant chose
 * stays where it is.
 */

const UPGRADE_REF_REPOSITORY = 'https://github.com/agovena/packages-fixture';

// These scenarios are Core patch releases on the 0.0.x line, whatever version this Core has.
beforeEach(function (): void {
    config(['agovena.version' => '0.0.4']);
});

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    File::deleteDirectory(storage_path('framework/testing/upgrade-ref'));
});

function upgradeRefRelease(string $ref, string $version, ?string $constraint = null): string
{
    $root = storage_path('framework/testing/upgrade-ref/'.$ref);
    File::copyDirectory(base_path('tests/fixtures/packages/monorepo'), $root);
    $file = $root.'/modules/sample/module.json';
    $manifest = json_decode((string) File::get($file), true);
    $manifest['version'] = $version;
    if ($constraint !== null) {
        $manifest['agovena'] = $constraint;
    }
    File::put($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return $root;
}

/**
 * Install the sample Module from the monorepo on $installRef, with the release on that ref
 * declaring $constraint like the v0.0.1 packages did.
 */
function installSampleReleaseOnRef(string $installRef, string $constraint = '^0.0.1'): FakeMonorepoCheckout
{
    config([
        'agovena.packages.monorepo.repository' => UPGRADE_REF_REPOSITORY,
        'agovena.packages.monorepo.packages' => [
            'sample' => ['kind' => 'module', 'path' => 'modules/sample'],
        ],
    ]);

    $fake = new FakeMonorepoCheckout(app(MonorepoPackageMap::class));
    $fake->mapRef(UPGRADE_REF_REPOSITORY, $installRef, upgradeRefRelease('old', '1.0.0', $constraint));
    $fake->mapRef(UPGRADE_REF_REPOSITORY, 'main', upgradeRefRelease('new', '1.1.0'));
    app()->forgetInstance(MonorepoCheckout::class);
    app()->instance(MonorepoCheckout::class, $fake);

    app(PackageInstaller::class)->install(new PackageSource(
        kind: PackageKind::Module,
        sourceType: PackageSourceType::Monorepo,
        locator: '',
        constraint: $installRef,
        composerName: 'sample',
    ));
    app(ModuleManager::class)->enable('sample');

    return $fake;
}

/**
 * Install the sample Module from the monorepo on $installRef and make it unable to run on this Core.
 */
function installSampleOnRef(string $installRef): FakeMonorepoCheckout
{
    $fake = installSampleReleaseOnRef($installRef);

    // A broken contract: the new Core no longer runs the release that is on the old ref.
    config(['agovena.packages.minimum_versions' => ['sample' => '1.1.0']]);

    return $fake;
}

test('agovena:upgrade keeps a v0.0.1 package running on its ref after a Core patch release', function () {
    config(['agovena.version' => '0.0.1']);
    $fake = installSampleReleaseOnRef('v0.0.1', '^0.0.1');

    config([
        'agovena.version' => '0.0.2',
        'agovena.packages.minimum_versions' => [],
        'agovena.packages.monorepo.default_ref' => 'main',
    ]);

    $this->artisan('agovena:upgrade')
        ->doesntExpectOutputToContain('package ref v0.0.1 to main')
        ->doesntExpectOutputToContain('cannot run')
        ->assertSuccessful();

    $package = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    expect($package->version_constraint)->toBe('v0.0.1')
        ->and($package->installed_version)->toBe('1.0.0')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(app(ModuleManager::class)->status('sample')['compatible'])->toBeTrue()
        ->and(collect($fake->resolved)->pluck('ref')->unique()->values()->all())->toBe(['v0.0.1']);
});

test('agovena:upgrade moves a package from a previous Core default ref to the current default ref', function () {
    installSampleOnRef('v0.0.1');
    config(['agovena.packages.monorepo.default_ref' => 'main']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Updated module sample to 1.1.0 (package ref v0.0.1 to main).')
        ->assertSuccessful();

    $package = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    expect($package->installed_version)->toBe('1.1.0')
        ->and($package->version_constraint)->toBe('main')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(app(ModuleManager::class)->status('sample')['compatible'])->toBeTrue();
});

test('agovena:upgrade keeps a package ref the merchant chose and explains how to recover', function () {
    installSampleOnRef('store-pin');
    config(['agovena.packages.monorepo.default_ref' => 'main']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Could not update module sample')
        ->expectsOutputToContain('stays on package ref store-pin')
        ->assertFailed();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('version_constraint'))->toBe('store-pin')
        ->and(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0');
});

test('agovena:upgrade keeps a previous default ref that the store still pins through its configuration', function () {
    installSampleOnRef('v0.0.1');
    config(['agovena.packages.monorepo.default_ref' => 'v0.0.1']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('stays on package ref v0.0.1 because AGOVENA_PACKAGES_MONOREPO_REF selects it')
        ->assertFailed();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('version_constraint'))->toBe('v0.0.1');
});

test('agovena:upgrade leaves a compatible package on a previous Core default ref alone', function () {
    $fake = installSampleOnRef('v0.0.1');
    config([
        'agovena.packages.minimum_versions' => [],
        'agovena.packages.monorepo.default_ref' => 'main',
    ]);

    $this->artisan('agovena:upgrade')->assertSuccessful();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('version_constraint'))->toBe('v0.0.1')
        ->and(collect($fake->resolved)->pluck('ref')->unique()->values()->all())->toBe(['v0.0.1']);
});

test('agovena:upgrade moves a package from the v0.0.2 release ref that the update guide told stores to pin', function () {
    $fake = installSampleOnRef('v0.0.2');
    $fake->mapRef(UPGRADE_REF_REPOSITORY, 'v0.0.3', upgradeRefRelease('next', '1.1.0'));
    config(['agovena.packages.monorepo.default_ref' => 'v0.0.3']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Updated module sample to 1.1.0 (package ref v0.0.2 to v0.0.3).')
        ->assertSuccessful();

    $package = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    expect($package->installed_version)->toBe('1.1.0')
        ->and($package->version_constraint)->toBe('v0.0.3')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(app(ModuleManager::class)->status('sample')['compatible'])->toBeTrue();
});

test('agovena:upgrade moves a package from the v0.0.3 release ref that the update guide told stores to pin', function () {
    $fake = installSampleOnRef('v0.0.3');
    $fake->mapRef(UPGRADE_REF_REPOSITORY, 'v0.0.4', upgradeRefRelease('next', '1.1.0'));
    config(['agovena.packages.monorepo.default_ref' => 'v0.0.4']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Updated module sample to 1.1.0 (package ref v0.0.3 to v0.0.4).')
        ->assertSuccessful();

    $package = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    expect($package->installed_version)->toBe('1.1.0')
        ->and($package->version_constraint)->toBe('v0.0.4')
        ->and(app(ModuleManager::class)->status('sample')['compatible'])->toBeTrue();
});

test('agovena:upgrade explains a v0.0.2 ref that the store still pins through its configuration', function () {
    installSampleOnRef('v0.0.2');
    config(['agovena.packages.monorepo.default_ref' => 'v0.0.2']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('stays on package ref v0.0.2 because AGOVENA_PACKAGES_MONOREPO_REF selects it')
        ->assertFailed();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('version_constraint'))->toBe('v0.0.2');
});

test('agovena:upgrade moves a package written for Core 0.0.x to the release ref of the minor release', function () {
    // A store on Core 0.0.4 with packages from optional-packages v0.0.4, which declare a 0.0.x range.
    $fake = installSampleReleaseOnRef('v0.0.4', '>=0.0.1 <0.1.0');
    $fake->mapRef(UPGRADE_REF_REPOSITORY, 'v0.1.0', upgradeRefRelease('minor', '1.1.0', '>=0.0.1 <0.2.0'));

    // Core 0.1.0 installs from its own release tag and needs no minimum to move the package.
    config([
        'agovena.version' => '0.1.0',
        'agovena.packages.minimum_versions' => [],
        'agovena.packages.monorepo.default_ref' => 'v0.1.0',
    ]);
    expect(app(ModuleManager::class)->status('sample')['compatible'])->toBeFalse();

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Updated module sample to 1.1.0 (package ref v0.0.4 to v0.1.0).')
        ->assertSuccessful();

    $package = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    expect($package->installed_version)->toBe('1.1.0')
        ->and($package->version_constraint)->toBe('v0.1.0')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(app(ModuleManager::class)->status('sample')['compatible'])->toBeTrue();
});
