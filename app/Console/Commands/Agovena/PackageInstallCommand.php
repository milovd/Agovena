<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Store\StorePresetCatalog;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Installs first-party Modules and Extensions from the configured package repository, the same
 * way Admin > Modules and Admin > Extensions do. Meant for server setup (the installer script) and
 * automation. Packages that are already installed are left as they are, so a second run is safe.
 */
#[Signature('agovena:package-install
    {packages?* : Package ids from the package repository, for example downloads or mollie}
    {--presets= : Also install the Modules these store presets need (comma-separated, for example digital,hosting)}
    {--enable : Enable each package after it is installed}
    {--list : List the package ids that can be installed and exit}
')]
#[Description('Install Modules and Extensions from the Agovena package repository')]
final class PackageInstallCommand extends Command
{
    public function handle(
        PackageInstaller $installer,
        MonorepoPackageMap $map,
        MonorepoDefaultRef $defaultRef,
        StorePresetCatalog $presets,
        ModuleManager $modules,
        ExtensionManager $extensions,
    ): int {
        if ((bool) $this->option('list')) {
            return $this->listPackages();
        }

        $ids = $this->requestedIds($presets);
        if ($ids === null) {
            return self::FAILURE;
        }

        if ($ids === []) {
            $this->info('No packages requested.');

            return self::SUCCESS;
        }

        $kinds = [];
        foreach ($ids as $id) {
            try {
                $kinds[$id] = $map->resolve($id)['kind'];
            } catch (ValidationException $e) {
                $this->error($this->firstMessage($e));

                return self::FAILURE;
            }
        }

        $ref = $defaultRef->current();
        $this->line(sprintf('Package repository ref: %s', $ref));
        if ($defaultRef->currentIsMoving()) {
            $this->warn(sprintf(
                '%s is a branch: its files can change between two installs. Use it for development only; a production store sets AGOVENA_PACKAGES_MONOREPO_REF=v%s.',
                $ref,
                (string) config('agovena.version'),
            ));
        }

        $failed = 0;
        foreach ($kinds as $id => $kind) {
            $label = strtolower($kind->value).' '.$id;

            try {
                $installed = $kind === PackageKind::Module ? $modules->isInstalled($id) : $extensions->isInstalled($id);
                if ($installed) {
                    $this->line(sprintf('Already installed: %s', $label));
                } else {
                    $installer->install(new PackageSource(
                        kind: $kind,
                        sourceType: PackageSourceType::Monorepo,
                        locator: '',
                        constraint: $ref,
                        composerName: $id,
                    ), expectedAgovenaId: $id);
                    $this->info(sprintf('Installed: %s', $label));
                }

                if ((bool) $this->option('enable')) {
                    $enabled = $kind === PackageKind::Module ? $modules->isEnabled($id) : $extensions->isEnabled($id);
                    if (! $enabled) {
                        $kind === PackageKind::Module ? $modules->enable($id) : $extensions->enable($id);
                        $this->info(sprintf('Enabled: %s', $label));
                    }
                }
            } catch (ValidationException $e) {
                $failed++;
                $this->error(sprintf('Could not install %s: %s', $label, $this->firstMessage($e)));
            } catch (Throwable $e) {
                $failed++;
                report($e);
                $this->error(sprintf('Could not install %s: %s', $label, $e->getMessage()));
            }
        }

        if ($failed > 0) {
            $this->error(sprintf('%d of %d package(s) failed. Details are in the application log.', $failed, count($kinds)));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>|null Null when an option is invalid.
     */
    private function requestedIds(StorePresetCatalog $presets): ?array
    {
        $ids = [];
        foreach ($this->argument('packages') as $id) {
            foreach (explode(',', (string) $id) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $ids[] = $part;
                }
            }
        }

        $rawPresets = $this->option('presets');
        if (is_string($rawPresets) && trim($rawPresets) !== '') {
            $presetIds = [];
            foreach (explode(',', $rawPresets) as $presetId) {
                $presetId = trim($presetId);
                if ($presetId === '') {
                    continue;
                }
                if ($presets->find($presetId) === null) {
                    $this->error(sprintf('Unknown store preset: %s', $presetId));

                    return null;
                }
                $presetIds[] = $presetId;
            }

            array_push($ids, ...$presets->moduleIdsFor($presetIds));
        }

        return array_values(array_unique($ids));
    }

    private function listPackages(): int
    {
        $packages = config('agovena.packages.monorepo.packages', []);
        $rows = [];
        foreach (is_array($packages) ? $packages : [] as $id => $entry) {
            if (is_array($entry)) {
                $rows[] = [(string) $id, (string) ($entry['kind'] ?? '')];
            }
        }

        $this->table(['Package', 'Kind'], $rows);

        return self::SUCCESS;
    }

    private function firstMessage(ValidationException $e): string
    {
        $first = collect($e->errors())->flatten()->first();

        return is_string($first) ? $first : $e->getMessage();
    }
}
