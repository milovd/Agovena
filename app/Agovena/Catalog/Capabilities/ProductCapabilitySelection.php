<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

use App\Agovena\Catalog\Contracts\ProductStock;
use App\Models\Product;

/**
 * The capability form of one product: which capabilities should be on and the
 * settings of the configurable ones. Built from the stored product so callers only
 * override what they change.
 */
final class ProductCapabilitySelection
{
    /**
     * @param  list<string>  $enabled
     * @param  array<string, mixed>  $providerSettings
     */
    public function __construct(
        public array $enabled = [],
        public int $weightGrams = 0,
        public string $subscriptionInterval = 'month',
        public int $subscriptionIntervalCount = 1,
        public int $subscriptionTrialDays = 0,
        public string $providerKey = '',
        public ?int $provisioningServerId = null,
        public array $providerSettings = [],
        public string $domainRegistrarKey = '',
        public string $domainDnsProviderKey = '',
        public string $domainName = '',
        public bool $domainAutoRenew = false,
        public int $domainYears = 1,
        public string $domainAllowedTlds = 'test, invalid',
        public string $digitalSecretSource = 'pool',
        public ?int $stockQuantity = null,
    ) {}

    public static function fromProduct(Product $product): self
    {
        $selection = new self;
        $product->loadMissing('capabilities');

        foreach ($product->capabilities as $row) {
            $selection->enabled[] = $row->capability;
            $config = $row->config ?? [];
            if ($row->capability === 'shippable') {
                $selection->weightGrams = (int) ($config['weight_grams'] ?? 0);
            }
            if ($row->capability === 'subscribable') {
                $selection->subscriptionInterval = (string) ($config['interval'] ?? 'month');
                $selection->subscriptionIntervalCount = max(1, (int) ($config['interval_count'] ?? 1));
                $selection->subscriptionTrialDays = max(0, (int) ($config['trial_days'] ?? 0));
            }
            if ($row->capability === 'provisionable') {
                $selection->providerKey = (string) ($config['provider_key'] ?? '');
                $serverId = $config['server_id'] ?? null;
                $selection->provisioningServerId = is_numeric($serverId) ? (int) $serverId : null;
                $settings = $config['provider_settings'] ?? [];
                $selection->providerSettings = is_array($settings) ? $settings : [];
            }
            if ($row->capability === 'domain_registration') {
                $selection->domainRegistrarKey = (string) ($config['registrar_key'] ?? '');
                $selection->domainDnsProviderKey = (string) ($config['dns_provider_key'] ?? '');
                $selection->domainName = (string) ($config['domain_name'] ?? '');
                $selection->domainAutoRenew = (bool) ($config['auto_renew'] ?? false);
                $selection->domainYears = max(1, (int) ($config['years'] ?? 1));
                $allowedTlds = $config['allowed_tlds'] ?? ['test', 'invalid'];
                $selection->domainAllowedTlds = is_array($allowedTlds)
                    ? implode(', ', array_map('strval', $allowedTlds))
                    : (string) $allowedTlds;
            }
            if ($row->capability === 'digital_secret') {
                $source = (string) ($config['source'] ?? 'pool');
                $selection->digitalSecretSource = in_array($source, ['pool', 'manual', 'provider'], true) ? $source : 'pool';
            }
        }

        if (app()->bound(ProductStock::class)) {
            $selection->stockQuantity = app(ProductStock::class)->quantityFor($product);
        }

        return $selection;
    }
}
