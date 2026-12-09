<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Backups\BackupRunResult;
use App\Agovena\Backups\DatabaseBackupManager;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use App\Livewire\Admin\Modules\Index as ModulesIndex;
use App\Livewire\Admin\Settings\Hub;
use App\Livewire\Admin\System\Backups;
use App\Models\AgovenaPackage;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Package lifecycle, extension settings, Settings Hub saves and backups change what the store runs
 * or holds, so each of them leaves an audit entry naming the staff member. Secret values never do.
 */

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    if (isset($this->auditPackageSource)) {
        File::deleteDirectory($this->auditPackageSource);
    }
});

function auditTrailStaff(): User
{
    $staff = test()->createStaff();
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->getAuthIdentifier(),
    ]);

    return $staff;
}

function auditTrailSampleModule(string $version = '1.0.0'): string
{
    $path = storage_path('framework/testing/audit-'.bin2hex(random_bytes(4)).'/sample');
    File::copyDirectory(base_path('tests/fixtures/packages/modules/sample'), $path);
    auditTrailSampleVersion($path, $version);
    test()->auditPackageSource = dirname($path);
    config(['agovena.packages.extra_path_prefixes' => [dirname($path)]]);

    return $path;
}

function auditTrailSampleVersion(string $path, string $version): void
{
    $manifest = json_decode((string) File::get($path.'/module.json'), true);
    $manifest['version'] = $version;
    File::put($path.'/module.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function auditTrailInstallSample(string $path): AgovenaPackage
{
    return app(PackageInstaller::class)->install(new PackageSource(
        kind: PackageKind::Module,
        sourceType: PackageSourceType::Path,
        locator: $path,
    ));
}

function auditTrailEntry(string $action): AuditLog
{
    return AuditLog::query()->where('action', $action)->latest('id')->firstOrFail();
}

function useAuditFixtureExtensions(): void
{
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['ok' => true])]);
    config(['agovena.packages.extra_extension_paths' => [base_path('tests/fixtures/connection-target-extensions')]]);
    app(ExtensionManager::class)->refresh();
}

test('installing a package records who installed which version', function () {
    $staff = auditTrailStaff();
    $this->actingAs($staff);

    auditTrailInstallSample(auditTrailSampleModule('1.0.0'));

    $entry = auditTrailEntry('package.installed');
    expect($entry->actor_type)->toBe('staff')
        ->and($entry->actor_id)->toBe($staff->id)
        ->and($entry->category)->toBe('admin')
        ->and($entry->properties)->toMatchArray(['package' => 'sample', 'kind' => 'module', 'version' => '1.0.0']);
});

