<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Catalog\Contracts\ProductStock;
use App\Agovena\Extensions\ExtensionSettingDefinition;
use App\Agovena\Provisioning\Contracts\ConfiguresProvisionedProducts;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Models\Product;
use App\Models\ProvisioningServer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Applies a capability selection to a product, as the Admin product edit screen
 * does: only capabilities of enabled Modules can be switched, capabilities whose
 * Module is off are kept untouched, requirements are enabled first and provider
 * secrets that come back redacted keep their stored value.
 *
 * Validation errors use the Admin form field names (provisioningServerId,
 * providerSettings.*, domainRegistrarKey, domainDnsProviderKey).
 */
final class SaveProductCapabilities
{
    /** Capabilities whose config follows the form on every save. */
    private const CONFIGURABLE = ['shippable', 'subscribable', 'provisionable', 'domain_registration', 'digital_secret'];

    public function __construct(
        private readonly ProductCapabilityManager $capabilities,
        private readonly ProductCapabilityRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Product $product, ProductCapabilitySelection $selection): Product
    {
        $product->load('capabilities');
        $before = $product->capabilities->pluck('capability')->sort()->values()->all();

        $existingCapabilities = $product->capabilities->pluck('capability')->all();
        $desired = array_values(array_unique($selection->enabled));
        $available = collect($this->registry->available())->keyBy(static fn (ProductCapabilityDefinition $definition): string => $definition->key);
        $unavailableExisting = array_values(array_diff($existingCapabilities, $available->keys()->all()));
        $desired = array_values(array_unique(array_merge($desired, $unavailableExisting)));

        if (in_array('provisionable', $desired, true) && $available->has('provisionable') && $selection->providerKey !== '') {
            $rules = $this->providerSettingRules($selection->providerKey);
            $rules['provisioningServerId'] = [
                'required',
                'integer',
                Rule::exists(ProvisioningServer::class, 'id')->where('provider_key', $selection->providerKey)->where('is_active', true),
            ];
            Validator::make([
                'provisioningServerId' => $selection->provisioningServerId,
                'providerSettings' => $selection->providerSettings,
            ], $rules)->validate();
        }

        if (in_array('domain_registration', $desired, true) && $available->has('domain_registration')) {
            $this->validateDomainProviderSelections($selection);
        }

        $managedDesired = array_values(array_filter(
            $desired,
            static function (string $key) use ($desired, $available): bool {
                $definition = $available->get($key);
                if ($definition === null) {
                    return false;
                }
                foreach ($definition->requires as $required) {
                    if (! in_array($required, $desired, true)) {
                        return false;
                    }
                }

                return true;
            },
        ));
        $desired = array_values(array_unique(array_merge($managedDesired, $unavailableExisting)));

        // Enable required dependencies first (stable order by requirement depth).
        $ordered = $desired;
        usort($ordered, static function (string $a, string $b) use ($available): int {
            $defA = $available->get($a);
            $defB = $available->get($b);

            return ($defA instanceof ProductCapabilityDefinition ? count($defA->requires) : 0)
                <=> ($defB instanceof ProductCapabilityDefinition ? count($defB->requires) : 0);
        });

        foreach ($ordered as $key) {
            if (! $available->has($key)) {
                continue;
            }
            $config = $this->configFor($key, $product, $selection);
            if (! $product->hasCapability($key)) {
                $this->capabilities->enable($product, $key, $config);
                $product->unsetRelation('capabilities');
                $product->load('capabilities');
            } elseif (in_array($key, self::CONFIGURABLE, true)) {
                $this->capabilities->syncConfig($product, $key, $config);
            }
        }

        foreach ($product->capabilities as $row) {
            if (! in_array($row->capability, $desired, true)) {
                $this->capabilities->disable($product, $row->capability);
            }
        }

        $product->refresh()->load('capabilities');

        if ($selection->stockQuantity !== null && $product->hasCapability('inventory') && app()->bound(ProductStock::class)) {
            app(ProductStock::class)->setQuantity($product, max(0, $selection->stockQuantity));
        }

        $after = $product->capabilities->pluck('capability')->sort()->values()->all();
        $this->audit->logChange('product.capabilities_updated', $product, ['capabilities' => $before], ['capabilities' => $after]);

        return $product;
    }

    /** @return list<ExtensionSettingDefinition> */
    public function providerSettingDefinitions(string $providerKey): array
    {
        if ($providerKey === '') {
            return [];
        }

        $provisioner = app(ProvisionerRegistry::class)->get($providerKey);
        if (! $provisioner instanceof ConfiguresProvisionedProducts) {
            return [];
        }

        return $provisioner->productSettings();
    }

