<?php

declare(strict_types=1);

use App\Agovena\Packages\GitMonorepoCheckout;
use App\Agovena\Packages\Integrity\PackageIntegrity;
use App\Agovena\Packages\Integrity\PackageIntegrityState;
use App\Agovena\Packages\Integrity\PackageTreeHash;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Enums\PackageKind;
use App\Enums\PackageLockBasis;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use App\Models\AuditLog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\Support\FakeMonorepoCheckout;

uses()->group('packages');

/*
 * The package lock: every install records the ref, the commit and a sha256 over the file tree of
 * the package. Files that no longer match are reported and never overwritten silently, and a
 * release tag that points at another commit than before is refused.
 */

const INTEGRITY_REPOSITORY = 'https://github.com/agovena/packages-fixture';

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    File::deleteDirectory(storage_path('framework/testing/integrity'));
});

/** A writable copy of the fixture monorepo with the sample Module at $version. */
function integrityRelease(string $label, string $version = '1.0.0'): string
{
    $root = storage_path('framework/testing/integrity/'.$label);
    File::copyDirectory(base_path('tests/fixtures/packages/monorepo'), $root);
    $file = $root.'/modules/sample/module.json';
    $manifest = json_decode((string) File::get($file), true);
    $manifest['version'] = $version;
    File::put($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return $root;
}

/** @param array<string, string> $refs ref => monorepo root */
function bindIntegrityCheckout(array $refs): FakeMonorepoCheckout
{
    config([
        'agovena.packages.monorepo.repository' => INTEGRITY_REPOSITORY,
        'agovena.packages.monorepo.packages' => [
            'sample' => ['kind' => 'module', 'path' => 'modules/sample'],
            'sample-gateway' => ['kind' => 'extension', 'path' => 'extensions/sample-gateway'],
        ],
    ]);

    $fake = new FakeMonorepoCheckout(app(MonorepoPackageMap::class));
    foreach ($refs as $ref => $root) {
        $fake->mapRef(INTEGRITY_REPOSITORY, $ref, $root);
    }
    app()->forgetInstance(MonorepoCheckout::class);
    app()->instance(MonorepoCheckout::class, $fake);

    return $fake;
}

function installIntegrityPackage(string $ref, string $id = 'sample', PackageKind $kind = PackageKind::Module): AgovenaPackage
{
    return app(PackageInstaller::class)->install(new PackageSource(
        kind: $kind,
        sourceType: PackageSourceType::Monorepo,
        locator: '',
        constraint: $ref,
        composerName: $id,
    ));
}

function integrityGit(array $arguments, string $cwd): string
{
    $process = new Process(array_merge([
        'git', '-c', 'user.name=Agovena Test', '-c', 'user.email=test@agovena.invalid',
        '-c', 'init.defaultBranch=main', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false',
    ], $arguments), $cwd);
    $process->mustRun();

    return trim($process->getOutput());
}

/** A local bare package repository whose main branch carries tag v0.1.0. Returns [base, work, bare]. */
function integrityGitRepository(): array
{
    $base = sys_get_temp_dir().'/agovena-integrity-'.bin2hex(random_bytes(6));
    $work = $base.'/work';
    File::ensureDirectoryExists($work.'/modules/ref-sample');
    File::put($work.'/modules/ref-sample/module.json', '{"id":"ref-sample","name":"Ref sample","version":"1.0.0","agovena":">=0.0.1 <0.2.0"}');
    integrityGit(['init', '--quiet'], $work);
    integrityGit(['add', '-A'], $work);
    integrityGit(['commit', '--quiet', '-m', 'Release 1.0.0'], $work);
    integrityGit(['tag', '-a', 'v0.1.0', '-m', 'v0.1.0'], $work);
    integrityGit(['clone', '--quiet', '--bare', $work, $base.'/remote.git'], $base);

    return [$base, $work, $base.'/remote.git'];
}

afterEach(function (): void {
    foreach (glob(sys_get_temp_dir().'/agovena-integrity-*') ?: [] as $directory) {
        File::deleteDirectory($directory);
    }
});

test('the tree hash is the sha256 over sorted sha256sum lines and ignores modification times', function () {
    $dir = storage_path('framework/testing/integrity/tree');
    File::ensureDirectoryExists($dir.'/src');
    File::put($dir.'/module.json', '{"id":"tree"}');
    File::put($dir.'/src/B.php', '<?php // b');
    File::put($dir.'/src/a.php', '<?php // a');
    File::ensureDirectoryExists($dir.'/empty');
    $hasher = new PackageTreeHash;

    $lines = hash_file('sha256', $dir.'/module.json')."  module.json\n"
        .hash_file('sha256', $dir.'/src/B.php')."  src/B.php\n"
        .hash_file('sha256', $dir.'/src/a.php')."  src/a.php\n";
    $hash = $hasher->of($dir);

    expect($hasher->manifest($dir))->toBe($lines)
        ->and($hash)->toBe(hash('sha256', $lines));

    touch($dir.'/src/a.php', time() - 86400);
    chmod($dir.'/src/a.php', 0600);
    expect($hasher->of($dir))->toBe($hash);

    File::put($dir.'/src/a.php', '<?php // a changed');
    $changed = $hasher->of($dir);
    File::put($dir.'/src/a.php', '<?php // a');
    File::put($dir.'/src/extra.php', '<?php');
    $added = $hasher->of($dir);

    expect($changed)->not->toBe($hash)
        ->and($added)->not->toBe($hash)
        ->and($added)->not->toBe($changed);

    File::delete($dir.'/src/extra.php');
    symlink($dir.'/module.json', $dir.'/src/link.json');
    expect(fn () => $hasher->of($dir))->toThrow(RuntimeException::class, 'symbolic links');
});

test('installing from a release tag records the ref, the commit and the tree hash', function () {
    $fake = bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010')]);
    $commit = str_repeat('a1', 20);
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'v0.1.0', $commit);

    $package = installIntegrityPackage('v0.1.0');

    expect($package->lock_basis)->toBe(PackageLockBasis::Tag)
        ->and($package->version_constraint)->toBe('v0.1.0')
        ->and($package->source_commit)->toBe($commit)
        ->and($package->tree_sha256)->toBe((new PackageTreeHash)->of((string) $package->install_path))
        ->and($package->tree_sha256)->toBe((new PackageTreeHash)->of(integrityRelease('v010-copy').'/modules/sample'))
        ->and($package->locked_at)->not->toBeNull()
        ->and(app(PackageIntegrity::class)->inspect($package)->state)->toBe(PackageIntegrityState::Verified);

    expect(AuditLog::query()->where('action', 'package.installed')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['package' => 'sample', 'ref' => 'v0.1.0', 'commit' => $commit, 'lock_basis' => 'tag']);
});

