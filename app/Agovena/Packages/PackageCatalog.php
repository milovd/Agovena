<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionManifest;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Modules\ModuleManifest;
use App\Enums\PackageKind;
use App\Enums\PackageLifecycle;
use App\Enums\PackageSourceType;
use App\Models\AgovenaExtension;
use App\Models\AgovenaModule;
use App\Models\AgovenaPackage;

final class PackageCatalog
{
    /**
     * @var list<array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ModuleManifest|ExtensionManifest
     * }>|null
     */
    private ?array $moduleRows = null;

    /**
     * @var list<array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ExtensionManifest
     * }>|null
     */
    private ?array $extensionRows = null;

    /** @var array<string, array<string, AgovenaPackage>> Keyed by package kind, then package id. */
    private array $packageRecords = [];

    public function __construct(
        private readonly ModuleManager $modules,
        private readonly ExtensionManager $extensions,
        private readonly PackageInstaller $installer,
        private readonly MonorepoRemoteCatalog $monorepo,
        private readonly PackageCompatibility $compatibility,
    ) {}

    /**
     * @return list<array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ModuleManifest|ExtensionManifest
     * }>
     */
    public function modules(): array
    {
        if ($this->moduleRows !== null) {
            return $this->moduleRows;
        }

        $rows = [];
        $seen = [];
        // One read of install state and package records for the whole list, not one per Module.
        $states = $this->modules->states();
        $packages = $this->packageRows(PackageKind::Module);

        foreach ($this->modules->discover() as $manifest) {
            $seen[$manifest->id] = true;
            $rows[] = $this->moduleRow($manifest, $states, $packages[$manifest->id] ?? null);
        }

        foreach ($this->monorepo->entries(PackageKind::Module) as $entry) {
            if (isset($seen[$entry['key']])) {
                continue;
            }

            try {
                $manifest = $this->monorepo->moduleManifest($entry['key']);
            } catch (\Throwable) {
                continue;
            }

            if (isset($seen[$manifest->id])) {
                continue;
            }

            $seen[$manifest->id] = true;
            $rows[] = $this->remoteModuleRow($entry['key'], $manifest);
        }

        return $this->moduleRows = $rows;
    }

    public function refreshAvailableVersions(?string $ref = null): void
    {
        $this->monorepo->syncAvailableVersions($ref);
        $this->moduleRows = null;
        $this->extensionRows = null;
        $this->packageRecords = [];
    }

    /**
     * @return list<array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ExtensionManifest
     * }>
     */
    public function extensions(): array
    {
        if ($this->extensionRows !== null) {
            return $this->extensionRows;
        }

        $rows = [];
        $seen = [];
        // One read of install state and package records for the whole list, not one per Extension.
        $states = $this->extensions->states();
        $packages = $this->packageRows(PackageKind::Extension);

        foreach ($this->extensions->discover() as $manifest) {
            $seen[$manifest->id] = true;
            $rows[] = $this->extensionRow($manifest, $states, $packages[$manifest->id] ?? null);
        }

        foreach ($this->monorepo->entries(PackageKind::Extension) as $entry) {
            if (isset($seen[$entry['key']])) {
                continue;
            }

            try {
                $manifest = $this->monorepo->extensionManifest($entry['key']);
            } catch (\Throwable) {
                continue;
            }

            if (isset($seen[$manifest->id])) {
                continue;
            }

            $seen[$manifest->id] = true;
            $rows[] = $this->remoteExtensionRow($entry['key'], $manifest);
        }

        return $this->extensionRows = $rows;
    }

    /**
     * @param  PackageStates<AgovenaModule>  $states
     * @return array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ModuleManifest
     * }
     */
    private function moduleRow(ModuleManifest $manifest, PackageStates $states, ?AgovenaPackage $package): array
    {
        $status = $this->modules->status($manifest->id, $states);
        $problem = $this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
        $compatible = $problem === null;

        return [
            'kind' => PackageKind::Module,
            'id' => $manifest->id,
            'name' => $manifest->name,
            'version' => $manifest->version,
            'description' => $manifest->description,
            'source' => $this->resolvedSource($package),
            'composer_name' => $this->monorepoKey($package, $manifest->id),
            'lifecycle' => $this->lifecycle(
                installed: $status['installed'],
                enabled: $status['enabled'],
                wasDisabled: $status['record']?->disabled_at !== null,
                compatible: $compatible,
                updateAvailable: $package !== null && $this->installer->hasUpdate($package),
            ),
            'compatible' => $compatible,
            'compatibility_error' => $problem,
            'installed' => $status['installed'],
            'enabled' => $status['enabled'],
            'is_bundled' => false,
            'can_purge' => $this->canPurge($package),
            'on_disk' => true,
            'monorepo_key' => $this->monorepoKey($package, $manifest->id),
            'manifest' => $manifest,
        ];
    }

    /**
     * @return array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ModuleManifest
     * }
     */
    private function remoteModuleRow(string $packageKey, ModuleManifest $manifest): array
    {
        $problem = $this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
        $compatible = $problem === null;

        return [
            'kind' => PackageKind::Module,
            'id' => $manifest->id,
            'name' => $manifest->name,
            'version' => $manifest->version,
            'description' => $manifest->description,
            'source' => PackageSourceType::Monorepo,
            'composer_name' => $packageKey,
            'lifecycle' => $compatible ? PackageLifecycle::Available : PackageLifecycle::Incompatible,
            'compatible' => $compatible,
            'compatibility_error' => $problem,
            'installed' => false,
            'enabled' => false,
            'is_bundled' => false,
            'can_purge' => false,
            'on_disk' => false,
            'monorepo_key' => $packageKey,
            'manifest' => $manifest,
        ];
    }

