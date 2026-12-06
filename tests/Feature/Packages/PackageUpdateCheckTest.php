<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Packages\PackageUpdateChecker;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use App\Livewire\Admin\Modules\Index as ModulesIndex;
use App\Livewire\Admin\System\Updates as SystemUpdates;
use App\Models\AgovenaPackage;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    if (isset($this->updateCheckSource)) {
        File::deleteDirectory($this->updateCheckSource);
    }
});

/**
 * A writable copy of a package fixture so a test can publish a newer version of it.
 */
function updateCheckFixture(string $fixture, string $version = '1.0.0'): string
{
    $name = basename($fixture);
    $path = storage_path('framework/testing/update-check-'.bin2hex(random_bytes(4)).'/'.$name);
    File::copyDirectory(base_path('tests/fixtures/packages/'.$fixture), $path);
    setUpdateCheckVersion($path, $version);
    test()->updateCheckSource = dirname($path);
    config(['agovena.packages.extra_path_prefixes' => [dirname($path)]]);

    return $path;
}

function setUpdateCheckVersion(string $path, string $version): void
{
    $file = is_file($path.'/module.json') ? $path.'/module.json' : $path.'/extension.json';
    $manifest = json_decode((string) File::get($file), true);
    $manifest['version'] = $version;
    File::put($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function installUpdateCheckFixture(string $path, PackageKind $kind): AgovenaPackage
{
    return app(PackageInstaller::class)->install(new PackageSource(
        kind: $kind,
        sourceType: PackageSourceType::Path,
        locator: $path,
    ));
}

function confirmUpdateCheckPassword(User $user): void
{
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $user->getAuthIdentifier(),
    ]);
}

test('checking for updates on the Modules screen finds a newer version and shows the badge and count', function () {
    $source = updateCheckFixture('modules/sample');
    installUpdateCheckFixture($source, PackageKind::Module);
    app(ModuleManager::class)->enable('sample');
    setUpdateCheckVersion($source, '1.2.0');

    $screen = Livewire::actingAs($this->createStaff())
        ->test(ModulesIndex::class)
        ->set('customModuleIds', ['sample'])
        ->assertSee(__('admin.packages.updates.never_checked'))
        ->assertDontSee(__('admin.packages.updates.badge', ['version' => '1.2.0']));

    $screen->call('checkForUpdates')
        ->assertSee(trans_choice('admin.packages.updates.check_found', 1, ['count' => 1]))
        ->assertSee(__('admin.packages.updates.badge', ['version' => '1.2.0']))
        ->assertSee(trans_choice('admin.packages.updates.count', 1, ['count' => 1]))
        ->assertSee(__('admin.packages.updates.update_to', ['version' => '1.2.0']))
        ->assertDontSee(__('admin.packages.updates.never_checked'));

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('available_version'))->toBe('1.2.0')
        ->and(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0')
        ->and(app(PackageUpdateChecker::class)->lastCheck(PackageKind::Module))->not->toBeNull();
});

test('checking for updates reports up to date when nothing newer is published', function () {
    installUpdateCheckFixture(updateCheckFixture('modules/sample'), PackageKind::Module);

    Livewire::actingAs($this->createStaff())
        ->test(ModulesIndex::class)
        ->call('checkForUpdates')
        ->assertSee(__('admin.packages.updates.check_current'))
        ->assertSee(__('admin.packages.updates.none'));
});

test('the Extensions screen shows the update badge only when the available version is newer', function () {
    installUpdateCheckFixture(updateCheckFixture('extensions/sample-gateway'), PackageKind::Extension);

    AgovenaPackage::query()->where('agovena_id', 'sample-gateway')->update(['available_version' => '0.9.0']);
    Livewire::actingAs($this->createStaff())
        ->test(ExtensionsIndex::class)
        ->assertDontSee(__('admin.packages.updates.badge', ['version' => '0.9.0']))
        ->assertDontSeeHtml("updatePackage('sample-gateway')");

    AgovenaPackage::query()->where('agovena_id', 'sample-gateway')->update(['available_version' => '1.4.0']);
    Livewire::actingAs($this->createStaff())
        ->test(ExtensionsIndex::class)
        ->assertSee(__('admin.packages.updates.badge', ['version' => '1.4.0']))
        ->assertSee(trans_choice('admin.packages.updates.count', 1, ['count' => 1]))
        ->assertSeeHtml("wire:click=\"updatePackage('sample-gateway')\"")
        ->assertSeeHtml('wire:confirm="'.e(__('admin.packages.updates.confirm', ['package' => 'Sample Gateway', 'version' => '1.4.0'])).'"');
});