test('installing from a branch records a branch lock and the doctor warns about it', function () {
    bindIntegrityCheckout(['main' => integrityRelease('main')]);
    config(['agovena.packages.monorepo.default_ref' => 'main']);

    $package = installIntegrityPackage('main');

    expect($package->lock_basis)->toBe(PackageLockBasis::Branch)
        ->and($package->source_commit)->toHaveLength(40);

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain('PASS Package files match their package lock - 1 package(s) match their lock')
        ->expectsOutputToContain('WARN Packages come from a release tag - new packages install from main, a branch whose files can change')
        ->expectsOutputToContain('installed from a branch: sample');
});

test('the doctor passes the package ref when packages come from the release tag', function () {
    bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010')]);
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0']);
    installIntegrityPackage('v0.1.0');

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain('PASS Packages come from a release tag - v0.1.0 (release tag)');
});

test('a changed package file is reported, and an update refuses to overwrite it until asked to', function () {
    bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010')]);
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0']);
    $package = installIntegrityPackage('v0.1.0');
    $file = $package->install_path.'/src/SampleServiceProvider.php';
    File::append($file, "\n// changed on the server\n");
    $lockBefore = $package->fresh()?->only(['tree_sha256', 'source_commit', 'lock_basis', 'installed_version']);

    expect(app(PackageIntegrity::class)->inspect($package->fresh())->state)->toBe(PackageIntegrityState::Modified);

    $this->artisan('agovena:packages:verify')
        ->expectsOutputToContain('module sample: the installed files differ from the package lock. Restore them with php artisan agovena:packages:ref sample --to=v0.1.0 --replace-modified, or keep the change with php artisan agovena:packages:verify --accept=sample.')
        ->assertFailed();
    $this->artisan('agovena:doctor')
        ->expectsOutputToContain('WARN Package files match their package lock - files changed after install: sample');

    try {
        app(PackageInstaller::class)->update(PackageKind::Module, 'sample');
        $this->fail('The update replaced files that differ from the package lock.');
    } catch (ValidationException $e) {
        expect($e->errors()['package'][0])
            ->toContain('The files of module sample no longer match its package lock (ref v0.1.0)')
            ->toContain('php artisan agovena:packages:ref sample --to=v0.1.0 --replace-modified')
            ->toContain('php artisan agovena:packages:verify --accept=sample');
    }

    expect(File::get($file))->toContain('// changed on the server')
        ->and($package->fresh()?->only(['tree_sha256', 'source_commit', 'lock_basis', 'installed_version']))->toBe($lockBefore);

    $restored = app(PackageInstaller::class)->update(PackageKind::Module, 'sample', replaceModified: true);

    expect(File::get($file))->not->toContain('// changed on the server')
        ->and(app(PackageIntegrity::class)->inspect($restored)->state)->toBe(PackageIntegrityState::Verified)
        ->and(AuditLog::query()->where('action', 'package.updated')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['package' => 'sample', 'replaced_modified_files' => true]);
});

