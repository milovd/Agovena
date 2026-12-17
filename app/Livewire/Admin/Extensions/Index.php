<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Extensions;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Audit\PackageAuditTrail;
use App\Agovena\Extensions\ExtensionCategory;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionManifest;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Packages\PackageCatalog;
use App\Agovena\Packages\PackageUpdateChecker;
use App\Agovena\Payments\Contracts\ConfiguresCheckoutMethods;
use App\Agovena\Payments\Contracts\RefreshesCheckoutMethods;
use App\Agovena\Payments\HealthResult;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Payments\PaymentMethodDiscoveryCache;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Enums\PackageKind;
use App\Livewire\Admin\Concerns\InstallsRemotePackages;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

final class Index extends Component
{
    use AuthorizesRequests;
    use InstallsRemotePackages;

    #[Url(as: 'tab')]
    public string $tab = 'installed';

    #[Url(as: 'category')]
    public string $category = '';

    public string $search = '';

    #[Locked]
    public ?string $settingsExtensionId = null;

    /** @var array<string, mixed> */
    public array $settingsForm = [];

    /** @var array<string, bool> */
    #[Locked]
    public array $secretConfigured = [];

    /** @var list<array{id: string, label: string, icon: ?string}> */
    #[Locked]
    public array $settingsMethodOptions = [];

    /** @var list<string> */
    public array $settingsMethodSelections = [];

    /** @var list<string> */
    #[Locked]
    public array $settingsStoredMethodSelections = [];

    /** @var list<string> */
    #[Locked]
    public array $settingsSecretKeys = [];

    /** @var list<string> */
    #[Locked]
    public array $settingsConnectionKeys = [];

    public bool $settingsMethodsLoaded = false;

    public bool $settingsConnectionCached = false;

    public ?string $settingsConnectionState = null;

    public string $settingsConnectionMessage = '';