test('the update action asks for the password and then runs the package installer update', function () {
    $source = updateCheckFixture('modules/sample');
    installUpdateCheckFixture($source, PackageKind::Module);
    app(ModuleManager::class)->enable('sample');
    setUpdateCheckVersion($source, '1.0.1');
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.0.1']);

    $screen = Livewire::actingAs($this->createStaff())
        ->test(ModulesIndex::class)
        ->call('updatePackage', 'sample')
        ->assertSet('showingPasswordConfirmation', true);

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0');

    $screen->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__('admin.packages.flash.updated_to', ['package' => 'sample', 'version' => '1.0.1']));

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.1')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue();
});

test('a failing update keeps the installed version and shows a clear error', function () {
    $source = updateCheckFixture('modules/sample');
    installUpdateCheckFixture($source, PackageKind::Module);
    app(ModuleManager::class)->enable('sample');
    File::ensureDirectoryExists($source.'/database/migrations');
    File::copy(
        base_path('tests/fixtures/packages/modules/broken-migrate/database/migrations/2026_08_14_999999_broken_migrate_fails.php'),
        $source.'/database/migrations/2026_12_06_000000_sample_update_fails.php',
    );
    setUpdateCheckVersion($source, '1.0.1');
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.0.1']);

    $staff = $this->createStaff();
    confirmUpdateCheckPassword($staff);

    Livewire::actingAs($staff)
        ->test(ModulesIndex::class)
        ->call('updatePackage', 'sample')
        ->assertSee(__('admin.packages.flash.update_failed', ['package' => 'sample']));

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue();
});

test('an unreachable package source is reported and keeps the last known version', function () {
    installUpdateCheckFixture(updateCheckFixture('extensions/sample-gateway'), PackageKind::Extension);
    AgovenaPackage::query()->where('agovena_id', 'sample-gateway')->update([
        'source_type' => PackageSourceType::Monorepo,
        'composer_name' => 'not-in-the-monorepo-map',
        'available_version' => '1.0.0',
    ]);

    Livewire::actingAs($this->createStaff())
        ->test(ExtensionsIndex::class)
        ->call('checkForUpdates')
        ->assertSee(__('admin.packages.updates.check_unreachable'))
        ->assertSee(trans_choice('admin.packages.updates.last_failed', 1, ['count' => 1]));

    expect(AgovenaPackage::query()->where('agovena_id', 'sample-gateway')->value('available_version'))->toBe('1.0.0');
});

test('staff without manage permission cannot check for or apply updates', function () {
    installUpdateCheckFixture(updateCheckFixture('modules/sample'), PackageKind::Module);
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.0.1']);

    Livewire::actingAs($this->createStaff(permissions: ['modules.view']))
        ->test(ModulesIndex::class)
        ->assertDontSeeHtml('wire:click="checkForUpdates"')
        ->call('checkForUpdates')
        ->assertForbidden();

    Livewire::actingAs($this->createStaff(permissions: ['extensions.view']))
        ->test(ExtensionsIndex::class)
        ->assertDontSeeHtml('wire:click="checkForUpdates"')
        ->call('checkForUpdates')
        ->assertForbidden();

    Livewire::actingAs($this->createStaff(permissions: ['modules.view']))
        ->test(ModulesIndex::class)
        ->call('updatePackage', 'sample')
        ->assertForbidden();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0');
});

test('the System Updates page lists the target version without contacting package sources', function () {
    installUpdateCheckFixture(updateCheckFixture('modules/sample'), PackageKind::Module);
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.3.0']);

    Livewire::actingAs($this->createStaff())
        ->test(SystemUpdates::class)
        ->assertSee(__('admin.updates.package_update', ['name' => 'Sample', 'from' => '1.0.0', 'to' => '1.3.0']))
        ->assertSee(__('admin.packages.updates.never_checked'));

    // The page renders last known data only, so the stored version is not overwritten.
    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('available_version'))->toBe('1.3.0');
});

test('agovena:check-package-updates refreshes available versions from the package source', function () {
    $source = updateCheckFixture('modules/sample');
    installUpdateCheckFixture($source, PackageKind::Module);
    setUpdateCheckVersion($source, '1.1.0');

    $this->artisan('agovena:check-package-updates')
        ->expectsOutputToContain('Update available: sample 1.1.0.')
        ->assertSuccessful();

    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->value('available_version'))->toBe('1.1.0');
});
