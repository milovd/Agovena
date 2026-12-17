<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Packages\PackageSourceValidator;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use App\Livewire\Admin\Modules\Index as ModulesIndex;
use App\Models\AgovenaPackage;
use App\Models\AuditLog;
use Composer\Semver\Comparator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeMonorepoCheckout;

uses(CreatesStaff::class)->group('packages');

/*
 * Moving packages to another ref of the package repository, from the command line
 * (agovena:packages:ref) and from Admin, instead of the tinker route earlier update guides used.
 */

const REF_MOVE_REPOSITORY = 'https://github.com/agovena/packages-fixture';

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    File::deleteDirectory(storage_path('framework/testing/ref-move'));
});

function refMoveRelease(string $label, string $version, ?string $gatewayVersion = null): string
{
    $root = storage_path('framework/testing/ref-move/'.$label);
    File::copyDirectory(base_path('tests/fixtures/packages/monorepo'), $root);
    foreach (['modules/sample/module.json' => $version, 'extensions/sample-gateway/extension.json' => $gatewayVersion ?? $version] as $file => $fileVersion) {
        $manifest = json_decode((string) File::get($root.'/'.$file), true);
        $manifest['version'] = $fileVersion;
        File::put($root.'/'.$file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    return $root;
}

/**
 * The sample Module and gateway Extension installed from v0.0.4, with v0.1.0 as the configured
 * package ref that ships newer releases.
 */
function refMoveStore(): FakeMonorepoCheckout
{
    config([
        'agovena.packages.monorepo.repository' => REF_MOVE_REPOSITORY,
        'agovena.packages.monorepo.packages' => [
            'sample' => ['kind' => 'module', 'path' => 'modules/sample'],
            'sample-gateway' => ['kind' => 'extension', 'path' => 'extensions/sample-gateway'],
        ],
        'agovena.packages.monorepo.default_ref' => 'v0.0.4',
    ]);
    $fake = new FakeMonorepoCheckout(app(MonorepoPackageMap::class));
    $fake->mapRef(REF_MOVE_REPOSITORY, 'v0.0.4', refMoveRelease('v004', '1.0.0'));
    $fake->mapRef(REF_MOVE_REPOSITORY, 'v0.1.0', refMoveRelease('v010', '1.2.0', '1.1.0'));
    app()->forgetInstance(MonorepoCheckout::class);
    app()->instance(MonorepoCheckout::class, $fake);

    foreach (['sample' => PackageKind::Module, 'sample-gateway' => PackageKind::Extension] as $id => $kind) {
        app(PackageInstaller::class)->install(new PackageSource(
            kind: $kind,
            sourceType: PackageSourceType::Monorepo,
            locator: '',
            constraint: 'v0.0.4',
            composerName: $id,
        ));
    }
    app(ModuleManager::class)->enable('sample');
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0']);

    return $fake;
}

function refMoveRow(string $id): AgovenaPackage
{
    return AgovenaPackage::query()->where('agovena_id', $id)->firstOrFail();
}

test('a dry run shows what would move and changes nothing', function () {
    refMoveStore();
    $before = AgovenaPackage::query()->orderBy('id')->get()->map->getAttributes()->all();

    $this->artisan('agovena:packages:ref', ['--all' => true, '--dry-run' => true])
        ->expectsOutputToContain('Package repository ref: v0.1.0 (dry run, nothing changes)')
        ->expectsOutputToContain('Would move extension sample-gateway 1.0.0 (v0.0.4) to 1.1.0 (v0.1.0).')
        ->expectsOutputToContain('Would move module sample 1.0.0 (v0.0.4) to 1.2.0 (v0.1.0).')
        ->assertSuccessful();

    expect(AgovenaPackage::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($before)
        ->and(AuditLog::query()->where('action', 'package.updated')->exists())->toBeFalse();
});

test('agovena:packages:ref moves a named package to the configured ref and records it', function () {
    refMoveStore();

    $this->artisan('agovena:packages:ref', ['packages' => ['sample']])
        ->expectsOutputToContain('Moved module sample 1.0.0 (v0.0.4) to 1.2.0 (v0.1.0, commit ')
        ->assertSuccessful();

    $sample = refMoveRow('sample');
    expect($sample->installed_version)->toBe('1.2.0')
        ->and($sample->version_constraint)->toBe('v0.1.0')
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue()
        ->and(refMoveRow('sample-gateway')->version_constraint)->toBe('v0.0.4')
        ->and(AuditLog::query()->where('action', 'package.updated')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['package' => 'sample', 'previous_version' => '1.0.0', 'version' => '1.2.0', 'previous_ref' => 'v0.0.4', 'ref' => 'v0.1.0']);
});

test('agovena:packages:ref takes another ref with --to and every package with --all', function () {
    refMoveStore();

    $this->artisan('agovena:packages:ref', ['--all' => true, '--to' => 'v0.1.0'])
        ->expectsOutputToContain('Moved extension sample-gateway 1.0.0 (v0.0.4) to 1.1.0 (v0.1.0')
        ->expectsOutputToContain('Moved module sample 1.0.0 (v0.0.4) to 1.2.0 (v0.1.0')
        ->assertSuccessful();

    $this->artisan('agovena:packages:ref', ['--all' => true])
        ->expectsOutputToContain('Every package is already on v0.1.0.')
        ->assertSuccessful();
});

test('a failed move rolls the package back to its previous files and data', function () {
    $fake = refMoveStore();
    $broken = refMoveRelease('broken', '1.3.0');
    File::ensureDirectoryExists($broken.'/modules/sample/database/migrations');
    File::put($broken.'/modules/sample/database/migrations/2026_12_17_000001_sample_breaks.php', '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new RuntimeException("migration failed"); } };');
    $fake->mapRef(REF_MOVE_REPOSITORY, 'broken-release', $broken);
    $before = refMoveRow('sample')->only(['installed_version', 'version_constraint', 'tree_sha256', 'source_commit']);

    $this->artisan('agovena:packages:ref', ['packages' => ['sample'], '--to' => 'broken-release'])
        ->expectsOutputToContain('Could not move module sample:')
        ->expectsOutputToContain('The package keeps its previous files and data.')
        ->assertFailed();

    expect(refMoveRow('sample')->only(['installed_version', 'version_constraint', 'tree_sha256', 'source_commit']))->toBe($before)
        ->and(app(ModuleManager::class)->isEnabled('sample'))->toBeTrue();
});

test('agovena:packages:ref leaves a changed package alone unless told to replace it', function () {
    refMoveStore();
    File::append(refMoveRow('sample')->install_path.'/module.json', "\n");

    $this->artisan('agovena:packages:ref', ['packages' => ['sample'], '--dry-run' => true])
        ->expectsOutputToContain('Would not move module sample 1.0.0 (v0.0.4): its files changed after install. Add --replace-modified to replace them.')
        ->assertFailed();
    $this->artisan('agovena:packages:ref', ['packages' => ['sample']])
        ->expectsOutputToContain('Could not move module sample: The files of module sample no longer match its package lock')
        ->assertFailed();
    expect(refMoveRow('sample')->installed_version)->toBe('1.0.0');

    $this->artisan('agovena:packages:ref', ['packages' => ['sample'], '--replace-modified' => true])
        ->expectsOutputToContain('Moved module sample 1.0.0 (v0.0.4) to 1.2.0 (v0.1.0')
        ->assertSuccessful();
});

test('agovena:packages:ref refuses an unknown package, an invalid ref and a call without packages', function () {
    refMoveStore();

    $this->artisan('agovena:packages:ref', ['packages' => ['nope']])
        ->expectsOutputToContain('Not installed from the package repository: nope.')
        ->assertFailed();
    $this->artisan('agovena:packages:ref', ['packages' => ['sample'], '--to' => 'v0.1.0;rm -rf'])
        ->expectsOutputToContain('Git ref v0.1.0;rm -rf is invalid.')
        ->assertFailed();
    $this->artisan('agovena:packages:ref')
        ->expectsOutputToContain('Name the packages to move, or use --all')
        ->assertFailed();
});

test('agovena:packages:ref warns when the target is a branch', function () {
    $fake = refMoveStore();
    $fake->mapRef(REF_MOVE_REPOSITORY, 'main', refMoveRelease('main', '1.3.0'));

    $this->artisan('agovena:packages:ref', ['packages' => ['sample'], '--to' => 'main'])
        ->expectsOutputToContain('main is a branch: its files can change between two installs.')
        ->assertSuccessful();
});

test('agovena:upgrade moves a package on the former main default that cannot run to the release tag', function () {
    config([
        'agovena.packages.monorepo.repository' => REF_MOVE_REPOSITORY,
        'agovena.packages.monorepo.packages' => ['sample' => ['kind' => 'module', 'path' => 'modules/sample']],
        'agovena.packages.monorepo.default_ref' => 'main',
    ]);
    $fake = new FakeMonorepoCheckout(app(MonorepoPackageMap::class));
    $fake->mapRef(REF_MOVE_REPOSITORY, 'main', refMoveRelease('main', '1.0.0'));
    $fake->mapRef(REF_MOVE_REPOSITORY, 'v0.1.0', refMoveRelease('v010', '1.2.0'));
    app()->forgetInstance(MonorepoCheckout::class);
    app()->instance(MonorepoCheckout::class, $fake);
    app(PackageInstaller::class)->install(new PackageSource(kind: PackageKind::Module, sourceType: PackageSourceType::Monorepo, locator: '', constraint: 'main', composerName: 'sample'));
    app(ModuleManager::class)->enable('sample');
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0', 'agovena.packages.minimum_versions' => ['sample' => '1.2.0']]);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Updated module sample to 1.2.0 (package ref main to v0.1.0).')
        ->assertSuccessful();

    expect(refMoveRow('sample')->version_constraint)->toBe('v0.1.0')
        ->and(MonorepoDefaultRef::PREVIOUS)->toContain('main', 'v0.0.4');
});

test('the Modules screen shows the package ref only when there is something to act on', function () {
    refMoveStore();
    $staff = $this->createStaff();

    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->assertSee(__('admin.packages.ref.title'))
        ->assertSee('1 package is on another ref than v0.1.0.')
        ->assertSee(__('admin.packages.ref.move', ['ref' => 'v0.1.0']))
        ->assertDontSee(__('admin.packages.ref.branch_badge'));

    app(PackageInstaller::class)->update(PackageKind::Module, 'sample', 'v0.1.0');
    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->assertDontSee(__('admin.packages.ref.title'));

    config(['agovena.packages.monorepo.default_ref' => 'main', 'agovena.version' => '0.1.0']);
    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->assertSee(__('admin.packages.ref.branch_badge'))
        ->assertSee('main is a branch: its files can change between two installs.')
        ->assertSee('AGOVENA_PACKAGES_MONOREPO_REF=v0.1.0');
});

test('moving packages to the package ref from Admin shows a preview and asks for the password', function () {
    refMoveStore();
    $staff = $this->createStaff();

    $screen = Livewire::actingAs($staff)->test(ExtensionsIndex::class)
        ->call('previewRefMove')
        ->assertSet('refMovePreview', [[
            'id' => 'sample-gateway',
            'version' => '1.0.0',
            'ref' => 'v0.0.4',
            'target' => '1.1.0',
            'modified' => false,
        ]])
        ->assertSee(__('admin.packages.ref.preview_title', ['ref' => 'v0.1.0']))
        ->assertSee('Move 1 package');
    expect(refMoveRow('sample-gateway')->version_constraint)->toBe('v0.0.4');

    $screen->call('moveToPinnedRef')
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'moveToPinnedRef');
    expect(refMoveRow('sample-gateway')->version_constraint)->toBe('v0.0.4');

    session([ConfirmsRecentPassword::SESSION_KEY => time(), ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id]);
    $screen->call('moveToPinnedRef')
        ->assertSet('refMovePreview', [])
        ->assertHasNoErrors()
        ->assertSee('Moved to v0.1.0: sample-gateway 1.1.0.');

    expect(refMoveRow('sample-gateway')->version_constraint)->toBe('v0.1.0')
        ->and(refMoveRow('sample-gateway')->installed_version)->toBe('1.1.0')
        ->and(refMoveRow('sample')->version_constraint)->toBe('v0.0.4')
        ->and(AuditLog::query()->where('action', 'package.updated')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['package' => 'sample-gateway', 'previous_ref' => 'v0.0.4', 'ref' => 'v0.1.0']);
});

test('moving from Admin skips a package whose files changed after install', function () {
    refMoveStore();
    $staff = $this->createStaff();
    File::append(refMoveRow('sample')->install_path.'/module.json', "\n");
    session([ConfirmsRecentPassword::SESSION_KEY => time(), ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id]);

    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->call('previewRefMove')
        ->assertSee(__('admin.packages.ref.preview_modified'))
        ->assertDontSee('Move 1 package')
        ->call('moveToPinnedRef')
        ->assertSee('Not moved: sample. '.__('admin.packages.ref.preview_modified'));

    expect(refMoveRow('sample')->installed_version)->toBe('1.0.0');
});

test('staff who cannot manage Modules cannot move them', function () {
    refMoveStore();
    $staff = $this->createStaff([], ['modules.view']);

    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->assertDontSee(__('admin.packages.ref.move', ['ref' => 'v0.1.0']))
        ->call('previewRefMove')
        ->assertForbidden();
    Livewire::actingAs($staff)->test(ModulesIndex::class)
        ->call('moveToPinnedRef')
        ->assertForbidden();
    expect(refMoveRow('sample')->version_constraint)->toBe('v0.0.4');
});

test('an uploaded ZIP with the id of an official package installs only after the warning is accepted', function () {
    config(['agovena.packages.monorepo.packages' => ['sample' => ['kind' => 'module', 'path' => 'modules/sample']]]);
    $staff = $this->createStaff();
    session([ConfirmsRecentPassword::SESSION_KEY => time(), ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id]);
    $zip = new ZipArchive;
    $zipPath = tempnam(sys_get_temp_dir(), 'pkg1zip');
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $source = base_path('tests/fixtures/packages/monorepo/modules/sample');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        /** @var SplFileInfo $file */
        $zip->addFile($file->getPathname(), 'sample/'.str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1)));
    }
    $zip->close();

    $screen = Livewire::actingAs($staff)->test(ModulesIndex::class, ['tab' => 'custom'])
        ->set('packageZip', UploadedFile::fake()->createWithContent('sample.zip', (string) file_get_contents($zipPath)))
        ->call('installFromZip')
        ->assertSee(__('admin.packages.integrity.zip_official_title'))
        ->assertSee(__('admin.packages.integrity.zip_official_install'));
    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->exists())->toBeFalse()
        ->and(session('error'))->toBeNull();

    $screen->call('installFromZip')->assertHasErrors('acceptOfficialZip');
    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->exists())->toBeFalse();

    $screen->set('acceptOfficialZip', true)->call('installFromZip')
        ->assertSet('zipOfficialConflict', '')
        ->assertSee(__('admin.packages.flash.zip_installed'));
    @unlink($zipPath);

    expect(refMoveRow('sample')->source_type)->toBe(PackageSourceType::Zip)
        ->and(AuditLog::query()->where('action', 'package.installed')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['official_id_override' => true]);
});