test('agovena:upgrade reports a changed package and leaves it alone', function () {
    bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010'), 'v0.1.1' => integrityRelease('v011', '1.1.0')]);
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0']);
    $package = installIntegrityPackage('v0.1.0');
    File::put($package->install_path.'/src/Injected.php', '<?php // not from the release');
    AgovenaPackage::query()->where('agovena_id', 'sample')->update(['available_version' => '1.1.0']);

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('The files of module sample differ from its package lock: they changed after they were installed. It is not updated.')
        ->expectsOutputToContain('These packages do not match their package lock and were left as they are: sample.')
        ->assertFailed();

    expect(File::exists($package->install_path.'/src/Injected.php'))->toBeTrue()
        ->and(AgovenaPackage::query()->where('agovena_id', 'sample')->value('installed_version'))->toBe('1.0.0');
});

test('accepting a checked change records the files as they are now', function () {
    bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010')]);
    $package = installIntegrityPackage('v0.1.0');
    File::append($package->install_path.'/module.json', "\n");

    $this->artisan('agovena:packages:verify', ['--accept' => 'sample'])
        ->expectsConfirmation('Accept the files of module sample as they are now? Agovena will treat them as the installed release from now on.', 'yes')
        ->expectsOutputToContain('Accepted the files of module sample as its package lock (adopted')
        ->assertSuccessful();

    $package->refresh();
    expect($package->lock_basis)->toBe(PackageLockBasis::Adopted)
        ->and($package->source_commit)->toBeNull()
        ->and(app(PackageIntegrity::class)->inspect($package)->state)->toBe(PackageIntegrityState::Verified)
        ->and(AuditLog::query()->where('action', 'package.lock_accepted')->exists())->toBeTrue();

    $this->artisan('agovena:packages:verify')->expectsOutputToContain('Every locked package matches its lock.')->assertSuccessful();
});

