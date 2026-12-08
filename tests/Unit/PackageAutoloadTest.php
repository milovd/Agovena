<?php

declare(strict_types=1);

use App\Agovena\Packages\PackageAutoload;
use Composer\Autoload\ClassLoader;

it('loads package classes when the Composer loader is unavailable', function (): void {
    class_exists(PackageAutoload::class);

    $autoloaders = spl_autoload_functions();
    $fallbackAutoloaders = [];
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agovena-package-autoload-'.bin2hex(random_bytes(8));
    $source = $root.DIRECTORY_SEPARATOR.'src';
    $namespace = 'PackageAutoloadProbe'.bin2hex(random_bytes(4));
    $class = $namespace.'\\Probe';
    $file = $source.DIRECTORY_SEPARATOR.'Probe.php';

    mkdir($source, 0777, true);
    file_put_contents($file, "<?php\nnamespace {$namespace};\nfinal class Probe {}\n");

    foreach ($autoloaders as $autoload) {
        spl_autoload_unregister($autoload);
    }

    try {
        (new PackageAutoload)->register($root, [$namespace.'\\' => 'src']);
        $fallbackAutoloaders = array_values(array_filter(
            spl_autoload_functions(),
            static fn ($autoload): bool => ! in_array($autoload, $autoloaders, true),
        ));

        $loaded = class_exists($class);
    } finally {
        foreach ($fallbackAutoloaders as $autoload) {
            spl_autoload_unregister($autoload);
        }

        foreach ($autoloaders as $autoload) {
            spl_autoload_register($autoload);
        }

        @unlink($file);
        @rmdir($source);
        @rmdir($root);
    }

    expect($loaded)->toBeTrue();
});

it('registers each package autoload root once however often discovery runs', function (): void {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agovena-package-autoload-'.bin2hex(random_bytes(8));
    $source = $root.DIRECTORY_SEPARATOR.'src';
    $prefix = 'PackageAutoloadOnce'.bin2hex(random_bytes(4)).'\\';
    mkdir($source, 0777, true);

    $composerDirs = static function () use ($prefix): int {
        foreach (spl_autoload_functions() as $function) {
            if (is_array($function) && $function[0] instanceof ClassLoader) {
                return count($function[0]->getPrefixesPsr4()[$prefix] ?? []);
            }
        }

        return 0;
    };

    try {
        // Every application boot (each test, each discovery refresh) builds a new instance.
        (new PackageAutoload)->register($root, [$prefix => 'src']);
        $autoloaders = count(spl_autoload_functions());
        $dirs = $composerDirs();

        (new PackageAutoload)->register($root, [$prefix => 'src']);
        (new PackageAutoload)->register($root.DIRECTORY_SEPARATOR, [$prefix => '/src']);

        expect(count(spl_autoload_functions()))->toBe($autoloaders)
            ->and($composerDirs())->toBe($dirs);
    } finally {
        @rmdir($source);
        @rmdir($root);
    }
});
