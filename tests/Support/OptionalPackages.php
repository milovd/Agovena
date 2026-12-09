<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\OptionalPackagesPath;

/**
 * CI runs Core against optional-packages main, the released packages operators install,
 * as well as against dev. A test for behaviour that a package only gained in a later
 * release is skipped with the reason on older packages instead of failing; operators get
 * that behaviour by updating the package. Never use this for Core behaviour.
 */
function skipWhenPackageOlderThan(ExtensionManager|ModuleManager $manager, string $id, string $fixedIn, string $feature = 'this guard'): void
{
    $version = $manager->manifest($id)?->version;
    if ($version === null || version_compare($version, $fixedIn, '<')) {
        test()->markTestSkipped("{$id} ".($version ?? 'missing')." predates {$feature} ({$fixedIn}).");
    }
}

function skipWhenModuleOlderThan(string $id, string $fixedIn, string $feature): void
{
    skipWhenPackageOlderThan(app(ModuleManager::class), $id, $fixedIn, $feature);
}

function skipWhenExtensionOlderThan(string $id, string $fixedIn, string $feature): void
{
    skipWhenPackageOlderThan(app(ExtensionManager::class), $id, $fixedIn, $feature);
}

function moduleIsAtLeast(string $id, string $version): bool
{
    $installed = app(ModuleManager::class)->manifest($id)?->version;

    return $installed !== null && version_compare($installed, $version, '>=');
}

function optionalPackagesRoot(): string
{
    $root = OptionalPackagesPath::root();
    if ($root === null) {
        throw new RuntimeException('AGOVENA_OPTIONAL_PACKAGES_PATH is not configured for tests.');
    }

    return $root;
}

function optionalModuleRoot(?string $moduleId = null): string
{
    $root = optionalPackagesRoot().DIRECTORY_SEPARATOR.'modules';
    if ($moduleId === null) {
        return $root;
    }

    if ($moduleId !== null) {
        $coreRoots = [
            'inventory' => base_path('app/Agovena/Availability'),
            'shipping' => base_path('app/Agovena/Physical'),
            'subscriptions' => base_path('app/Agovena/Recurring'),
        ];

        if (isset($coreRoots[$moduleId])) {
            return $coreRoots[$moduleId];
        }
    }

    return $root.DIRECTORY_SEPARATOR.$moduleId;
}

function optionalExtensionRoot(?string $category = null, ?string $extensionId = null): string
{
    $root = optionalPackagesRoot().DIRECTORY_SEPARATOR.'extensions';
    if ($category === null) {
        return $root;
    }

    $path = $root.DIRECTORY_SEPARATOR.$category;
    if ($extensionId === null) {
        return $path;
    }

    return $path.DIRECTORY_SEPARATOR.$extensionId;
}