test('a release tag that now points at another commit is refused', function () {
    $fake = bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010')]);
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'v0.1.0', str_repeat('a', 40));
    $package = installIntegrityPackage('v0.1.0');
    $treeBefore = $package->tree_sha256;

    // The tag was rewritten upstream: same name, other commit, other files.
    $fake->mapRef(INTEGRITY_REPOSITORY, 'v0.1.0', integrityRelease('forged', '1.0.1'));
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'v0.1.0', str_repeat('b', 40));

    expect(fn () => app(PackageInstaller::class)->update(PackageKind::Module, 'sample'))
        ->toThrow(ValidationException::class, 'Release tag v0.1.0 of the package repository now points at commit bbbbbbbbbbbb, but packages were installed from it at commit aaaaaaaaaaaa.');
    expect(fn () => installIntegrityPackage('v0.1.0', 'sample-gateway', PackageKind::Extension))
        ->toThrow(ValidationException::class, 'Release tags do not move, so Agovena refuses these files.');

    $package->refresh();
    expect($package->installed_version)->toBe('1.0.0')
        ->and($package->tree_sha256)->toBe($treeBefore)
        ->and((new PackageTreeHash)->of((string) $package->install_path))->toBe($treeBefore)
        ->and(AgovenaPackage::query()->where('agovena_id', 'sample-gateway')->exists())->toBeFalse();
});

test('a branch may move to a new commit between installs', function () {
    $fake = bindIntegrityCheckout(['main' => integrityRelease('main')]);
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'main', str_repeat('a', 40));
    installIntegrityPackage('main');
    $fake->mapRef(INTEGRITY_REPOSITORY, 'main', integrityRelease('main-next', '1.0.1'));
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'main', str_repeat('b', 40));

    $updated = app(PackageInstaller::class)->update(PackageKind::Module, 'sample');

    expect($updated->installed_version)->toBe('1.0.1')
        ->and($updated->source_commit)->toBe(str_repeat('b', 40))
        ->and($updated->lock_basis)->toBe(PackageLockBasis::Branch);
});

test('the git checkout resolves a tag to its commit, a branch as a branch, and refuses a tag that moved', function () {
    [, $work, $bare] = integrityGitRepository();
    $repository = 'file://'.$bare;
    $tagCommit = integrityGit(['rev-parse', 'v0.1.0^{commit}'], $work);
    $checkout = app(GitMonorepoCheckout::class);

    $checkout->resolve($repository, 'v0.1.0', 'modules/ref-sample', refresh: false);
    $tag = $checkout->resolvedRef($repository, 'v0.1.0');
    $checkout->resolve($repository, 'main', 'modules/ref-sample', refresh: false);
    $branch = $checkout->resolvedRef($repository, 'main');

    expect($tag->basis)->toBe(PackageLockBasis::Tag)
        ->and($tag->commit)->toBe($tagCommit)
        ->and($branch->basis)->toBe(PackageLockBasis::Branch)
        ->and($branch->commit)->toBe($tagCommit);

    // Someone rewrites the release tag in the package repository.
    File::put($work.'/modules/ref-sample/Injected.php', '<?php');
    integrityGit(['add', '-A'], $work);
    integrityGit(['commit', '--quiet', '-m', 'Not the release'], $work);
    integrityGit(['tag', '-f', '-a', 'v0.1.0', '-m', 'v0.1.0'], $work);
    integrityGit(['push', '--quiet', '--force', $bare, 'refs/tags/v0.1.0'], $work);

    expect(fn () => app(GitMonorepoCheckout::class)->resolve($repository, 'v0.1.0', 'modules/ref-sample'))
        ->toThrow(ValidationException::class, 'Release tag v0.1.0 changed in the package repository after this server fetched it.');

    // A server without the old checkout gets the rewritten tag, and the lock refuses it.
    File::deleteDirectory(storage_path('app/packages/monorepo-cache'));
    $fresh = app(GitMonorepoCheckout::class);
    $fresh->resolve($repository, 'v0.1.0', 'modules/ref-sample', refresh: false);
    $moved = $fresh->resolvedRef($repository, 'v0.1.0');
    AgovenaPackage::query()->create([
        'kind' => PackageKind::Module, 'agovena_id' => 'ref-sample', 'composer_name' => 'ref-sample',
        'source_type' => PackageSourceType::Monorepo, 'source_locator' => $repository, 'version_constraint' => 'v0.1.0',
        'installed_version' => '1.0.0', 'install_path' => storage_path('app/packages/modules/ref-sample'),
        'lock_basis' => PackageLockBasis::Tag, 'source_commit' => $tagCommit, 'tree_sha256' => str_repeat('0', 64),
    ]);

    expect($moved->commit)->not->toBe($tagCommit)
        ->and(fn () => app(PackageIntegrity::class)->assertTagNotMoved($repository, 'v0.1.0', $moved->commit))
        ->toThrow(ValidationException::class, 'Release tag v0.1.0 of the package repository now points at commit '.substr((string) $moved->commit, 0, 12));
});

