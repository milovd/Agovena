<?php

declare(strict_types=1);

namespace App\Agovena\Store;

use App\Agovena\Audit\PackageAuditTrail;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\PackageKind;
use Illuminate\Validation\ValidationException;

final class ApplyStorePresets
{
    public function __construct(
        private readonly StorePresetCatalog $catalog,
        private readonly ModuleManager $modules,
        private readonly SettingsRepository $settings,
        private readonly SyncRegisteredPermissions $syncPermissions,
        private readonly PackageAuditTrail $audit,
    ) {}

    /**
     * Enable the union of selected preset bundles and individually selected Modules.
     * Presets are only a UI composition layer; ModuleManager remains the source of truth.
     *
     * @param  list<string>  $presetIds
     * @param  list<string>  $customModuleIds
     * @return list<string> Enabled module ids from this apply
     */
    public function handle(array $presetIds, array $customModuleIds = []): array
    {
        $selectedPresets = $this->validPresetIds($presetIds);
        $selectedCustomModules = $this->validModuleIds($customModuleIds);
        $selectedModules = array_values(array_unique(array_merge(
            $this->catalog->moduleIdsFor($selectedPresets),
            $selectedCustomModules,
        )));

        $this->settings->set('store', 'presets', $selectedPresets);
        $this->settings->set('store', 'custom_modules', $selectedCustomModules);

        $enabled = [];
        foreach ($selectedModules as $moduleId) {
            if ($this->modules->manifest($moduleId) === null) {
                continue;
            }
            $this->installAndEnable($moduleId, ['presets' => $selectedPresets]);
            $enabled[] = $moduleId;
        }

        if ($enabled !== []) {
            ($this->syncPermissions)(force: true);
        }

        return $enabled;
    }