    /**
     * @param  PackageStates<AgovenaExtension>  $states
     * @return array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ExtensionManifest
     * }
     */
    private function extensionRow(ExtensionManifest $manifest, PackageStates $states, ?AgovenaPackage $package): array
    {
        $status = $this->extensions->status($manifest->id, $states);
        $compatible = $status['compatible'];

        return [
            'kind' => PackageKind::Extension,
            'id' => $manifest->id,
            'name' => $manifest->name,
            'version' => $manifest->version,
            'description' => $manifest->description,
            'source' => $this->resolvedSource($package),
            'composer_name' => $this->monorepoKey($package, $manifest->id),
            'lifecycle' => $this->lifecycle(
                installed: $status['installed'],
                enabled: $status['enabled'],
                wasDisabled: $status['record']?->disabled_at !== null,
                compatible: $compatible,
                updateAvailable: $package !== null && $this->installer->hasUpdate($package),
            ),
            'compatible' => $compatible,
            'compatibility_error' => $status['compatibility_error'],
            'installed' => $status['installed'],
            'enabled' => $status['enabled'],
            'is_bundled' => false,
            'can_purge' => $this->canPurge($package),
            'on_disk' => true,
            'monorepo_key' => $this->monorepoKey($package, $manifest->id),
            'manifest' => $manifest,
        ];
    }

    /**
     * @return array{
     *     kind: PackageKind,
     *     id: string,
     *     name: string,
     *     version: string,
     *     description: string,
     *     source: PackageSourceType,
     *     composer_name: string|null,
     *     lifecycle: PackageLifecycle,
     *     compatible: bool,
     *     compatibility_error: string|null,
     *     installed: bool,
     *     enabled: bool,
     *     is_bundled: bool,
     *     can_purge: bool,
     *     on_disk: bool,
     *     monorepo_key: string|null,
     *     manifest: ExtensionManifest
     * }
     */
    private function remoteExtensionRow(string $packageKey, ExtensionManifest $manifest): array
    {
        $problem = $this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
        $compatible = $problem === null;

        return [
            'kind' => PackageKind::Extension,
            'id' => $manifest->id,
            'name' => $manifest->name,
            'version' => $manifest->version,
            'description' => $manifest->description,
            'source' => PackageSourceType::Monorepo,
            'composer_name' => $packageKey,
            'lifecycle' => $compatible ? PackageLifecycle::Available : PackageLifecycle::Incompatible,
            'compatible' => $compatible,
            'compatibility_error' => $problem,
            'installed' => false,
            'enabled' => false,
            'is_bundled' => false,
            'can_purge' => false,
            'on_disk' => false,
            'monorepo_key' => $packageKey,
            'manifest' => $manifest,
        ];
    }

    /**
     * The package records of one kind, read once per catalog (the Admin package screens reuse them).
     *
     * @return array<string, AgovenaPackage> Keyed by package id.
     */
    public function packageRecords(PackageKind $kind): array
    {
        return $this->packageRows($kind);
    }

    /**
     * @return array<string, AgovenaPackage> Keyed by package id.
     */
    private function packageRows(PackageKind $kind): array
    {
        if (! isset($this->packageRecords[$kind->value])) {
            /** @var array<string, AgovenaPackage> $rows */
            $rows = AgovenaPackage::query()->where('kind', $kind)->get()->keyBy('agovena_id')->all();
            $this->packageRecords[$kind->value] = $rows;
        }

        return $this->packageRecords[$kind->value];
    }

    private function monorepoKey(?AgovenaPackage $package, string $fallback): string
    {
        if ($package === null) {
            return $fallback;
        }

        return $package->composer_name ?? $fallback;
    }

    private function resolvedSource(?AgovenaPackage $package): PackageSourceType
    {
        if ($package instanceof AgovenaPackage) {
            return $package->source_type;
        }

        return OptionalPackagesPath::root() !== null
            ? PackageSourceType::Path
            : PackageSourceType::Monorepo;
    }

    private function lifecycle(bool $installed, bool $enabled, bool $wasDisabled, bool $compatible, bool $updateAvailable): PackageLifecycle
    {
        // An update is the way out of an incompatible install, so offer it first.
        if ($updateAvailable) {
            return PackageLifecycle::UpdateAvailable;
        }
        if (! $compatible) {
            return PackageLifecycle::Incompatible;
        }
        if ($enabled) {
            return PackageLifecycle::Enabled;
        }
        if ($wasDisabled) {
            return PackageLifecycle::Disabled;
        }
        if ($installed) {
            return PackageLifecycle::Installed;
        }

        return PackageLifecycle::Available;
    }

    private function canPurge(?AgovenaPackage $package): bool
    {
        if ($package === null || $package->is_bundled) {
            return false;
        }

        return in_array($package->source_type, [
            PackageSourceType::Monorepo,
            PackageSourceType::Zip,
            PackageSourceType::Composer,
            PackageSourceType::Vcs,
        ], true);
    }
}
