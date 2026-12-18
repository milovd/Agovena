<?php

declare(strict_types=1);

namespace App\Agovena\Extensions;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Checkout\CartRequirementComposer;
use App\Agovena\Extensions\Contracts\Extension;
use App\Agovena\Invoices\InvoiceDocumentView;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\OptionalPackagesPath;
use App\Agovena\Packages\PackageAutoload;
use App\Agovena\Packages\PackageCompatibility;
use App\Agovena\Packages\PackageMigrationRunner;
use App\Agovena\Packages\PackageStates;
use App\Agovena\Packages\QueueWorkerRestart;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Shipping\ShippingCarrierRegistry;
use App\Models\AgovenaExtension;
use App\Support\RequestMemo;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ExtensionManager
{
    /** RequestMemo key of the enabled Extension ids: read once per request or job, dropped on every write. */
    public const ENABLED_MEMO_KEY = 'agovena.extensions.enabled';

    /** @var list<string> */
    /** @var array<string, ExtensionManifest>|null */
    private ?array $discovered = null;

    /** @var array<string, true> */
    private array $booted = [];

    private bool $extensionsTableKnown = false;

    /** @var array<string, ExtensionContext> */
    private array $contexts = [];

    public function __construct(
        private readonly Application $app,
        private readonly AdminRegistrar $admin,
        private readonly PaymentGatewayRegistry $paymentGateways,
        private readonly ProvisionerRegistry $provisioners,
        private readonly ShippingCarrierRegistry $shippingCarriers,
        private readonly ExtensionSettingsRepository $settings,
        private readonly PackageAutoload $autoload,
        private readonly CartRequirementComposer $cartRequirements,
        private readonly InvoiceDocumentView $invoiceDocumentView,
        private readonly ModuleManager $modules,
        private readonly PackageMigrationRunner $migrations,
        private readonly RuntimeRegistry $runtimeRegistries,
        private readonly PackageCompatibility $compatibility,
    ) {}

    public function refresh(): void
    {
        $this->discovered = null;
        $this->booted = [];
        $this->contexts = [];
        $this->forgetEnabled();
    }

    /**
     * Drop the enabled ids this request remembers. Model saves and deletes do this on their own;
     * query builder writes to agovena_extensions must call it.
     */
    public function forgetEnabled(): void
    {
        $this->app->make(RequestMemo::class)->forget(self::ENABLED_MEMO_KEY);
    }

    /**
     * @return list<ExtensionManifest>
     */
    public function discover(): array
    {
        return array_values($this->discoveredMap());
    }

    public function manifest(string $extensionId): ?ExtensionManifest
    {
        return $this->discoveredMap()[$extensionId] ?? null;
    }

    public function isEnabled(string $extensionId): bool
    {
        return in_array($extensionId, $this->enabledIds(), true);
    }

    /**
     * Ids of every enabled Extension, read once per request or queue job.
     *
     * @return list<string>
     */
    public function enabledIds(): array
    {
        if (! $this->extensionsTableReady()) {
            return [];
        }

        return $this->app->make(RequestMemo::class)->remember(self::ENABLED_MEMO_KEY, function (): array {
            /** @var list<string> $ids extension_id is a non-null string column and pluck() returns a sequential list. */
            $ids = AgovenaExtension::query()->where('enabled', true)->orderBy('extension_id')->pluck('extension_id')->all();

            return $ids;
        });
    }

    public function isInstalled(string $extensionId): bool
    {
        if (! $this->extensionsTableReady()) {
            return false;
        }

        return AgovenaExtension::query()->where('extension_id', $extensionId)->exists();
    }

    /**
     * Install state of every Extension in one query, for screens that check many Extensions.
     *
     * @return PackageStates<AgovenaExtension>
     */
    public function states(): PackageStates
    {
        if (! $this->extensionsTableReady()) {
            return new PackageStates([]);
        }

        /** @var array<string, AgovenaExtension> $records */
        $records = AgovenaExtension::query()->get()->keyBy('extension_id')->all();

        return new PackageStates($records);
    }

    public function bootEnabled(): void
    {
        if (! $this->extensionsTableReady()) {
            return;
        }

        // Discovery also registers each package's autoloading, which code and static analysis
        // rely on even when the package is disabled; keep it before the enabled check.
        $manifests = $this->discover();
        // One read for the whole pass, shared with the rest of the request.
        $enabled = array_flip($this->enabledIds());

        foreach ($manifests as $manifest) {
            if (! isset($enabled[$manifest->id]) || ! $this->canUseManifest($manifest)) {
                continue;
            }

            // An enabled Extension that this Core cannot run stays enabled but is not booted
            // until it is updated, exactly as if it were temporarily disabled.
            if ($this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena) !== null) {
                continue;
            }

            try {
                $this->assertDependencies($manifest, requireEnabled: true);
                $this->assertModuleDependencies($manifest, requireEnabled: true);
            } catch (ValidationException) {
                $this->disablePersisted($manifest->id);

                continue;
            }

            $this->bootManifest($manifest);
        }
    }

    public function install(string $extensionId, ?string $migrationJournal = null): AgovenaExtension
    {
        $manifest = $this->requireManifest($extensionId);
        $this->assertCompatible($manifest);
        $this->assertDependencies($manifest, requireEnabled: false);
        $this->assertModuleDependencies($manifest, requireEnabled: false);

        $row = AgovenaExtension::query()->firstOrNew(['extension_id' => $extensionId]);
        $row->version = $manifest->version;
        $row->installed_at ??= now();
        $row->enabled = false;
        $row->save();

        try {
            $this->runExtensionMigrations($manifest, $migrationJournal);
            $this->seedDefaultSettings($manifest);
        } catch (\Throwable $exception) {
            $row->delete();
            throw $exception;
        }

        return $row->fresh() ?? $row;
    }

    public function enable(string $extensionId): AgovenaExtension
    {
        $manifest = $this->requireManifest($extensionId);
        $this->assertCompatible($manifest);
        $this->assertDependencies($manifest, requireEnabled: true);
        $this->assertModuleDependencies($manifest, requireEnabled: true);

        $row = AgovenaExtension::query()->where('extension_id', $extensionId)->first();
        if ($row === null) {
            throw ValidationException::withMessages([
                'extension' => __('admin.extensions.install_before_enable', ['extension' => $extensionId]),
            ]);
        }

        $this->runExtensionMigrations($manifest);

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
     * Disable removes the extension from the runtime. Settings/data are preserved.
     */
    public function disable(string $extensionId): AgovenaExtension
    {
        $row = AgovenaExtension::query()->where('extension_id', $extensionId)->firstOrFail();
        $extensionIds = $this->dependentExtensionIds([$extensionId]);
        $disabledAt = now();

        AgovenaExtension::query()
            ->whereIn('extension_id', $extensionIds)
            ->where('enabled', true)
            ->update([
                'enabled' => false,
                'disabled_at' => $disabledAt,
                'updated_at' => $disabledAt,
            ]);
        $this->forgetEnabled();

        $this->rebuildRuntime();
        $this->app->make(QueueWorkerRestart::class)->afterPackageChange();

        return $row->fresh() ?? $row;
    }

    /**
     * Disable enabled extensions that depend on one of the given modules,
     * including extensions that transitively depend on those extensions.
     *
     * @param  list<string>  $moduleIds
     */
    public function disableForModules(array $moduleIds, ?\DateTimeInterface $disabledAt = null): void
    {
        $extensionIds = [];
        foreach ($this->discover() as $manifest) {
            if (array_intersect($manifest->moduleDependencies, $moduleIds) !== []) {
                $extensionIds[] = $manifest->id;
            }
        }

        if ($extensionIds === []) {
            $this->rebuildRuntime();

            return;
        }

        $extensionIds = $this->dependentExtensionIds($extensionIds);
        $disabledAt ??= now();

        AgovenaExtension::query()
            ->whereIn('extension_id', $extensionIds)
            ->where('enabled', true)
            ->update([
                'enabled' => false,
                'disabled_at' => $disabledAt,
                'updated_at' => $disabledAt,
            ]);
        $this->forgetEnabled();

        $this->rebuildRuntime();
    }

    /**
     * Apply pending migrations for every installed extension (enabled or disabled).
     * Used by `agovena:upgrade` so pulled extension schema changes land without enable/disable.
     */
    public function migrateInstalled(): void
    {
        if (! $this->extensionsTableReady()) {
            return;
        }

        $this->migrations->reconcile();

        foreach ($this->discover() as $manifest) {
            if (! $this->isInstalled($manifest->id)) {
                continue;
            }

            $this->runExtensionMigrations($manifest);
        }
    }

    /**
     * Clear provider registries and re-register enabled Extensions only.
     */
    public function rebuildRuntime(): void
    {
        $this->paymentGateways->clear();
        $this->provisioners->clear();
        $this->shippingCarriers->clear();
        $this->runtimeRegistries->clear();
        $this->booted = [];
        $this->contexts = [];
        $this->bootEnabled();
    }

    public function uninstall(string $extensionId, bool $purgeData = false): void
    {
        if ($purgeData) {
            throw ValidationException::withMessages([
                'extension' => __('admin.extensions.purge_not_implemented'),
            ]);
        }

        $row = AgovenaExtension::query()->where('extension_id', $extensionId)->first();
        if ($row === null) {
            return;
        }

        if ($row->enabled) {
            $this->disable($extensionId);
        }

        $row->delete();
    }

    /**
     * @param  PackageStates<AgovenaExtension>|null  $states  A snapshot from states() to read the record from instead of querying it.
     * @return array{
     *     manifest: ExtensionManifest,
     *     record: AgovenaExtension|null,
     *     enabled: bool,
     *     installed: bool,
     *     compatible: bool,
     *     compatibility_error: string|null
     * }
     */
    public function status(string $extensionId, ?PackageStates $states = null): array
    {
        $manifest = $this->requireManifest($extensionId);
        $record = match (true) {
            $states !== null => $states->record($extensionId),
            $this->extensionsTableReady() => AgovenaExtension::query()->where('extension_id', $extensionId)->first(),
            default => null,
        };

        $compatible = true;
        $compatibilityError = null;
        try {
            $this->assertCompatible($manifest);
        } catch (ValidationException $e) {
            $compatible = false;
            $compatibilityError = $e->errors()['extension'][0] ?? $e->getMessage();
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

    public function context(string $extensionId): ?ExtensionContext
    {
        return $this->contexts[$extensionId] ?? null;
    }

    /**
     * The discovered Extension whose code defines this runtime object (a gateway, carrier,
     * provisioner or module provider), matched on the Extension's PSR-4 namespace. Lets Core
     * relate a registered provider back to its Extension without naming either.
     */
    public function ownerOf(object $runtime): ?string
    {
        $class = $runtime::class;
        $owner = null;
        $longest = 0;
        foreach ($this->discover() as $manifest) {
            foreach (array_keys($this->autoloadMap($manifest)) as $prefix) {
                $prefix = trim($prefix, '\\');
                if ($prefix === '' || ! str_starts_with($class, $prefix.'\\') || strlen($prefix) <= $longest) {
                    continue;
                }

                $owner = $manifest->id;
                $longest = strlen($prefix);
            }
        }

        return $owner;
    }

    private function bootManifest(ExtensionManifest $manifest): void
    {
        if (isset($this->booted[$manifest->id])) {
            return;
        }

        if (! class_exists($manifest->provider)) {
            throw new RuntimeException("Extension provider [{$manifest->provider}] not found for [{$manifest->id}].");
        }

        if (! $this->app->providerIsLoaded($manifest->provider)) {
            $this->app->register($manifest->provider);
        }

        $extension = $this->resolveExtensionInstance($manifest);
        $context = new ExtensionContext(
            $manifest->id,
            $this->admin,
            $this->paymentGateways,
            $this->provisioners,
            $this->shippingCarriers,
            $this->settings,
            $this->cartRequirements,
            $this->invoiceDocumentView,
        );
        $extension->register($context);

        $this->contexts[$manifest->id] = $context;
        $this->booted[$manifest->id] = true;
    }

    private function resolveExtensionInstance(ExtensionManifest $manifest): Extension
    {
        $providerClass = $manifest->provider;
        if (is_a($providerClass, Extension::class, true)) {
            /** @var Extension $extension */
            $extension = $this->app->make($providerClass);

            return $extension;
        }

        $provider = $this->app->getProvider($providerClass);
        if ($provider !== null && method_exists($provider, 'extension')) {
            $extension = $provider->extension();
            if ($extension instanceof Extension) {
                return $extension;
            }
        }

        throw new RuntimeException("Unable to resolve Extension contract for [{$manifest->id}].");
    }

    private function seedDefaultSettings(ExtensionManifest $manifest): void
    {
        foreach ($manifest->settings as $setting) {
            $key = $setting['key'];
            $existing = $this->settings->get($manifest->id, $key, new \stdClass);
            if (! $existing instanceof \stdClass) {
                continue;
            }
            if (! array_key_exists('default', $setting) || $setting['default'] === null) {
                continue;
            }
            $this->settings->set(
                $manifest->id,
                $key,
                $setting['default'],
                (bool) ($setting['secret'] ?? false),
            );
        }
    }

    private function runExtensionMigrations(ExtensionManifest $manifest, ?string $migrationJournal = null): void
    {
        $this->migrations->run($manifest->id, $manifest->path, $migrationJournal);
    }

    private function assertCompatible(ExtensionManifest $manifest): void
    {
        if (! $this->canUseManifest($manifest)) {
            throw ValidationException::withMessages([
                'extension' => __('admin.extensions.not_production_ready', [
                    'extension' => $manifest->id,
                ]),
            ]);
        }

        $problem = $this->compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
        if ($problem !== null) {
            throw ValidationException::withMessages(['extension' => $manifest->name.': '.$problem]);
        }
    }

    private function canUseManifest(ExtensionManifest $manifest): bool
    {
        return $manifest->productionReady
            || app()->environment(['local', 'testing']);
    }

    private function assertDependencies(ExtensionManifest $manifest, bool $requireEnabled): void
    {
        foreach ($manifest->dependencies as $dependency) {
            if ($this->manifest($dependency) === null) {
                throw ValidationException::withMessages([
                    'extension' => __('admin.extensions.missing_dependency', [
                        'extension' => $manifest->id,
                        'dependency' => $dependency,
                    ]),
                ]);
            }

            if ($requireEnabled && ! $this->isEnabled($dependency)) {
                throw ValidationException::withMessages([
                    'extension' => __('admin.extensions.dependency_disabled', [
                        'extension' => $manifest->id,
                        'dependency' => $dependency,
                    ]),
                ]);
            }
        }
    }

    private function assertModuleDependencies(ExtensionManifest $manifest, bool $requireEnabled): void
    {
        foreach ($manifest->moduleDependencies as $dependency) {
            if ($this->modules->manifest($dependency) === null) {
                throw ValidationException::withMessages([
                    'extension' => __('admin.extensions.missing_module_dependency', [
                        'extension' => $manifest->id,
                        'module' => $dependency,
                    ]),
                ]);
            }

            $satisfied = $requireEnabled
                ? $this->modules->isEnabled($dependency)
                : $this->modules->isInstalled($dependency);
            if (! $satisfied) {
                throw ValidationException::withMessages([
                    'extension' => __($requireEnabled
                        ? 'admin.extensions.module_dependency_disabled'
                        : 'admin.extensions.module_dependency_not_installed', [
                            'extension' => $manifest->id,
                            'module' => $dependency,
                        ]),
                ]);
            }
        }
    }

    /**
     * @param  list<string>  $extensionIds
     * @return list<string>
     */
    private function dependentExtensionIds(array $extensionIds): array
    {
        $ids = array_values(array_unique($extensionIds));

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

    private function disablePersisted(string $extensionId): void
    {
        $now = now();

        AgovenaExtension::query()
            ->where('extension_id', $extensionId)
            ->where('enabled', true)
            ->update([
                'enabled' => false,
                'disabled_at' => $now,
                'updated_at' => $now,
            ]);
        $this->forgetEnabled();
    }

    private function requireManifest(string $extensionId): ExtensionManifest
    {
        $manifest = $this->manifest($extensionId);
        if ($manifest === null) {
            throw ValidationException::withMessages([
                'extension' => __('admin.extensions.not_found', ['extension' => $extensionId]),
            ]);
        }

        return $manifest;
    }

    /**
     * @return array<string, ExtensionManifest>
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

            foreach ($this->packageDirectories($root) as $directory) {
                $file = $directory.DIRECTORY_SEPARATOR.'extension.json';
                if (! is_file($file)) {
                    continue;
                }

                /** @var array<string, mixed>|null $data */
                $data = json_decode((string) File::get($file), true);
                if (! is_array($data)) {
                    continue;
                }

                try {
                    $manifest = ExtensionManifest::fromArray($data, $directory);
                } catch (\InvalidArgumentException) {
                    continue;
                }

                if (isset($this->discovered[$manifest->id])) {
                    continue;
                }

                $this->discovered[$manifest->id] = $manifest;
                $this->autoload->register($manifest->path, $this->autoloadMap($manifest));
            }
        }

        return $this->discovered;
    }

    /**
     * Package roots may be flat (`extensions/{id}`) or category-organized
     * (`extensions/{category}/{id}`). Identity always comes from extension.json `id`.
     *
     * @return list<string>
     */
    private function packageDirectories(string $root): array
    {
        $packages = [];
        foreach (File::directories($root) as $directory) {
            if (is_file($directory.DIRECTORY_SEPARATOR.'extension.json')) {
                $packages[] = $directory;

                continue;
            }

            foreach (File::directories($directory) as $nested) {
                if (is_file($nested.DIRECTORY_SEPARATOR.'extension.json')) {
                    $packages[] = $nested;
                }
            }
        }

        return $packages;
    }

    /**
     * @return list<string>
     */
    private function scanRoots(): array
    {
        $roots = [storage_path('app/packages/extensions')];

        $optionalRoot = OptionalPackagesPath::extensionsRoot();
        if ($optionalRoot !== null) {
            $roots[] = $optionalRoot;
        }

        foreach (config('agovena.packages.extra_extension_paths', []) as $path) {
            if (is_string($path) && $path !== '') {
                $roots[] = $path;
            }
        }

        return $roots;
    }

    /**
     * @return array<string, string>
     */
    private function autoloadMap(ExtensionManifest $manifest): array
    {
        if ($manifest->autoloadPsr4 !== []) {
            return $manifest->autoloadPsr4;
        }

        $ns = substr($manifest->provider, 0, (int) strrpos($manifest->provider, '\\') + 1);
        $src = is_dir($manifest->path.DIRECTORY_SEPARATOR.'src') ? 'src/' : '';

        return $ns !== '' ? [$ns => $src] : [];
    }

    /**
     * Asked on every Extension question, up to dozens of times per page. Only a positive answer is
     * remembered: once the table exists it stays for the life of the process, while "not yet" is
     * asked again after install.
     */
    private function extensionsTableReady(): bool
    {
        if ($this->extensionsTableKnown) {
            return true;
        }

        try {
            return $this->extensionsTableKnown = Schema::hasTable('agovena_extensions');
        } catch (\Throwable) {
            return false;
        }
    }
}