test('a cached checkout whose tag does not match its files is refused', function () {
    [, $work, $bare] = integrityGitRepository();
    $repository = 'file://'.$bare;
    $checkout = app(GitMonorepoCheckout::class);
    $path = $checkout->resolve($repository, 'v0.1.0', 'modules/ref-sample', refresh: false);
    $root = dirname($path, 2);

    File::put($path.'/Injected.php', '<?php');
    integrityGit(['add', '-A'], $root);
    integrityGit(['commit', '--quiet', '-m', 'Local change'], $root);

    expect(fn () => $checkout->resolvedRef($repository, 'v0.1.0'))
        ->toThrow(ValidationException::class, 'The package checkout for tag v0.1.0 is at commit');
});

test('an archive download records the tag and the commit GitHub writes into the archive', function () {
    [, $work] = integrityGitRepository();
    $commit = integrityGit(['rev-parse', 'v0.1.0^{commit}'], $work);
    $zip = $work.'/../archive.zip';
    integrityGit(['archive', '--format=zip', '--prefix=fixture-0.1.0/', '-o', $zip, 'v0.1.0'], $work);
    Http::preventStrayRequests();
    Http::fake([
        'codeload.github.com/agovena/fixture/zip/refs/tags/v0.1.0' => Http::response((string) file_get_contents($zip)),
        '*' => Http::response('', 404),
    ]);
    $checkout = app(GitMonorepoCheckout::class);
    $root = storage_path('app/packages/monorepo-cache/archive-test');
    File::ensureDirectoryExists(dirname($root));

    $install = new ReflectionMethod($checkout, 'installArchiveCheckout');
    $install->invoke($checkout, $root, 'https://github.com/agovena/fixture', 'v0.1.0', new RuntimeException('git is not available'));

    expect(File::get($root.'/.agovena-archive-ref-kind'))->toBe('tag')
        ->and(File::get($root.'/.agovena-archive-commit'))->toBe($commit)
        ->and(File::exists($root.'/fixture-0.1.0/modules/ref-sample/module.json'))->toBeTrue();
    Http::assertSentCount(1);

    $urls = (new ReflectionMethod($checkout, 'archiveUrls'))->invoke($checkout, 'https://github.com/agovena/fixture', 'main');
    expect(array_keys($urls))->toBe(['branch', 'tag']);
});

