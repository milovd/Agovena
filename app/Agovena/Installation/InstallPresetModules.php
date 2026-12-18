<?php

declare(strict_types=1);

namespace App\Agovena\Installation;

use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Store\StorePresetCatalog;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Downloads the Modules that the chosen store presets need and that are not on this server yet,
 * from the Agovena package repository, the way `agovena:package-install --presets` does. The web
 * installer needs this on a new server: the server installer leaves the choice of presets to it.
 */
final class InstallPresetModules
{
    public function __construct(
        private readonly StorePresetCatalog $catalog,
        private readonly ModuleManager $modules,
        private readonly PackageInstaller $installer,
        private readonly MonorepoDefaultRef $defaultRef,
    ) {}

    /**
     * @param  list<string>  $presetIds
     * @return list<string> the Modules that were downloaded
     */
    public function handle(array $presetIds): array
    {
        $downloaded = [];
        foreach ($this->catalog->moduleIdsFor($presetIds) as $moduleId) {
            if ($this->modules->manifest($moduleId) !== null) {
                continue;
            }

            try {
                $this->installer->install(new PackageSource(
                    kind: PackageKind::Module,
                    sourceType: PackageSourceType::Monorepo,
                    locator: '',
                    constraint: $this->defaultRef->current(),
                    composerName: $moduleId,
                ), expectedAgovenaId: $moduleId);
            } catch (ValidationException $e) {
                $first = collect($e->errors())->flatten()->first();
                throw InstallationException::presetModuleUnavailable($moduleId, is_string($first) ? $first : $e->getMessage());
            } catch (Throwable $e) {
                report($e);
                throw InstallationException::presetModuleUnavailable($moduleId, $e->getMessage());
            }

            $this->modules->refresh();
            $downloaded[] = $moduleId;
        }

        return $downloaded;
    }
}