    /**
     * Add one preset to the store setup and install/enable only its missing Modules.
     * Existing presets and already-enabled Modules are left untouched.
     *
     * @param  list<string>  $existingPresetIds
     * @param  list<string>  $customModuleIds
     * @return list<string> Newly enabled module ids from this preset
     */
    public function installPreset(string $presetId, array $existingPresetIds, array $customModuleIds = []): array
    {
        $preset = $this->catalog->find($presetId);
        if ($preset === null) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.preset_not_found'),
            ]);
        }

        $selectedPresets = $this->validPresetIds(array_values(array_unique([...$existingPresetIds, $presetId])));
        $selectedCustomModules = $this->validModuleIds($customModuleIds);
        $this->settings->set('store', 'presets', $selectedPresets);
        $this->settings->set('store', 'custom_modules', $selectedCustomModules);

        if ($preset->isCustom || $preset->moduleIds === []) {
            return [];
        }

        $enabled = [];
        foreach ($preset->moduleIds as $moduleId) {
            if ($this->modules->manifest($moduleId) === null) {
                continue;
            }

            if ($this->modules->isEnabled($moduleId)) {
                continue;
            }

            $this->installAndEnable($moduleId, ['preset' => $presetId]);
            $enabled[] = $moduleId;
        }

        if ($enabled !== []) {
            ($this->syncPermissions)(force: true);
        }

        return $enabled;
    }

    /**
     * Install and enable a single Module outside preset bundles.
     * Registers it under the custom setup without touching other Modules.
     *
     * @param  list<string>  $existingPresetIds
     * @param  list<string>  $customModuleIds
     */
    public function installCustomModule(string $moduleId, array $existingPresetIds, array $customModuleIds = []): bool
    {
        if ($this->modules->manifest($moduleId) === null) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.not_found', ['module' => $moduleId]),
            ]);
        }

        $custom = $this->validModuleIds([...$customModuleIds, $moduleId]);
        $presets = $this->validPresetIds(array_values(array_unique([...$existingPresetIds, 'custom'])));

        $this->settings->set('store', 'custom_modules', $custom);
        $this->settings->set('store', 'presets', $presets);

        if ($this->modules->isEnabled($moduleId)) {
            return false;
        }

        $this->installAndEnable($moduleId, ['preset' => 'custom']);
        ($this->syncPermissions)(force: true);

        return true;
    }

    /**
     * Remove one preset from the store setup and disable Modules no longer required
     * by remaining presets or custom selections.
     *
     * @param  list<string>  $existingPresetIds
     * @param  list<string>  $customModuleIds
     * @return list<string> Disabled module ids
     */
    public function uninstallPreset(string $presetId, array $existingPresetIds, array $customModuleIds = []): array
    {
        $preset = $this->catalog->find($presetId);
        if ($preset === null) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.preset_not_found'),
            ]);
        }

        $remainingPresets = $this->validPresetIds(array_values(array_filter(
            $existingPresetIds,
            fn (string $id): bool => $id !== $presetId,
        )));

        $remainingCustomModules = $preset->isCustom
            ? []
            : $this->validModuleIds($customModuleIds);

        $stillNeeded = array_flip(array_values(array_unique(array_merge(
            $this->catalog->moduleIdsFor(array_values(array_filter(
                $remainingPresets,
                fn (string $id): bool => $id !== 'custom',
            ))),
            $remainingCustomModules,
        ))));

        $moduleIdsToProcess = $preset->isCustom ? $customModuleIds : $preset->moduleIds;

        $disabled = [];
        foreach ($moduleIdsToProcess as $moduleId) {
            if (isset($stillNeeded[$moduleId])) {
                continue;
            }

            if (! $this->modules->isEnabled($moduleId)) {
                continue;
            }

            $record = $this->modules->disable($moduleId);
            $this->audit->record('package.disabled', PackageKind::Module, $moduleId, $record, ['preset' => $presetId]);
            $disabled[] = $moduleId;
        }

        $this->settings->set('store', 'presets', $remainingPresets);
        $this->settings->set('store', 'custom_modules', $remainingCustomModules);

        if ($disabled !== []) {
            ($this->syncPermissions)(force: true);
        }

        return $disabled;
    }

    /**
     * @param  array<string, mixed>  $auditContext  Which preset choice caused the change
     */
    private function installAndEnable(string $moduleId, array $auditContext): void
    {
        if (! $this->modules->isInstalled($moduleId)) {
            $record = $this->modules->install($moduleId);
            $this->audit->record('package.installed', PackageKind::Module, $moduleId, $record, $auditContext);
        }

        $record = $this->modules->enable($moduleId);
        $this->audit->record('package.enabled', PackageKind::Module, $moduleId, $record, $auditContext);
    }

    /** @return list<string> */
    public function selected(): array
    {
        $stored = $this->settings->get('store', 'presets', []);
        if (! is_array($stored)) {
            return [];
        }

        return array_values(array_filter(
            $stored,
            fn (mixed $id): bool => is_string($id) && $this->catalog->find($id) !== null,
        ));
    }

    /** @return list<string> */
    public function selectedModules(): array
    {
        $stored = $this->settings->get('store', 'custom_modules', []);

        return is_array($stored) ? $this->validModuleIds($stored) : [];
    }

    /**
     * @param  list<string>  $presetIds
     * @return list<string>
     */
    private function validPresetIds(array $presetIds): array
    {
        $selected = [];
        foreach ($presetIds as $id) {
            if ($this->catalog->find($id) !== null) {
                $selected[] = $id;
            }
        }

        return array_values(array_unique($selected));
    }

    /**
     * @param  array<mixed>  $moduleIds
     * @return list<string>
     */
    private function validModuleIds(array $moduleIds): array
    {
        $selected = [];
        foreach ($moduleIds as $moduleId) {
            if (! is_string($moduleId) || $this->modules->manifest($moduleId) === null) {
                continue;
            }

            $selected[] = $moduleId;
        }

        return array_values(array_unique($selected));
    }
}
