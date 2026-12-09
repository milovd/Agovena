<?php

declare(strict_types=1);
use App\Providers\AgovenaServiceProvider;
use App\Providers\AppServiceProvider;

/*
 * PackageInstaller and AgovenaServiceProvider delegate to internal classes. Callers,
 * Modules, Extensions and Themes keep using the public entry points, so the internal
 * classes can change without breaking packages.
 */

/**
 * @return list<string> paths of PHP files under $root
 */
function phpFilesUnder(string $root): array
{
    if (! is_dir($root)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

/**
 * @param  list<string>  $allowedPaths  absolute paths or directory prefixes that may reference the namespace
 * @return list<string>
 */
function filesReferencingNamespace(string $namespace, array $allowedPaths): array
{
    $roots = [base_path('app'), base_path('themes'), base_path('routes'), base_path('config'), optionalPackagesRoot()];
    $violations = [];

    foreach ($roots as $root) {
        foreach (phpFilesUnder($root) as $path) {
            foreach ($allowedPaths as $allowed) {
                if (str_starts_with($path, $allowed)) {
                    continue 2;
                }
            }

            if (str_contains((string) file_get_contents($path), $namespace)) {
                $violations[] = $path;
            }
        }
    }

    return $violations;
}

test('package installer collaborators are only used by PackageInstaller', function () {
    $violations = filesReferencingNamespace('App\\Agovena\\Packages\\Installer\\', [
        base_path('app/Agovena/Packages/PackageInstaller.php'),
        base_path('app/Agovena/Packages/Installer'.DIRECTORY_SEPARATOR),
    ]);

    expect($violations)->toBe([]);
});

test('package installer collaborators are final and marked internal', function () {
    $files = phpFilesUnder(base_path('app/Agovena/Packages/Installer'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $path) {
        $contents = (string) file_get_contents($path);

        expect($contents)->toContain('@internal Used by PackageInstaller only.')
            ->and($contents)->toMatch('/^final class \w+/m');
    }
});

test('OpenAPI document builders are only used by OpenApiDocument', function () {
    $violations = filesReferencingNamespace('App\\Agovena\\Api\\OpenApi\\', [
        base_path('app/Agovena/Api/OpenApiDocument.php'),
        base_path('app/Agovena/Api/OpenApi'.DIRECTORY_SEPARATOR),
    ]);

    expect($violations)->toBe([]);
});

test('OpenAPI document builders are final or interfaces and marked internal', function () {
    $files = phpFilesUnder(base_path('app/Agovena/Api/OpenApi'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $path) {
        $contents = (string) file_get_contents($path);

        expect($contents)->toContain('@internal Used by OpenApiDocument only.')
            ->and($contents)->toMatch('/^(final class|interface) \\w+/m');
    }
});

test('subscription collaborators are only used by SubscriptionService', function () {
    $violations = filesReferencingNamespace('App\\Agovena\\Recurring\\Subscriptions\\', [
        base_path('app/Agovena/Recurring/SubscriptionService.php'),
        base_path('app/Agovena/Recurring/Subscriptions'.DIRECTORY_SEPARATOR),
    ]);

    expect($violations)->toBe([]);
});

test('subscription collaborators are final and marked internal', function () {
    $files = phpFilesUnder(base_path('app/Agovena/Recurring/Subscriptions'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $path) {
        $contents = (string) file_get_contents($path);

        expect($contents)->toContain('@internal Used by SubscriptionService only.')
            ->and($contents)->toMatch('/^final class \w+/m');
    }
});

test('Core service registrars are only used by AgovenaServiceProvider', function () {
    $violations = filesReferencingNamespace('App\\Providers\\Agovena\\', [
        base_path('app/Providers/AgovenaServiceProvider.php'),
        base_path('app/Providers/Agovena'.DIRECTORY_SEPARATOR),
    ]);

    expect($violations)->toBe([]);
});

test('AgovenaServiceProvider stays the single Agovena entry in the provider list', function () {
    $providers = require base_path('bootstrap/providers.php');

    expect($providers)->toBe([
        AppServiceProvider::class,
        AgovenaServiceProvider::class,
    ]);
});
