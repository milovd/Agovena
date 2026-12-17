<?php

declare(strict_types=1);

namespace App\Agovena\Scaffolding;

use App\Agovena\Extensions\ExtensionCategory;

/**
 * Describes what the extension generator writes for one category: which Core
 * contracts the adapter class implements, which stub renders it, and how the
 * Extension registers it. Everything here mirrors a first-party Extension in
 * the optional-packages monorepo so the scaffold never invents an API.
 */
final readonly class ExtensionBlueprint
{
    /**
     * @param  list<string>  $contracts  Fully qualified contract names the adapter implements
     * @param  list<string>  $optionalContracts  Capability interfaces the developer may add later
     * @param  list<string>  $moduleDependencies  Module ids the manifest must declare
     * @param  list<array<string, mixed>>  $settings  Manifest settings seeded by default
     */
    public function __construct(
        public ExtensionCategory $category,
        public ?string $adapterStub,
        public string $adapterSuffix,
        public array $contracts,
        public array $optionalContracts,
        public string $registration,
        public array $moduleDependencies,
        public array $settings,
        public ?string $note = null,
    ) {}

    public static function for(ExtensionCategory $category): self
    {
        return match ($category) {
            ExtensionCategory::PaymentGateway => new self(
                category: $category,
                adapterStub: 'payment-gateway',
                adapterSuffix: 'PaymentGateway',
                contracts: ['App\Agovena\Payments\Contracts\PaymentGateway'],
                optionalContracts: [
                    'App\Agovena\Payments\Contracts\CancelsPayments',
                    'App\Agovena\Payments\Contracts\ChargesRecurringPayments',
                    'App\Agovena\Payments\Contracts\ConfiguresCheckoutMethods',
                    'App\Agovena\Payments\Contracts\HandlesProviderRefundEvents',
                    'App\Agovena\Payments\Contracts\HandlesWebhookValidation',
                    'App\Agovena\Payments\Contracts\ManagesProviderSubscriptions',
                    'App\Agovena\Payments\Contracts\OffersCheckoutMethods',
                    'App\Agovena\Payments\Contracts\OffersReusablePaymentAuthorization',
                    'App\Agovena\Payments\Contracts\RefreshesCheckoutMethods',
                    'App\Agovena\Payments\Contracts\ResolvesWebhookAttempts',
                    'App\Agovena\Payments\Contracts\SynchronizesPayments',
                    'App\Agovena\Payments\Contracts\ValidatesWebhookPayload',
                ],
                registration: 'context',
                moduleDependencies: [],
                settings: [self::apiKeySetting(connection: true)],
            ),
            ExtensionCategory::Provisioning => new self(
                category: $category,
                adapterStub: 'provisioner',
                adapterSuffix: 'Provisioner',
                contracts: [
                    'App\Agovena\Provisioning\Contracts\Provisioner',
                    'App\Agovena\Provisioning\Contracts\ProvisionerLifecycle',
                    'App\Agovena\Provisioning\Contracts\ConfiguresProvisioningServers',
                ],
                optionalContracts: [
                    'App\Agovena\Provisioning\Contracts\ChecksProvisioningStock',
                    'App\Agovena\Provisioning\Contracts\ChecksProvisioningStockVector',
                    'App\Agovena\Provisioning\Contracts\ConfiguresProvisionedProducts',
                    'App\Agovena\Provisioning\Contracts\PollsProvisionedInstances',
                    'App\Agovena\Provisioning\Contracts\ProvidesConfigurableProductOptions',
                    'App\Agovena\Provisioning\Contracts\ProvidesProvisioningCapacityRequirements',
                    'App\Agovena\Provisioning\Contracts\ProvisionerActions',
                    'App\Agovena\Provisioning\Contracts\ProvisionerPanel',
                    'App\Agovena\Provisioning\Contracts\ResolvesProvisionedServices',
                ],
                registration: 'context',
                moduleDependencies: [],
                settings: [],
            ),
            ExtensionCategory::Shipping => new self(
                category: $category,
                adapterStub: 'shipping-carrier',
                adapterSuffix: 'Carrier',
                contracts: [
                    'App\Agovena\Shipping\Contracts\ShippingCarrier',
                    'App\Agovena\Shipping\Contracts\QuotesCartRates',
                    'App\Agovena\Shipping\Contracts\CreatesCarrierShipments',
                    'App\Agovena\Shipping\Contracts\TracksShipments',
                ],
                optionalContracts: ['App\Agovena\Shipping\Contracts\QuotesShippingRates'],
                registration: 'context',
                moduleDependencies: [],
                settings: [self::apiKeySetting()],
            ),
            ExtensionCategory::Domain => new self(
                category: $category,
                adapterStub: 'domain-registrar',
                adapterSuffix: 'Registrar',
                contracts: ['Agovena\Modules\Domains\Contracts\DomainRegistrar'],
                optionalContracts: [
                    'Agovena\Modules\Domains\Contracts\RefreshesRegistrationStatus',
                    'Agovena\Modules\Domains\Contracts\DomainDnsProvider',
                ],
                registration: 'registry',
                moduleDependencies: ['domains'],
                settings: [self::apiKeySetting()],
                note: 'The registrar contracts ship with the Domains Module, not with Core. Enable that Module before this Extension.',
            ),
            ExtensionCategory::Tax => new self(
                category: $category,
                adapterStub: 'tax-rate-provider',
                adapterSuffix: 'TaxRateProvider',
                contracts: ['App\Agovena\Tax\AutomaticTaxRateProvider'],
                optionalContracts: [],
                registration: 'binding',
                moduleDependencies: [],
                settings: [self::apiKeySetting()],
                note: 'ExtensionContext has no tax registration method yet. The service provider binds the Core interface in the container instead.',
            ),
            ExtensionCategory::Notifications => new self(
                category: $category,
                adapterStub: 'push-transport',
                adapterSuffix: 'PushTransport',
                contracts: ['App\Agovena\Notifications\PushTransport'],
                optionalContracts: [],
                registration: 'binding',
                moduleDependencies: [],
                settings: [self::apiKeySetting()],
                note: 'ExtensionContext has no notifications registration method yet. The service provider binds the Core interface in the container instead.',
            ),
            ExtensionCategory::Importer => new self(
                category: $category,
                adapterStub: null,
                adapterSuffix: '',
                contracts: [],
                optionalContracts: [],
                registration: 'none',
                moduleDependencies: [],
                settings: [],
                note: 'Implement App\\Agovena\\Imports\\Contracts\\ImportSource and register it with $context->importSource() in register(); the Paymenter importer in optional-packages is the reference.',
            ),
            ExtensionCategory::Authentication,
            ExtensionCategory::Storage,
            ExtensionCategory::Analytics,
            ExtensionCategory::Other => new self(
                category: $category,
                adapterStub: null,
                adapterSuffix: '',
                contracts: [],
                optionalContracts: [],
                registration: 'none',
                moduleDependencies: [],
                settings: [],
                note: 'Core has no provider contract for this category yet. Register Admin pages, settings, and health checks through ExtensionContext.',
            ),
        };
    }

    public function hasAdapter(): bool
    {
        return $this->adapterStub !== null;
    }

    /**
     * @return list<string>
     */
    public function contractShortNames(): array
    {
        return array_map(static fn (string $contract): string => self::shortName($contract), $this->contracts);
    }

    /**
     * @return list<string>
     */
    public function optionalContractShortNames(): array
    {
        return array_map(static fn (string $contract): string => self::shortName($contract), $this->optionalContracts);
    }

    public static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    /**
     * @return array<string, mixed>
     */
    private static function apiKeySetting(bool $connection = false): array
    {
        $setting = [
            'key' => 'api_key',
            'label' => '{{ id }}::messages.settings.api_key',
            'type' => 'string',
            'secret' => true,
            'required' => true,
        ];
        if ($connection) {
            $setting['connection'] = true;
        }
        $setting['default'] = '';
        $setting['help'] = '{{ id }}::messages.settings.api_key_help';

        return $setting;
    }
}
