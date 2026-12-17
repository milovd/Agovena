<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use Closure;
use Throwable;

/**
 * Installs and enables the first-party Modules and Extensions the demo dataset fills, from the
 * optional-packages checkout or monorepo. Local demo only.
 */
final class DemoPackages
{
    /** @var list<string> */
    public const DEMO_MODULES = [
        'provisioning',
        'domains',
        'downloads',
        'digital-delivery',
        'events',
    ];

    /** @var list<string> */
    public const DEMO_EXTENSIONS = [
        'pterodactyl',
        'cloudflare-domain',
    ];

    public function ensureModules(PackageInstaller $installer): void
    {
        $manager = app(ModuleManager::class);

        foreach (self::DEMO_MODULES as $moduleId) {
            if ($manager->manifest($moduleId) === null) {
                $this->installDemoPackage($installer, PackageKind::Module, $moduleId);
            }

            if ($manager->manifest($moduleId) === null) {
                throw new \RuntimeException(
                    'Required demo module is not available: '.$moduleId
                    .'. Configure AGOVENA_OPTIONAL_PACKAGES_PATH or AGOVENA_PACKAGES_MONOREPO_URL.',
                );
            }

            if (! $manager->isInstalled($moduleId)) {
                $manager->install($moduleId);
            }

            if (! $manager->isEnabled($moduleId)) {
                $manager->enable($moduleId);
            }
        }
    }

    /** @param  Closure(string): void  $warn  receives the operator-facing warning before the failure is thrown */
    public function ensureExtensions(PackageInstaller $installer, Closure $warn): void
    {
        $manager = app(ExtensionManager::class);

        foreach (self::DEMO_EXTENSIONS as $extensionId) {
            $phase = 'package retrieval';
            try {
                if ($manager->manifest($extensionId) === null) {
                    $this->installDemoPackage($installer, PackageKind::Extension, $extensionId);
                }

                if ($manager->manifest($extensionId) === null) {
                    throw new \RuntimeException('Demo extension manifest is unavailable.');
                }

                $phase = 'extension installation';
                if (! $manager->isInstalled($extensionId)) {
                    $manager->install($extensionId);
                }

                $phase = 'extension enablement';
                if (! $manager->isEnabled($extensionId)) {
                    $manager->enable($extensionId);
                }

                $phase = 'runtime activation';
                if ($manager->context($extensionId) === null) {
                    $manager->rebuildRuntime();
                }

                if ($manager->context($extensionId) === null) {
                    throw new \RuntimeException('Demo extension runtime is unavailable.');
                }
            } catch (\Exception $exception) {
                $installer->recover();
                if ($manager->isEnabled($extensionId)) {
                    $manager->disable($extensionId);
                }

                $warn('Required demo extension '.$extensionId.' could not be prepared during '.$phase
                    .'. Configure AGOVENA_OPTIONAL_PACKAGES_PATH or AGOVENA_PACKAGES_MONOREPO_URL and check the private application log.');

                throw new \RuntimeException('Required demo extension is not available: '.$extensionId, previous: $exception);
            }
        }
    }

    private function installDemoPackage(PackageInstaller $installer, PackageKind $kind, string $packageId): void
    {
        $ref = (string) config('agovena.packages.monorepo.default_ref', 'main');
        if ($ref === '' || $ref === '*') {
            $ref = 'main';
        }

        try {
            $installer->install(new PackageSource(
                kind: $kind,
                sourceType: PackageSourceType::Monorepo,
                locator: '',
                constraint: $ref,
                composerName: $packageId,
            ), expectedAgovenaId: $packageId);
        } catch (Throwable $exception) {
            throw new \RuntimeException(
                'Required demo '.strtolower($kind->value).' '.$packageId
                .' could not be prepared. The package may be missing or its installation/migrations failed.',
                previous: $exception,
            );
        }
    }
}