test('updating a package from the Modules screen records the old and new version', function () {
    $source = auditTrailSampleModule('1.0.0');
    auditTrailInstallSample($source);
    auditTrailSampleVersion($source, '1.0.1');
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.0.1']);

    Livewire::actingAs(auditTrailStaff())
        ->test(ModulesIndex::class)
        ->call('updatePackage', 'sample');

    expect(auditTrailEntry('package.updated')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module', 'version' => '1.0.1', 'previous_version' => '1.0.0']);
});

test('uninstalling and purging a package are recorded', function () {
    auditTrailInstallSample(auditTrailSampleModule('1.0.0'));
    $screen = Livewire::actingAs(auditTrailStaff())->test(ModulesIndex::class);

    $screen->call('uninstallPackage', 'sample');
    expect(auditTrailEntry('package.uninstalled')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module', 'version' => '1.0.0']);

    $screen->call('purgePackage', 'sample');
    expect(auditTrailEntry('package.purged')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module']);
});

test('a failed package operation is not recorded as done', function () {
    Livewire::actingAs(auditTrailStaff())
        ->test(ModulesIndex::class)
        ->call('purgePackage', 'does-not-exist');

    expect(AuditLog::query()->where('action', 'package.purged')->exists())->toBeFalse();
});

test('enabling and disabling a Module from the Modules screen is recorded', function () {
    auditTrailInstallSample(auditTrailSampleModule('1.0.0'));
    $screen = Livewire::actingAs(auditTrailStaff())->test(ModulesIndex::class);

    $screen->call('enable', 'sample');
    expect(auditTrailEntry('package.enabled')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module', 'version' => '1.0.0']);

    $screen->call('disable', 'sample');
    expect(auditTrailEntry('package.disabled')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module', 'version' => '1.0.0']);
});

test('a Module enabled through a store preset is recorded with that preset', function () {
    auditTrailInstallSample(auditTrailSampleModule('1.0.0'));

    Livewire::actingAs(auditTrailStaff())
        ->test(ModulesIndex::class)
        ->call('installCustomModule', 'sample');

    expect(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(auditTrailEntry('package.enabled')->properties)
        ->toMatchArray(['package' => 'sample', 'kind' => 'module', 'preset' => 'custom']);
});

test('enabling and disabling an Extension is recorded', function () {
    useAuditFixtureExtensions();
    app(ExtensionManager::class)->install('legacy-connection-fixture');
    $screen = Livewire::actingAs(auditTrailStaff())->test(ExtensionsIndex::class);

    $screen->call('enable', 'legacy-connection-fixture');
    expect(auditTrailEntry('package.enabled')->properties)
        ->toMatchArray(['package' => 'legacy-connection-fixture', 'kind' => 'extension', 'version' => '1.0.0']);

    $screen->call('disable', 'legacy-connection-fixture');
    expect(auditTrailEntry('package.disabled')->properties)
        ->toMatchArray(['package' => 'legacy-connection-fixture', 'kind' => 'extension']);
});

test('installing a bundled Extension from the Extensions screen is recorded', function () {
    useAuditFixtureExtensions();

    Livewire::actingAs(auditTrailStaff())
        ->test(ExtensionsIndex::class)
        ->call('install', 'legacy-connection-fixture');

    expect(auditTrailEntry('package.installed')->properties)
        ->toMatchArray(['package' => 'legacy-connection-fixture', 'kind' => 'extension', 'version' => '1.0.0']);
});

test('saving extension settings records the changed keys but never a secret value', function () {
    useAuditFixtureExtensions();
    installAndEnableExtension('connection-target-fixture');
    $settings = app(ExtensionSettingsRepository::class);
    $settings->set('connection-target-fixture', 'panel_url', 'https://panel.example.test');
    $settings->set('connection-target-fixture', 'api_key', 'stored-key-not-real', secret: true);
    $settings->set('connection-target-fixture', 'display_name', 'Main panel');

    Livewire::actingAs(auditTrailStaff())
        ->test(ExtensionsIndex::class)
        ->call('openSettings', 'connection-target-fixture')
        ->set('settingsForm.display_name', 'Renamed panel')
        ->set('settingsForm.api_key', 'typed-key-not-real')
        ->call('saveSettings')
        ->assertHasNoErrors();

    $entry = auditTrailEntry('extension.settings_updated');
    expect($entry->properties['extension'] ?? null)->toBe('connection-target-fixture')
        ->and($entry->properties['changed'] ?? null)->toEqualCanonicalizing(['display_name', 'api_key'])
        ->and($entry->properties['encrypted'] ?? null)->toBe(['api_key']);

    $row = json_encode($entry->getAttributes());
    expect($row)->not->toContain('typed-key-not-real')
        ->and($row)->not->toContain('stored-key-not-real')
        ->and($row)->not->toContain('Renamed panel');
});

test('saving the Settings Hub records the changed values with the admin source', function () {
    app(SettingsRepository::class)->set('general', 'site_name', 'Old Shop');

    Livewire::actingAs(auditTrailStaff())
        ->test(Hub::class, ['tab' => 'general'])
        ->set('values.site_name', 'Lamp Shop')
        ->call('save')
        ->assertHasNoErrors();

    $entry = auditTrailEntry('settings.updated');
    expect($entry->properties)->toMatchArray(['group' => 'general', 'source' => 'admin'])
        ->and($entry->before)->toBe(['site_name' => 'Old Shop'])
        ->and($entry->after)->toBe(['site_name' => 'Lamp Shop']);
});

test('saving a Settings Hub secret records the key without its value', function () {
    Livewire::actingAs(auditTrailStaff())
        ->test(Hub::class, ['tab' => 'store'])
        ->set('values.google_places_api_key', 'places-secret-123')
        ->call('save')
        ->assertHasNoErrors();

    $entry = auditTrailEntry('settings.updated');
    expect($entry->properties['encrypted'] ?? null)->toBe(['google_places_api_key'])
        ->and(json_encode($entry->getAttributes()))->not->toContain('places-secret-123');
});

test('creating, deleting and failing to restore a backup are recorded', function () {
    Storage::fake('local');
    config()->set('agovena.backups.disk', 'local');
    config()->set('agovena.backups.directory', 'backups');
    Storage::disk('local')->put('backups/database-sqlite-one.enc', 'encrypted-one');
    Storage::disk('local')->put('backups/database-sqlite-two.enc', 'not-a-backup');
    app()->instance(DatabaseBackupManager::class, new class implements DatabaseBackupManager
    {
        public function backupConfiguredDatabase(): BackupRunResult
        {
            return new BackupRunResult(true, 'backups/database-sqlite-new.enc');
        }
    });

    $screen = Livewire::actingAs(auditTrailStaff())->test(Backups::class);

    $screen->call('createBackup');
    expect(auditTrailEntry('backup.created')->properties)->toMatchArray(['backup' => 'database-sqlite-new.enc']);

    $screen->call('deleteBackup', 'backups/database-sqlite-one.enc');
    expect(auditTrailEntry('backup.deleted')->properties)->toMatchArray(['backup' => 'database-sqlite-one.enc']);

    $screen->call('restoreBackup', 'backups/database-sqlite-two.enc');
    $failed = auditTrailEntry('backup.restore_failed');
    expect($failed->outcome)->toBe('failure')
        ->and($failed->properties)->toMatchArray(['backup' => 'database-sqlite-two.enc'])
        ->and($failed->properties['error_code'] ?? null)->toBeString()
        ->and(AuditLog::query()->where('action', 'backup.restored')->exists())->toBeFalse();
});