    /** @return array<string, mixed> */
    private function configFor(string $key, Product $product, ProductCapabilitySelection $selection): array
    {
        return match ($key) {
            'shippable' => ['weight_grams' => max(0, $selection->weightGrams)],
            'subscribable' => [
                'interval' => in_array($selection->subscriptionInterval, ['day', 'week', 'month', 'year'], true)
                    ? $selection->subscriptionInterval
                    : 'month',
                'interval_count' => max(1, $selection->subscriptionIntervalCount),
                'trial_days' => max(0, $selection->subscriptionTrialDays),
            ],
            'provisionable' => [
                'server_id' => $selection->provisioningServerId,
                'provider_key' => trim($selection->providerKey) !== '' ? trim($selection->providerKey) : null,
                'provider_settings' => $this->providerSettingsForPersistence($product, $selection),
            ],
            'domain_registration' => $this->domainConfig($selection),
            'digital_secret' => [
                'source' => in_array($selection->digitalSecretSource, ['pool', 'manual', 'provider'], true)
                    ? $selection->digitalSecretSource
                    : 'pool',
            ],
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function domainConfig(ProductCapabilitySelection $selection): array
    {
        $domainName = strtolower(rtrim(trim($selection->domainName), '.'));
        $allowedTlds = array_values(array_unique(array_filter(array_map(
            static fn (string $tld): ?string => preg_match('/^[a-z0-9-]{2,63}$/', strtolower(ltrim(trim($tld), '.'))) === 1
                ? strtolower(ltrim(trim($tld), '.'))
                : null,
            preg_split('/[\s,]+/', $selection->domainAllowedTlds) ?: [],
        ))));

        return [
            'registrar_key' => trim($selection->domainRegistrarKey) !== '' ? trim($selection->domainRegistrarKey) : null,
            'dns_provider_key' => trim($selection->domainDnsProviderKey) !== '' ? trim($selection->domainDnsProviderKey) : null,
            'domain_name' => $domainName !== '' ? $domainName : null,
            'auto_renew' => $selection->domainAutoRenew,
            'years' => max(1, min(10, $selection->domainYears)),
            'allowed_tlds' => $allowedTlds !== [] ? $allowedTlds : ['test', 'invalid'],
        ];
    }

    /**
     * Secret provider settings are shown redacted; an empty or redacted value keeps the
     * stored secret while the provider stays the same.
     *
     * @return array<string, mixed>
     */
    private function providerSettingsForPersistence(Product $product, ProductCapabilitySelection $selection): array
    {
        $settings = $selection->providerSettings;
        $existing = $product->capability('provisionable')?->runtimeConfig();
        $existingProvider = is_array($existing) ? ($existing['provider_key'] ?? null) : null;
        $sameProvider = is_string($existingProvider) && $existingProvider === trim($selection->providerKey);
        $existingSettings = is_array($existing['provider_settings'] ?? null) ? $existing['provider_settings'] : [];

        foreach ($this->providerSettingDefinitions($selection->providerKey) as $definition) {
            if (! $definition->secret || ! $sameProvider) {
                continue;
            }

            $submitted = $settings[$definition->key] ?? null;
            if (($submitted === null || $submitted === '' || $submitted === '[REDACTED]')
                && array_key_exists($definition->key, $existingSettings)
            ) {
                $settings[$definition->key] = $existingSettings[$definition->key];
            }
        }

        return $settings;
    }

    /** @return array<string, list<string>> */
    private function providerSettingRules(string $providerKey): array
    {
        $rules = [];
        foreach ($this->providerSettingDefinitions($providerKey) as $definition) {
            $fieldRules = [$definition->required ? 'required' : 'nullable'];
            $fieldRules[] = $definition->type === 'boolean' ? 'boolean' : 'string';
            if ($definition->type !== 'boolean') {
                $fieldRules[] = 'max:10000';
            }
            $rules['providerSettings.'.$definition->key] = $fieldRules;
        }

        return $rules;
    }

    private function validateDomainProviderSelections(ProductCapabilitySelection $selection): void
    {
        $errors = [];
        $registrarKey = trim($selection->domainRegistrarKey);
        $dnsProviderKey = trim($selection->domainDnsProviderKey);

        if ($registrarKey !== '') {
            $registrar = $this->domainProviderFromRegistry('Agovena\\Modules\\Domains\\DomainRegistrarRegistry', $registrarKey);
            if ($registrar === null) {
                $errors['domainRegistrarKey'] = __('admin.products.validation.domain_registrar_unavailable');
            } elseif (! method_exists($registrar, 'capabilities')
                || ! in_array('registration', $registrar->capabilities(), true)
            ) {
                $errors['domainRegistrarKey'] = __('admin.products.validation.domain_registrar_registration');
            }
        }

        if ($dnsProviderKey !== '') {
            $dnsProvider = $this->domainProviderFromRegistry('Agovena\\Modules\\Domains\\DomainDnsProviderRegistry', $dnsProviderKey);
            if ($dnsProvider === null) {
                $errors['domainDnsProviderKey'] = __('admin.products.validation.domain_dns_provider_unavailable');
            } elseif (! method_exists($dnsProvider, 'capabilities')
                || ! in_array('zone_management', $dnsProvider->capabilities(), true)
            ) {
                $errors['domainDnsProviderKey'] = __('admin.products.validation.domain_dns_provider_zone_management');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function domainProviderFromRegistry(string $registryClass, string $key): ?object
    {
        if (! class_exists($registryClass) || ! app()->bound($registryClass)) {
            return null;
        }

        /** @var object $registry The container resolves a class name to an instance. */
        $registry = app($registryClass);
        if (! method_exists($registry, 'get')) {
            return null;
        }

        $provider = $registry->get($key);

        return is_object($provider) ? $provider : null;
    }
}