    public function mount(): void
    {
        $this->authorize('extensions.view');

        if (! in_array($this->tab, $this->availableTabs(), true)) {
            $this->tab = 'installed';
        }

        // The category arrives from a link (the Getting started payment step), so only known categories are kept.
        if ($this->category !== '' && ExtensionCategory::tryFrom($this->category) === null) {
            $this->category = '';
        }
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, $this->availableTabs(), true)) {
            $this->tab = 'installed';
        }
    }

    /**
     * The custom install tab only holds the upload form, so staff who cannot manage Extensions do not get it.
     *
     * @return list<string>
     */
    private function availableTabs(): array
    {
        return auth()->user()?->can('extensions.manage')
            ? ['installed', 'available', 'install']
            : ['installed', 'available'];
    }

    public function enable(string $extensionId, ExtensionManager $extensions, SyncRegisteredPermissions $sync): void
    {
        $this->authorize('extensions.manage');

        try {
            $record = $extensions->enable($extensionId);
            $sync(force: true);
            app(PackageAuditTrail::class)->record('package.enabled', PackageKind::Extension, $extensionId, $record);
            session()->flash('status', __('admin.extensions.flash.enabled', ['extension' => $extensionId]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['extension'][0] ?? $e->getMessage());
        }
    }

    public function disable(string $extensionId, ExtensionManager $extensions, SyncRegisteredPermissions $sync): void
    {
        $this->authorize('extensions.manage');

        try {
            $record = $extensions->disable($extensionId);
            $sync(force: true);
            app(PackageAuditTrail::class)->record('package.disabled', PackageKind::Extension, $extensionId, $record);
            session()->flash('status', __('admin.extensions.flash.disabled', ['extension' => $extensionId]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['extension'][0] ?? $e->getMessage());
        }
    }

    public function install(string $extensionId, ExtensionManager $extensions): void
    {
        $this->authorize('extensions.manage');

        try {
            $record = $extensions->install($extensionId);
            app(PackageAuditTrail::class)->record('package.installed', PackageKind::Extension, $extensionId, $record);
            session()->flash('status', __('admin.extensions.flash.installed', ['extension' => $extensionId]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['extension'][0] ?? $e->getMessage());
        }
    }

    public function openSettings(string $extensionId, ExtensionManager $extensions, ExtensionSettingsRepository $settings, PaymentGatewayRegistry $gateways): void
    {
        $this->authorize('extensions.manage');

        $status = $extensions->status($extensionId);
        if (! $status['enabled']) {
            session()->flash('error', __('admin.extensions.settings_requires_enabled'));

            return;
        }

        if ($status['manifest']->settings === []) {
            session()->flash('error', __('admin.extensions.settings_empty'));

            return;
        }

        $this->settingsExtensionId = $extensionId;
        $this->settingsForm = [];
        $this->secretConfigured = [];
        $this->settingsMethodOptions = [];
        $this->settingsMethodSelections = [];
        $this->settingsStoredMethodSelections = [];
        $this->settingsSecretKeys = [];
        $this->settingsConnectionKeys = [];
        $this->settingsMethodsLoaded = false;
        $this->settingsConnectionCached = false;
        $this->settingsConnectionState = null;
        $this->settingsConnectionMessage = '';
        foreach ($status['manifest']->settings as $definition) {
            $key = $definition['key'];
            $secret = (bool) ($definition['secret'] ?? false);
            if ($secret) {
                $this->settingsSecretKeys[] = $key;
            }
            if (($definition['connection'] ?? false) || ($definition['connection_context'] ?? false)) {
                $this->settingsConnectionKeys[] = $key;
            }
            $current = $settings->get($extensionId, $key, $definition['default'] ?? '');
            $this->secretConfigured[$key] = $secret && $settings->isConfigured($extensionId, $key);
            if (($definition['type'] ?? 'string') === 'payment_methods') {
                $this->settingsStoredMethodSelections = is_string($current)
                    ? array_values(array_filter(array_map('trim', explode(',', $current))))
                    : [];
                $this->settingsForm[$key] = '';

                continue;
            }
            $this->settingsForm[$key] = $secret ? '' : $current;
        }

        if ($this->settingsCredentialsReady($status['manifest']->settings, $settings)) {
            $this->checkSettingsConnection($extensionId, $status['manifest']->settings, $extensions, $settings, $gateways);
        }
    }

    public function closeSettings(): void
    {
        $this->settingsExtensionId = null;
        $this->settingsForm = [];
        $this->secretConfigured = [];
        $this->settingsMethodOptions = [];
        $this->settingsMethodSelections = [];
        $this->settingsStoredMethodSelections = [];
        $this->settingsSecretKeys = [];
        $this->settingsConnectionKeys = [];
        $this->settingsMethodsLoaded = false;
        $this->settingsConnectionCached = false;
        $this->settingsConnectionState = null;
        $this->settingsConnectionMessage = '';
    }

    public function saveSettings(ExtensionManager $extensions, ExtensionSettingsRepository $settings): void
    {
        $this->authorize('extensions.manage');
        if ($this->settingsExtensionId === null) {
            return;
        }

        $manifest = $extensions->manifest($this->settingsExtensionId);
        if ($manifest === null) {
            return;
        }

        $this->resetErrorBag();
        $targetChanged = $this->settingsConnectionTargetChanged($manifest, $settings);
        if ($targetChanged) {
            $missingSecrets = $this->settingsSecretsToReenter($manifest, $settings);
            if ($missingSecrets !== []) {
                foreach ($missingSecrets as $key) {
                    $this->addError('settingsForm.'.$key, __('admin.extensions.settings_secret_reenter'));
                }

                return;
            }
        }

        if (($targetChanged || $this->settingsTouchSecrets($manifest->settings)) && ! $this->requireRecentPassword('saveSettings')) {
            return;
        }

        $changed = [];
        $encrypted = [];
        foreach ($manifest->settings as $definition) {
            $key = $definition['key'];
            $secret = (bool) ($definition['secret'] ?? false);
            $value = $this->settingsForm[$key] ?? null;
            if ($secret && ($value === null || $value === '')) {
                continue;
            }
            if (($definition['type'] ?? 'string') === 'payment_methods') {
                if (! $this->settingsMethodsLoaded || $this->settingsMethodOptions === []) {
                    session()->flash('error', __('admin.extensions.settings_methods_unavailable'));

                    return;
                }
                $availableIds = array_column($this->settingsMethodOptions, 'id');
                $selected = array_values(array_intersect($this->settingsMethodSelections, $availableIds));
                if ($selected === []) {
                    session()->flash('error', __('admin.extensions.settings_methods_required'));

                    return;
                }
                $value = implode(',', array_values(array_unique($selected)));
            }
            if ($secret) {
                $changed[] = $key;
                $encrypted[] = $key;
            } elseif ($this->settingValueChanged($settings->get($this->settingsExtensionId, $key), $value)) {
                $changed[] = $key;
            }
            $settings->set($this->settingsExtensionId, $key, $value, $secret);
        }

        // Keys only: setting values (and certainly secrets) stay out of the audit log.
        app(AuditLogger::class)->log('extension.settings_updated', null, [
            'extension' => $this->settingsExtensionId,
            'changed' => $changed,
            'encrypted' => $encrypted,
            'connection_target_changed' => $targetChanged,
        ]);

        session()->flash('status', __('admin.extensions.flash.settings_saved'));
        $this->closeSettings();
    }

    public function updatedSettingsForm(mixed $value, string $key): void
    {
        // The connection check below briefly stores the typed settings and calls the provider.
        $this->authorize('extensions.manage');

        $key = str_contains($key, '.') ? substr($key, strrpos($key, '.') + 1) : $key;
        if (! in_array($key, $this->settingsConnectionKeys, true)
            && ! in_array($key, $this->settingsSecretKeys, true)) {
            return;
        }

        $this->settingsMethodOptions = [];
        $this->settingsMethodSelections = [];
        $this->settingsMethodsLoaded = false;
        $this->settingsConnectionCached = false;
        $this->settingsConnectionState = null;
        $this->settingsConnectionMessage = '';

        if ($this->settingsExtensionId === null) {
            return;
        }

        $extensions = app(ExtensionManager::class);
        $manifest = $extensions->manifest($this->settingsExtensionId);
        $settings = app(ExtensionSettingsRepository::class);
        if ($manifest !== null && $this->settingsCredentialsReady($manifest->settings, $settings)) {
            $this->checkSettingsConnection(
                $this->settingsExtensionId,
                $manifest->settings,
                $extensions,
                $settings,
                app(PaymentGatewayRegistry::class),
            );
        }
    }

    /**
     * Whether the form points the stored credentials somewhere else than the saved settings do.
     * A setting that has never been stored is a first setup, not a change.
     */
    private function settingsConnectionTargetChanged(ExtensionManifest $manifest, ExtensionSettingsRepository $settings): bool
    {
        if ($this->settingsExtensionId === null) {
            return false;
        }

        foreach ($manifest->settings as $definition) {
            if (! ExtensionManifest::isConnectionTarget($definition)) {
                continue;
            }

            $boolean = ($definition['type'] ?? 'string') === 'boolean';
            $stored = $this->normalisedConnectionTargetValue($settings->get($this->settingsExtensionId, $definition['key']), $boolean);
            if ($stored === null) {
                continue;
            }

            $typed = $this->normalisedConnectionTargetValue($this->settingsForm[$definition['key']] ?? null, $boolean);
            if ($typed !== $stored) {
                return true;
            }
        }

        return false;
    }

    private function settingValueChanged(mixed $stored, mixed $value): bool
    {
        if (is_bool($stored) || is_bool($value)) {
            return filter_var($stored, FILTER_VALIDATE_BOOLEAN) !== filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $this->normalisedConnectionTargetValue($stored, false) !== $this->normalisedConnectionTargetValue($value, false);
    }

    private function normalisedConnectionTargetValue(mixed $value, bool $boolean): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if ($boolean) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        return is_scalar($value) ? trim((string) $value) : (string) json_encode($value);
    }

    /**
     * Stored secrets the form leaves empty. With a changed connection target each of them must be
     * typed again, so a stored secret never follows the address to a new host.
     *
     * @return list<string>
     */
    private function settingsSecretsToReenter(ExtensionManifest $manifest, ExtensionSettingsRepository $settings): array
    {
        if ($this->settingsExtensionId === null) {
            return [];
        }

        $secretKeys = [];
        foreach ($manifest->settings as $definition) {
            if ((bool) ($definition['secret'] ?? false)) {
                $secretKeys[] = $definition['key'];
            }
        }

        $missing = [];
        foreach ($settings->filledKeys($this->settingsExtensionId, $secretKeys) as $key) {
            $value = $this->settingsForm[$key] ?? null;
            if (! is_string($value) || trim($value) === '') {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     */
    private function settingsTouchSecrets(array $definitions): bool
    {
        foreach ($definitions as $definition) {
            if (! (bool) ($definition['secret'] ?? false)) {
                continue;
            }
            $value = $this->settingsForm[$definition['key']] ?? null;
            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }

    public function runHealth(string $extensionId, ExtensionManager $extensions): void
    {
        $this->authorize('extensions.manage');
        $context = $extensions->context($extensionId);
        $callback = $context?->healthCallback();
        if ($callback === null) {
            session()->flash('error', __('admin.extensions.health.unavailable'));

            return;
        }

        try {
            /** @var HealthResult $result */
            $result = $callback();
        } catch (Throwable $exception) {
            report($exception);
            session()->flash('error', __('admin.updates.provider_health_error'));

            return;
        }

        if ($result->ok) {
            session()->flash('status', __('admin.extensions.health.ok', ['message' => $result->message]));
        } else {
            session()->flash('error', __('admin.extensions.health.fail', ['message' => $result->message]));
        }
    }

    public function refreshPaymentMethods(ExtensionManager $extensions, ExtensionSettingsRepository $settings, PaymentGatewayRegistry $gateways): void
    {
        $this->authorize('extensions.manage');
        if ($this->settingsExtensionId === null) {
            return;
        }

        $extensionId = $this->settingsExtensionId;
        $manifest = $extensions->manifest($extensionId);
        if ($manifest === null) {
            $this->settingsConnectionState = 'error';
            $this->settingsConnectionMessage = __('admin.extensions.health.unavailable');

            return;
        }

        $this->settingsMethodOptions = [];
        $this->settingsMethodSelections = [];
        $this->settingsMethodsLoaded = false;
        $this->settingsConnectionCached = false;
        $this->settingsConnectionState = null;
        $this->settingsConnectionMessage = '';

        if (! $this->settingsCredentialsReady($manifest->settings, $settings)) {
            $this->settingsConnectionState = 'error';
            $this->settingsConnectionMessage = __('admin.extensions.settings_credentials_required');

            return;
        }

        $this->checkSettingsConnection(
            $extensionId,
            $manifest->settings,
            $extensions,
            $settings,
            $gateways,
            true,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     */
    private function checkSettingsConnection(
        string $extensionId,
        array $definitions,
        ExtensionManager $extensions,
        ExtensionSettingsRepository $settings,
        PaymentGatewayRegistry $gateways,
        bool $force = false,
    ): void {
        // The check stores the typed settings for a moment: a changed address must not receive the stored secrets.
        $manifest = $extensions->manifest($extensionId);
        if ($manifest !== null
            && $this->settingsConnectionTargetChanged($manifest, $settings)
            && $this->settingsSecretsToReenter($manifest, $settings) !== []) {
            $this->settingsConnectionState = 'warning';
            $this->settingsConnectionMessage = __('admin.extensions.settings_connection_secret_reenter');

            return;
        }

        $context = $extensions->context($extensionId);
        $callback = $context?->healthCallback();
        $gateway = $gateways->get($extensionId);
        $hasMethodSettings = $this->settingsHasPaymentMethods($definitions);
        if ($callback === null || ($hasMethodSettings && ! $gateway instanceof ConfiguresCheckoutMethods)) {
            $this->settingsConnectionState = 'error';
            $this->settingsConnectionMessage = __('admin.extensions.health.unavailable');

            return;
        }

        $this->settingsConnectionCached = false;
        $discoveryCache = app(PaymentMethodDiscoveryCache::class);
        $fingerprint = $discoveryCache->fingerprint($extensionId, $definitions, $this->settingsForm, $settings);
        if ($force) {
            $discoveryCache->forget($extensionId, $fingerprint);
        }
        if (! $force) {
            $cachedMethods = $discoveryCache->get($extensionId, $fingerprint);
            if ($cachedMethods !== null) {
                $this->settingsConnectionCached = true;
                if (! $hasMethodSettings) {
                    $this->settingsConnectionState = 'success';
                    $this->settingsConnectionMessage = __('admin.extensions.settings_connection_cached_without_methods');

                    return;
                }

                $this->settingsMethodOptions = $cachedMethods;
                if (! $this->applySettingsMethodOptions()) {
                    $this->settingsConnectionState = 'error';
                    $this->settingsConnectionMessage = __('admin.extensions.settings_methods_unavailable');

                    return;
                }

                $this->settingsConnectionState = 'success';
                $this->settingsConnectionMessage = __('admin.extensions.settings_connection_cached', [
                    'count' => count($this->settingsMethodOptions),
                ]);

                return;
            }
        }

        $snapshot = $settings->snapshot($extensionId);
        try {
            $this->persistNonMethodSettings($extensionId, $definitions, $settings);

            /** @var HealthResult $result */
            $result = $callback();
            if (! $result->ok) {
                $this->settingsConnectionState = 'error';
                $this->settingsConnectionMessage = __('admin.extensions.health.fail', ['message' => $result->message]);

                return;
            }

            if (! $hasMethodSettings) {
                $discoveryCache->put($extensionId, $fingerprint, []);
                $this->settingsConnectionState = 'success';
                $this->settingsConnectionMessage = __('admin.extensions.settings_connection_ok_without_methods');

                return;
            }

            $this->settingsMethodOptions = $force && $gateway instanceof RefreshesCheckoutMethods
                ? $gateway->refreshConfigurableCheckoutMethods()
                : $gateway->configurableCheckoutMethods();
            if (! $this->applySettingsMethodOptions()) {
                $this->settingsConnectionState = 'error';
                $this->settingsConnectionMessage = __('admin.extensions.settings_methods_unavailable');

                return;
            }

            $discoveryCache->put($extensionId, $fingerprint, $this->settingsMethodOptions);
            $this->settingsConnectionState = 'success';
            $this->settingsConnectionMessage = __('admin.extensions.settings_connection_ok', [
                'count' => count($this->settingsMethodOptions),
            ]);
        } catch (Throwable) {
            $this->settingsConnectionState = 'error';
            $this->settingsConnectionMessage = __('admin.extensions.settings_connection_failed');
        } finally {
            $settings->restore($extensionId, $snapshot);
        }
    }

    private function applySettingsMethodOptions(): bool
    {
        if ($this->settingsMethodOptions === []) {
            return false;
        }

        $availableIds = array_column($this->settingsMethodOptions, 'id');
        $requested = $this->settingsMethodSelections !== []
            ? $this->settingsMethodSelections
            : $this->settingsStoredMethodSelections;
        $selected = array_values(array_intersect($requested, $availableIds));
        $this->settingsMethodSelections = $selected !== [] ? $selected : $availableIds;
        $this->settingsMethodsLoaded = true;

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     */
    private function settingsHasPaymentMethods(array $definitions): bool
    {
        foreach ($definitions as $definition) {
            if (($definition['type'] ?? 'string') === 'payment_methods') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     */
    private function settingsCredentialsReady(array $definitions, ExtensionSettingsRepository $settings): bool
    {
        $connectionSettings = array_values(array_filter(
            $definitions,
            static fn (array $definition): bool => (bool) ($definition['connection'] ?? false),
        ));
        if ($connectionSettings === []) {
            $connectionSettings = array_values(array_filter(
                $definitions,
                static fn (array $definition): bool => (bool) ($definition['secret'] ?? false)
                    && (bool) ($definition['required'] ?? false),
            ));
        }
        if ($connectionSettings === []) {
            $connectionSettings = array_values(array_filter(
                $definitions,
                static fn (array $definition): bool => (bool) ($definition['secret'] ?? false),
            ));
        }

        foreach ($connectionSettings as $definition) {
            $key = (string) $definition['key'];
            $value = $this->settingsForm[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                continue;
            }
            if (($this->secretConfigured[$key] ?? false) && $settings->isConfigured($this->settingsExtensionId ?? '', $key)) {
                continue;
            }
            if (! ($definition['secret'] ?? false)
                && is_scalar($settings->get($this->settingsExtensionId ?? '', $key, null))
                && trim((string) $settings->get($this->settingsExtensionId ?? '', $key, '')) !== '') {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     */
    private function persistNonMethodSettings(string $extensionId, array $definitions, ExtensionSettingsRepository $settings): void
    {
        foreach ($definitions as $definition) {
            if (($definition['type'] ?? 'string') === 'payment_methods') {
                continue;
            }

            $key = (string) $definition['key'];
            $secret = (bool) ($definition['secret'] ?? false);
            $value = $this->settingsForm[$key] ?? null;
            if ($secret && ($value === null || $value === '')) {
                continue;
            }

            $settings->set($extensionId, $key, $value, $secret);
        }
    }

    public function render(AdminRegistrar $admin, PackageCatalog $catalog, PackageUpdateChecker $updates): View
    {
        $this->authorize('extensions.view');
        $rows = $catalog->extensions();
        $categoriesOnDisk = array_unique(array_map(fn (array $row): string => $row['manifest']->category->value, $rows));
        $groups = $this->orderGroups($this->groupExtensions($rows));
        $installedIds = array_values(array_map(
            fn (array $row): string => $row['id'],
            array_filter($rows, fn (array $row): bool => $row['installed']),
        ));

        return view('livewire.admin.extensions.index', [
            ...$this->packageUpdateViewData($updates, $installedIds),
            ...$this->packageRefViewData($catalog),
            'groups' => $groups,
            'installedGroups' => $this->filterGroups($groups, fn (array $row): bool => $row['installed']),
            'availableGroups' => $this->filterGroups($groups, fn (array $row): bool => ! $row['installed']),
            'categories' => array_values(array_filter(ExtensionCategory::cases(), fn (ExtensionCategory $category): bool => in_array($category->value, $categoriesOnDisk, true))),
            'settingsExtensionId' => $this->settingsExtensionId,
            'tabs' => array_intersect_key([
                'installed' => __('admin.extensions.tabs.installed'),
                'available' => __('admin.extensions.tabs.available'),
                'install' => __('admin.extensions.tabs.install'),
            ], array_flip($this->availableTabs())),
        ])->layout('layouts.admin', [
            'title' => __('admin.extensions.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupExtensions(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            if ($this->category !== '' && $row['manifest']->category->value !== $this->category) {
                continue;
            }
            if (trim($this->search) !== '' && ! Str::contains(implode(' ', [
                $row['manifest']->name,
                $row['manifest']->id,
                $row['manifest']->description,
                $row['manifest']->author,
            ]), trim($this->search), true)) {
                continue;
            }
            $group = $row['manifest']->category->value;
            $grouped[$group][] = $row;
        }

        return $grouped;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $grouped
     * @return array<string, list<array<string, mixed>>>
     */
    private function orderGroups(array $grouped): array
    {
        $order = [
            ExtensionCategory::PaymentGateway->value,
            ExtensionCategory::Provisioning->value,
            ExtensionCategory::Shipping->value,
            ExtensionCategory::Tax->value,
            ExtensionCategory::Notifications->value,
            ExtensionCategory::Authentication->value,
            ExtensionCategory::Storage->value,
            ExtensionCategory::Analytics->value,
            ExtensionCategory::Domain->value,
            ExtensionCategory::Importer->value,
            ExtensionCategory::Other->value,
        ];
        $groups = [];
        foreach ($order as $group) {
            if (isset($grouped[$group])) {
                $groups[$group] = $grouped[$group];
                unset($grouped[$group]);
            }
        }
        foreach ($grouped as $group => $rows) {
            $groups[$group] = $rows;
        }

        return $groups;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     * @param  callable(array<string, mixed>): bool  $predicate
     * @return array<string, list<array<string, mixed>>>
     */
    private function filterGroups(array $groups, callable $predicate): array
    {
        $filtered = [];
        foreach ($groups as $group => $rows) {
            $items = array_values(array_filter($rows, $predicate));
            if ($items !== []) {
                $filtered[$group] = $items;
            }
        }

        return $filtered;
    }

    protected function packageKind(): PackageKind
    {
        return PackageKind::Extension;
    }

    protected function packageManagePermission(): string
    {
        return 'extensions.manage';
    }
}