test('a ZIP upload from Livewire installs although Livewire stores it as a .bin file', function () {
    config(['agovena.packages.monorepo.packages' => []]);
    $staff = $this->createStaff();
    session([ConfirmsRecentPassword::SESSION_KEY => time(), ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id]);
    $zipPath = tempnam(sys_get_temp_dir(), 'pkg1zip');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $source = base_path('tests/fixtures/packages/monorepo/modules/sample');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        /** @var SplFileInfo $file */
        $zip->addFile($file->getPathname(), 'sample/'.str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1)));
    }
    $zip->close();

    Livewire::actingAs($staff)->test(ModulesIndex::class, ['tab' => 'custom'])
        ->set('packageZip', UploadedFile::fake()->createWithContent('sample.zip', (string) file_get_contents($zipPath)))
        ->call('installFromZip')
        ->assertSee(__('admin.packages.flash.zip_installed'));
    @unlink($zipPath);

    expect(refMoveRow('sample')->source_type)->toBe(PackageSourceType::Zip);
});

test('a file that is not a ZIP is refused whatever its name', function () {
    $path = storage_path('app/packages/uploads/fake.zip');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, 'not a zip archive');

    expect(fn () => app(PackageSourceValidator::class)->assertZip($path))
        ->toThrow(ValidationException::class, __('admin.packages.zip_invalid'));
});

