<?php

declare(strict_types=1);

namespace App\Agovena\Modules;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Pricing\ProductPriceResolverRegistry;
use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Customer\CustomerAccountOverview;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\Contracts\Module;
use App\Agovena\Packages\OptionalPackagesPath;
use App\Agovena\Packages\PackageAutoload;
use App\Agovena\Packages\PackageCompatibility;
use App\Agovena\Packages\PackageMigrationRunner;
use App\Agovena\Packages\PackageStates;
use App\Agovena\Packages\QueueWorkerRestart;
use App\Models\AgovenaModule;
use App\Support\RequestMemo;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ModuleManager
{
    /** RequestMemo key of the enabled Module ids: read once per request or job, dropped on every write. */
    public const ENABLED_MEMO_KEY = 'agovena.modules.enabled';

    /** @var array<string, ModuleManifest>|null */
    private ?array $discovered = null;

    /** @var array<string, true> */
    private array $booted = [];

    private bool $modulesTableKnown = false;

    public function __construct(
        private readonly Application $app,
        private readonly AdminRegistrar $admin,
        private readonly ProductCapabilityRegistry $capabilities,
        private readonly CustomerAccountNav $customerAccountNav,
        private readonly CustomerAccountOverview $customerAccountOverview,
        private readonly Dispatcher $events,
        private readonly PackageAutoload $autoload,
        private readonly PackageMigrationRunner $migrations,
        private readonly PackageCompatibility $compatibility,
    ) {}

    public function refresh(): void
    {
        $this->discovered = null;
        $this->booted = [];
        $this->forgetEnabled();
    }

    /**
     * Drop the enabled ids this request remembers. Model saves and deletes do this on their own;
     * query builder writes to agovena_modules must call it.
     */
    public function forgetEnabled(): void
    {
        $this->app->make(RequestMemo::class)->forget(self::ENABLED_MEMO_KEY);
    }

    /**
     * @return list<ModuleManifest>
     */
    public function discover(): array
    {
        return array_values($this->discoveredMap());
    }

    public function manifest(string $moduleId): ?ModuleManifest
    {
        return $this->discoveredMap()[$moduleId] ?? null;
    }

    public function isEnabled(string $moduleId): bool
    {
        return in_array($moduleId, $this->enabledIds(), true);
    }

    /**
     * Ids of every enabled Module, read once per request or queue job.
     *
     * @return list<string>
     */
    public function enabledIds(): array
    {
        if (! $this->modulesTableReady()) {
            return [];
        }

        return $this->app->make(RequestMemo::class)->remember(self::ENABLED_MEMO_KEY, function (): array {
            /** @var list<string> $ids module_id is a non-null string column and pluck() returns a sequential list. */
            $ids = AgovenaModule::query()->where('enabled', true)->orderBy('module_id')->pluck('module_id')->all();

            return $ids;
        });
    }

    public function isInstalled(string $moduleId): bool
    {
        if (! $this->modulesTableReady()) {
            return false;
        }

        return AgovenaModule::query()->where('module_id', $moduleId)->exists();
    }

    /**
     * Install state of every Module in one query, for screens that check many Modules.
     *
     * @return PackageStates<AgovenaModule>
     */
    public function states(): PackageStates
    {
        if (! $this->modulesTableReady()) {
            return new PackageStates([]);
        }

        /** @var array<string, AgovenaModule> $records */
        $records = AgovenaModule::query()->get()->keyBy('module_id')->all();

        return new PackageStates($records);
    }

    /**
     * Boot providers + Module::register for every enabled module.
     */
    public function bootEnabled(): void
    {
        if (! $this->modulesTableReady()) {
            return;
        }

        // Discovery also registers each package's autoloading, which code and static analysis
        // rely on even when the package is disabled; keep it before the enabled check.
        $manifests = $this->discover();
        // One read for the whole pass, shared with the rest of the request.
        $enabled = array_flip($this->enabledIds());

        foreach ($manifests as $manifest) {
            if (! isset($enabled[$manifest->id])) {
                continue;
            }

            // An enabled Module that this Core cannot run stays enabled but is not booted
            // until it is updated, exactly as if it were temporarily disabled.
            if ($this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena) !== null) {
                continue;
            }

            try {
                $this->assertDependencies($manifest, requireEnabled: true);
            } catch (ValidationException) {
                $this->disablePersisted($manifest->id);

                continue;
            }

            $this->bootManifest($manifest);
        }
    }

    public function install(string $moduleId, ?string $migrationJournal = null): AgovenaModule
    {
        $manifest = $this->requireManifest($moduleId);
        $this->assertCompatible($manifest);
        $this->assertDependencies($manifest, requireEnabled: false);

        $row = AgovenaModule::query()->firstOrNew(['module_id' => $moduleId]);
        $row->version = $manifest->version;
        $row->installed_at ??= now();
        $row->enabled = false;
        $row->save();

        try {
            $this->runModuleMigrations($manifest, $migrationJournal);
        } catch (\Throwable $exception) {
            $row->delete();
            throw $exception;
        }

        return $row->fresh() ?? $row;
    }

    public function enable(string $moduleId): AgovenaModule
    {
        $manifest = $this->requireManifest($moduleId);
        $this->assertCompatible($manifest);
        $this->assertDependencies($manifest, requireEnabled: true);

        $row = AgovenaModule::query()->where('module_id', $moduleId)->first();
        if ($row === null) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.install_before_enable', ['module' => $moduleId]),
            ]);
        }

        $this->runModuleMigrations($manifest);

        $row->enabled = true;
        $row->version = $manifest->version;
        $row->enabled_at = now();
        $row->disabled_at = null;
        $row->save();

        $this->bootManifest($manifest);
        $this->app->make(QueueWorkerRestart::class)->afterPackageChange();

        return $row->fresh() ?? $row;
    }

    /**
     * Disable removes the module from the runtime. Data/tables are preserved.
     */
    public function disable(string $moduleId): AgovenaModule
    {
        $row = AgovenaModule::query()->where('module_id', $moduleId)->firstOrFail();
        $moduleIds = $this->dependentModuleIds($moduleId);
        $disabledAt = now();

        // Also after a rollback: reads inside the transaction may have remembered rows that never landed.
        try {
            DB::transaction(function () use ($moduleIds, $disabledAt): void {
                AgovenaModule::query()
                    ->whereIn('module_id', $moduleIds)
                    ->where('enabled', true)
                    ->update([
                        'enabled' => false,
                        'disabled_at' => $disabledAt,
                        'updated_at' => $disabledAt,
                    ]);
                $this->forgetEnabled();

                $this->app->make(ExtensionManager::class)
                    ->disableForModules($moduleIds, $disabledAt);
            });
        } finally {
            $this->forgetEnabled();
        }
        $this->app->make(QueueWorkerRestart::class)->afterPackageChange();

        return $row->fresh() ?? $row;
    }

    /**
     * Apply pending migrations for every installed Module (enabled or disabled).
     * Used by `agovena:upgrade` so pulled Module schema changes land without enable/disable.
     */
    public function migrateInstalled(): void
    {
        if (! $this->modulesTableReady()) {
            return;
        }

        $this->migrations->reconcile();

        foreach ($this->discover() as $manifest) {
            if (! $this->isInstalled($manifest->id)) {
                continue;
            }

            $this->runModuleMigrations($manifest);
        }
    }

    /**
     * Explicit uninstall marker. Does not drop module tables by default.
     */
    public function uninstall(string $moduleId, bool $purgeData = false): void
    {
        if ($purgeData) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.purge_not_implemented'),
            ]);
        }

        $row = AgovenaModule::query()->where('module_id', $moduleId)->first();
        if ($row === null) {
            return;
        }

        if ($row->enabled) {
            $this->disable($moduleId);
        }

        $row->delete();
    }

    /**
     * @param  PackageStates<AgovenaModule>|null  $states  A snapshot from states() to read the record from instead of querying it.
     * @return array{manifest: ModuleManifest, record: AgovenaModule|null, enabled: bool, installed: bool, compatible: bool, compatibility_error: string|null}
     */
    public function status(string $moduleId, ?PackageStates $states = null): array
    {
        $manifest = $this->requireManifest($moduleId);
        $record = match (true) {
            $states !== null => $states->record($moduleId),
            $this->modulesTableReady() => AgovenaModule::query()->where('module_id', $moduleId)->first(),
            default => null,
        };

        $compatible = true;
        $compatibilityError = null;
        try {
            $this->assertCompatible($manifest);
        } catch (ValidationException $e) {
            $compatible = false;
            $compatibilityError = $e->errors()['module'][0] ?? $e->getMessage();
        }

        return [
            'manifest' => $manifest,
            'record' => $record,
            'enabled' => $record?->enabled === true,
            'installed' => $record !== null,
            'compatible' => $compatible,
            'compatibility_error' => $compatibilityError,
        ];
    }

    private function bootManifest(ModuleManifest $manifest): void
    {
        if (isset($this->booted[$manifest->id])) {
            return;
        }

        if (! class_exists($manifest->provider)) {
            throw new RuntimeException("Module provider [{$manifest->provider}] not found for [{$manifest->id}].");
        }

        if (! $this->app->providerIsLoaded($manifest->provider)) {
            $this->app->register($manifest->provider);
        }

        $module = $this->resolveModuleInstance($manifest);
        $context = new ModuleContext(
            $this->admin,
            $this->capabilities,
            $this->app->make(ProductPriceResolverRegistry::class),
            $this->customerAccountNav,
            $this->customerAccountOverview,
            $this->events,
            $manifest->id,
        );
        $module->register($context);

        $this->booted[$manifest->id] = true;
    }

    private function resolveModuleInstance(ModuleManifest $manifest): Module
    {
        $providerClass = $manifest->provider;
        if (is_a($providerClass, Module::class, true)) {
            /** @var Module $module */
            $module = $this->app->make($providerClass);

            return $module;
        }

        $provider = $this->app->getProvider($providerClass);
        if ($provider !== null && method_exists($provider, 'module')) {
            $module = $provider->module();
            if ($module instanceof Module) {
                return $module;
            }
        }

        throw new RuntimeException("Unable to resolve Module contract for [{$manifest->id}].");
    }

    private function runModuleMigrations(ModuleManifest $manifest, ?string $migrationJournal = null): void
    {
        $this->migrations->run($manifest->id, $manifest->path, $migrationJournal);
    }

    private function assertDependencies(ModuleManifest $manifest, bool $requireEnabled): void
    {
        foreach ($manifest->dependencies as $dependency) {
            if ($this->manifest($dependency) === null) {
                throw ValidationException::withMessages([
                    'module' => __('admin.modules.missing_dependency', [
                        'module' => $manifest->id,
                        'dependency' => $dependency,
                    ]),
                ]);
            }

            if ($requireEnabled && ! $this->isEnabled($dependency)) {
                throw ValidationException::withMessages([
                    'module' => __('admin.modules.dependency_disabled', [
                        'module' => $manifest->id,
                        'dependency' => $dependency,
                    ]),
                ]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function dependentModuleIds(string $moduleId): array
    {
        $ids = [$moduleId];

        do {
            $changed = false;
            foreach ($this->discover() as $manifest) {
                if (in_array($manifest->id, $ids, true)) {
                    continue;
                }

                if (array_intersect($manifest->dependencies, $ids) === []) {
                    continue;
                }

                $ids[] = $manifest->id;
                $changed = true;
            }
        } while ($changed);

        return $ids;
    }

    private function disablePersisted(string $moduleId): void
    {
        $now = now();

        AgovenaModule::query()
            ->where('module_id', $moduleId)
            ->where('enabled', true)
            ->update([
                'enabled' => false,
                'disabled_at' => $now,
                'updated_at' => $now,
            ]);
        $this->forgetEnabled();
    }

    private function requireManifest(string $moduleId): ModuleManifest
    {
        $manifest = $this->manifest($moduleId);
        if ($manifest === null) {
            throw ValidationException::withMessages([
                'module' => __('admin.modules.not_found', ['module' => $moduleId]),
            ]);
        }

        return $manifest;
    }

    private function assertCompatible(ModuleManifest $manifest): void
    {
        $problem = $this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
        if ($problem !== null) {
            throw ValidationException::withMessages(['module' => $problem]);
        }
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function discoveredMap(): array
    {
        if ($this->discovered !== null) {
            return $this->discovered;
        }

        $this->discovered = [];
        foreach ($this->scanRoots() as $root) {
            if (! is_dir($root)) {
                continue;
            }

            foreach (File::directories($root) as $directory) {
                $file = $directory.DIRECTORY_SEPARATOR.'module.json';
                if (! is_file($file)) {
                    continue;
                }

                /** @var array<string, mixed>|null $data */
                $data = json_decode((string) File::get($file), true);
                if (! is_array($data) || ! isset($data['id'], $data['name'], $data['provider'])) {
                    continue;
                }

                $manifest = ModuleManifest::fromArray($data, $directory);
                if (isset($this->discovered[$manifest->id])) {
                    continue;
                }

                $this->autoload->register($manifest->path, $this->autoloadMap($manifest));
                $this->discovered[$manifest->id] = $manifest;
            }
        }

        return $this->discovered;
    }

    /**
     * @return list<string>
     */
    private function scanRoots(): array
    {
        $roots = [storage_path('app/packages/modules')];

        $optionalRoot = OptionalPackagesPath::modulesRoot();
        if ($optionalRoot !== null) {
            $roots[] = $optionalRoot;
        }

        foreach (config('agovena.packages.extra_module_paths', []) as $path) {
            if (is_string($path) && $path !== '') {
                $roots[] = $path;
            }
        }

        return $roots;
    }

    /**
     * @return array<string, string>
     */
    private function autoloadMap(ModuleManifest $manifest): array
    {
        if ($manifest->autoloadPsr4 !== []) {
            return $manifest->autoloadPsr4;
        }

        $ns = substr($manifest->provider, 0, (int) strrpos($manifest->provider, '\\') + 1);
        $src = is_dir($manifest->path.DIRECTORY_SEPARATOR.'src') ? 'src/' : '';

        return $ns !== '' ? [$ns => $src] : [];
    }

    /**
     * The table check runs on every Module question, up to dozens of times per page (an
     * information_schema lookup on MariaDB). Only a positive answer is remembered: once the table
     * exists it stays for the life of the process, while "not yet" is asked again after install.
     */
    private function modulesTableReady(): bool
    {
        if ($this->modulesTableKnown) {
            return true;
        }

        try {
            return $this->modulesTableKnown = Schema::hasTable('agovena_modules');
        } catch (\Throwable) {
            return false;
        }
    }
}