test('a ZIP that uses the id of an official package needs an explicit acknowledgement', function () {
    bindIntegrityCheckout([]);
    $zipPath = integrityZip();

    try {
        app(PackageInstaller::class)->install(new PackageSource(kind: PackageKind::Module, sourceType: PackageSourceType::Zip, locator: $zipPath));
        $this->fail('A ZIP replaced an official package without a warning.');
    } catch (ValidationException $e) {
        expect($e->errors()['official_package'][0])
            ->toContain('This ZIP uses the id sample of an official Agovena package. Agovena cannot check it against the official release');
    }
    expect(AgovenaPackage::query()->where('agovena_id', 'sample')->exists())->toBeFalse();

    $package = app(PackageInstaller::class)->install(
        new PackageSource(kind: PackageKind::Module, sourceType: PackageSourceType::Zip, locator: integrityZip()),
        allowOfficialId: true,
    );

    expect($package->lock_basis)->toBe(PackageLockBasis::Upload)
        ->and($package->source_commit)->toBeNull()
        ->and($package->tree_sha256)->toBe((new PackageTreeHash)->of((string) $package->install_path))
        ->and(AuditLog::query()->where('action', 'package.installed')->latest('id')->firstOrFail()->properties)
        ->toMatchArray(['source' => 'zip', 'lock_basis' => 'upload', 'official_id_override' => true]);

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain('uploaded ZIP with the id of an official package, not checked against its release: sample');
});

test('a ZIP with an id of its own installs without the official package warning', function () {
    config(['agovena.packages.monorepo.packages' => ['downloads' => ['kind' => 'module', 'path' => 'modules/downloads']]]);

    $package = app(PackageInstaller::class)->install(new PackageSource(kind: PackageKind::Module, sourceType: PackageSourceType::Zip, locator: integrityZip()));

    expect($package->agovena_id)->toBe('sample')
        ->and($package->lock_basis)->toBe(PackageLockBasis::Upload);
});

test('agovena:upgrade records a lock for packages installed before locks existed', function () {
    $fake = bindIntegrityCheckout(['v0.1.0' => integrityRelease('v010'), 'main' => integrityRelease('main', '1.0.0')]);
    $fake->pinCommit(INTEGRITY_REPOSITORY, 'v0.1.0', str_repeat('c', 40));
    config(['agovena.packages.monorepo.default_ref' => 'v0.1.0']);
    installIntegrityPackage('v0.1.0');
    $gateway = installIntegrityPackage('main', 'sample-gateway', PackageKind::Extension);
    File::put($gateway->install_path.'/NOTES.txt', 'added by the merchant');
    AgovenaPackage::query()->update(['lock_basis' => null, 'source_commit' => null, 'tree_sha256' => null, 'locked_at' => null]);

    $this->artisan('agovena:doctor')->expectsOutputToContain('no lock yet: sample-gateway, sample (run php artisan agovena:upgrade)');

    $this->artisan('agovena:upgrade')
        ->expectsOutputToContain('Recorded the package lock of module sample 1.0.0 from the files installed now; they match v0.1.0 (commit cccccccccccc).')
        ->expectsOutputToContain('Recorded the package lock of extension sample-gateway 1.0.0 from the files installed now. They were not compared with a release, because they differ from main or it could not be read.')
        ->assertSuccessful();

    $sample = AgovenaPackage::query()->where('agovena_id', 'sample')->firstOrFail();
    $gateway->refresh();
    expect($sample->lock_basis)->toBe(PackageLockBasis::Tag)
        ->and($sample->source_commit)->toBe(str_repeat('c', 40))
        ->and($gateway->lock_basis)->toBe(PackageLockBasis::Adopted)
        ->and($gateway->tree_sha256)->toBe((new PackageTreeHash)->of((string) $gateway->install_path));

    $this->artisan('agovena:packages:verify')->assertSuccessful();
});

/** A ZIP of the sample Module fixture in the upload area, like an Admin upload. */
function integrityZip(): string
{
    $zipPath = storage_path('app/packages/uploads/sample-'.bin2hex(random_bytes(4)).'.zip');
    File::ensureDirectoryExists(dirname($zipPath));
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $source = base_path('tests/fixtures/packages/monorepo/modules/sample');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        /** @var SplFileInfo $file */
        $zip->addFile($file->getPathname(), 'sample/'.str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1)));
    }
    $zip->close();

    return $zipPath;
}