test('release tags, commits and branches are told apart', function (string $ref, bool $tag, bool $moving) {
    expect(MonorepoDefaultRef::looksLikeReleaseTag($ref))->toBe($tag)
        ->and(MonorepoDefaultRef::isMoving($ref))->toBe($moving);
})->with([
    ['v0.1.0', true, false],
    ['v1.2.3-rc.1', true, false],
    [str_repeat('ab', 20), false, false],
    ['main', false, true],
    ['dev', false, true],
    ['release/v0.1.0', false, true],
    ['0.1.0', false, true],
]);

/*
 * Official packages come from the optional-packages release of the same version. On dev Core
 * installs from main (with a warning); the release commit sets the tag, and this fails until it does.
 */
test('the release installs official packages from its own optional-packages tag', function () {
    $version = (string) config('agovena.version');
    if (Comparator::lessThan($version, '0.1.0')) {
        $this->markTestSkipped("Core {$version} on dev installs packages from main; the release commit pins v{$version}.");
    }

    preg_match("/'default_ref' => env\\('AGOVENA_PACKAGES_MONOREPO_REF', '([^']*)'\\)/", (string) file_get_contents(config_path('agovena.php')), $match);

    expect($match[1] ?? null)->toBe('v'.$version, "Set the default of AGOVENA_PACKAGES_MONOREPO_REF in config/agovena.php to v{$version}, the optional-packages tag of this release.");
});
