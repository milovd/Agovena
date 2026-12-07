<?php

declare(strict_types=1);

use App\Agovena\Packages\GitMonorepoCheckout;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

uses()->group('packages');

/**
 * Build a local bare monorepo with one Module whose manifest version differs per tag.
 *
 * @param  array<string, string>  $versionsByTag
 */
function localMonorepoWithTags(array $versionsByTag): string
{
    $base = sys_get_temp_dir().'/agovena-monorepo-ref-'.bin2hex(random_bytes(6));
    $work = $base.'/work';
    $bare = $base.'/remote.git';
    File::ensureDirectoryExists($work.'/modules/ref-sample');

    $git = static function (array $arguments, string $cwd): void {
        $process = new Process(array_merge([
            'git', '-c', 'user.name=Agovena Test', '-c', 'user.email=test@agovena.invalid',
            '-c', 'init.defaultBranch=main', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false',
        ], $arguments), $cwd);
        $process->mustRun();
    };

    $git(['init', '--quiet'], $work);
    foreach ($versionsByTag as $tag => $version) {
        File::put($work.'/modules/ref-sample/module.json', json_encode([
            'id' => 'ref-sample',
            'name' => 'Ref sample',
            'version' => $version,
            'agovena' => '>=0.0.1 <0.1.0',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $git(['add', '-A'], $work);
        $git(['commit', '--quiet', '-m', 'Release '.$version], $work);
        $git(['tag', $tag], $work);
    }
    $git(['clone', '--quiet', '--bare', $work, $bare], $base);

    return $base;
}

function manifestVersionAt(string $packagePath): string
{
    /** @var array{version: string} $manifest */
    $manifest = json_decode((string) File::get($packagePath.'/module.json'), true, flags: JSON_THROW_ON_ERROR);

    return $manifest['version'];
}

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages/monorepo-cache'));
    foreach (glob(sys_get_temp_dir().'/agovena-monorepo-ref-*') ?: [] as $directory) {
        File::deleteDirectory($directory);
    }
});

test('the monorepo checkout cache resolves each ref to its own manifest version', function () {
    $base = localMonorepoWithTags(['v0.0.1' => '1.0.0', 'v0.0.2' => '1.1.2']);
    $repository = 'file://'.$base.'/remote.git';
    $checkout = app(GitMonorepoCheckout::class);

    $old = $checkout->resolve($repository, 'v0.0.1', 'modules/ref-sample', refresh: false);
    expect(manifestVersionAt($old))->toBe('1.0.0');

    $new = $checkout->resolve($repository, 'v0.0.2', 'modules/ref-sample', refresh: false);
    expect(manifestVersionAt($new))->toBe('1.1.2')
        ->and(manifestVersionAt($old))->toBe('1.0.0');
});
