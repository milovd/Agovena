<?php

declare(strict_types=1);

use App\Agovena\Packages\OptionalPackagesPath;

/*
 * Module Admin views moved into each optional Module under its own view
 * namespace (for example provisioning::admin.show) in Module 1.1.0. Modules
 * released before that render the old core names (livewire.admin.<module>.*).
 * Core requires 1.1.0 of every one of those Modules
 * (agovena.packages.minimum_versions), so older releases are not booted,
 * agovena:upgrade updates them and Core no longer ships the legacy copies.
 */

/**
 * Module id => legacy core view directories its releases before 1.1.0 rendered.
 *
 * @return array<string, list<string>>
 */
function modulesWithFormerCoreAdminViews(): array
{
    return [
        'digital-delivery' => ['livewire/admin/digital-delivery'],
        'domains' => ['livewire/admin/domains'],
        'downloads' => ['livewire/admin/digital'],
        'events' => ['livewire/admin/events'],
        'provisioning' => ['livewire/admin/provisioning'],
    ];
}

const FIRST_MODULE_VERSION_WITH_OWN_VIEWS = '1.1.0';

test('every view an optional package renders by name resolves against this core', function () {
    $root = OptionalPackagesPath::root();
    if ($root === null) {
        $this->markTestSkipped('AGOVENA_OPTIONAL_PACKAGES_PATH is not configured.');
    }

    $namespaces = [];
    $sources = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR)) {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        $sources[$file->getPathname()] = $source;
        if (preg_match("/loadViewsFrom\\((.+),\\s*'([a-z-]+)'\\)/", $source, $match) === 1) {
            $packageRoot = dirname($file->getPath());
            $namespaces[$match[2]] = $packageRoot.'/resources/views';
        }
    }

    $missing = [];
    $checked = 0;
    foreach ($sources as $path => $source) {
        // view('...') calls plus Blade @include / @extends / @each of a view by name.
        preg_match_all("/(?:\\bview\\(|@(?:include|extends|each)\\()'([a-z0-9._:-]+)'/", $source, $matches);
        foreach ($matches[1] as $view) {
            $checked++;
            if (str_contains($view, '::')) {
                [$namespace, $name] = explode('::', $view, 2);
                $resolves = isset($namespaces[$namespace])
                    && is_file($namespaces[$namespace].'/'.str_replace('.', '/', $name).'.blade.php');
            } else {
                $resolves = view()->exists($view);
            }
            if (! $resolves) {
                $missing[] = "{$view} (rendered by {$path})";
            }
        }
    }

    expect($checked)->toBeGreaterThan(0)
        ->and($missing)->toBe([]);
});

test('Core requires the Module releases that render their own Admin views and ships no legacy copies', function () {
    foreach (modulesWithFormerCoreAdminViews() as $module => $directories) {
        $minimum = (string) config('agovena.packages.minimum_versions.'.$module, '0.0.0');
        expect(version_compare($minimum, FIRST_MODULE_VERSION_WITH_OWN_VIEWS, '>='))
            ->toBeTrue("Core must require {$module} ".FIRST_MODULE_VERSION_WITH_OWN_VIEWS.': older releases render core views that no longer exist');

        foreach ($directories as $directory) {
            expect(is_dir(resource_path('views/'.$directory)))
                ->toBeFalse("resources/views/{$directory} is unreachable once Core requires {$module} ".FIRST_MODULE_VERSION_WITH_OWN_VIEWS.'; delete it');
        }
    }
});
