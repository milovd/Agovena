<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Catalog\Capabilities\ProductCapabilityDefinition;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Capabilities\ProductCapabilitySelection;
use App\Agovena\Catalog\Capabilities\SaveProductCapabilities;
use App\Agovena\Catalog\Contracts\ProductStock;
use App\Models\Product;
use App\Models\ProductCapability;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Product capabilities (physical, shippable, subscribable, downloads and the like)
 * through the same Core path as the Admin product edit screen. Only capabilities of
 * enabled Modules are offered or accepted; secret provider settings are never read
 * back in clear text.
 */
final class ProductCapabilitiesController
{
    /** Admin form field names used by the Core action, mapped to API field names. */
    private const ERROR_KEYS = [
        'provisioningServerId' => 'provisionable.server_id',
        'providerSettings.' => 'provisionable.provider_settings.',
        'domainRegistrarKey' => 'domain_registration.registrar_key',
        'domainDnsProviderKey' => 'domain_registration.dns_provider_key',
    ];

    public function __construct(private readonly ProductCapabilityRegistry $registry) {}

    public function show(Product $product): JsonResponse
    {
        return response()->json(['data' => $this->payload($product)]);
    }

    public function update(Request $request, Product $product, SaveProductCapabilities $save): JsonResponse
    {
        $available = collect($this->registry->available())->keyBy(static fn (ProductCapabilityDefinition $definition): string => $definition->key)->all();
        $data = $request->validate([
            'capabilities' => ['present', 'array', 'max:50'],
            'capabilities.*' => ['string', 'distinct', Rule::in(array_keys($available))],
            'shippable' => ['sometimes', 'array'],
            'shippable.weight_grams' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'subscribable' => ['sometimes', 'array'],
            'subscribable.interval' => ['sometimes', Rule::in(['day', 'week', 'month', 'year'])],
            'subscribable.interval_count' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'subscribable.trial_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'provisionable' => ['sometimes', 'array'],
            'provisionable.server_id' => ['sometimes', 'nullable', 'integer'],
            'provisionable.provider_key' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provisionable.provider_settings' => ['sometimes', 'array', 'max:100'],
            'provisionable.provider_settings.*' => ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_scalar($value) || (is_string($value) && mb_strlen($value) > 10000)) {
                    $fail(__('validation.string', ['attribute' => $attribute]));
                }
            }],
            'domain_registration' => ['sometimes', 'array'],
            'domain_registration.registrar_key' => ['sometimes', 'nullable', 'string', 'max:100'],
            'domain_registration.dns_provider_key' => ['sometimes', 'nullable', 'string', 'max:100'],
            'domain_registration.domain_name' => ['sometimes', 'nullable', 'string', 'max:253'],
            'domain_registration.auto_renew' => ['sometimes', 'boolean'],
            'domain_registration.years' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'domain_registration.allowed_tlds' => ['sometimes', 'array', 'max:100'],
            'domain_registration.allowed_tlds.*' => ['string', 'max:63'],
            'digital_secret' => ['sometimes', 'array'],
            'digital_secret.source' => ['sometimes', Rule::in(['pool', 'manual', 'provider'])],
            'stock_quantity' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
        ]);

        /** @var list<string> $requested */
        $requested = array_values(array_map('strval', $data['capabilities']));
        foreach ($requested as $key) {
            $missing = array_diff($available[$key]->requires, $requested);
            if ($missing !== []) {
                throw ValidationException::withMessages(['capabilities' => __('api.admin.capability_requires', [
                    'capability' => $key,
                    'requires' => implode(', ', $missing),
                ])]);
            }
        }

        $selection = $this->selection($product, $requested, $data);
        try {
            $save->handle($product, $selection);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($this->apiErrors($exception->errors()));
        }

        return response()->json(['data' => $this->payload($product->refresh())]);
    }

    /**
     * Starts from the stored settings so a request only has to send what changes.
     *
     * @param  list<string>  $requested
     * @param  array<string, mixed>  $data
     */
    private function selection(Product $product, array $requested, array $data): ProductCapabilitySelection
    {
        $selection = ProductCapabilitySelection::fromProduct($product);
        $selection->enabled = $requested;

        $shippable = (array) ($data['shippable'] ?? []);
        if (array_key_exists('weight_grams', $shippable)) {
            $selection->weightGrams = (int) $shippable['weight_grams'];
        }

        $subscribable = (array) ($data['subscribable'] ?? []);
        if (array_key_exists('interval', $subscribable)) {
            $selection->subscriptionInterval = (string) $subscribable['interval'];
        }
        if (array_key_exists('interval_count', $subscribable)) {
            $selection->subscriptionIntervalCount = (int) $subscribable['interval_count'];
        }
        if (array_key_exists('trial_days', $subscribable)) {
            $selection->subscriptionTrialDays = (int) $subscribable['trial_days'];
        }

        $provisionable = (array) ($data['provisionable'] ?? []);
        if (array_key_exists('server_id', $provisionable)) {
            $selection->provisioningServerId = $provisionable['server_id'] === null ? null : (int) $provisionable['server_id'];
        }
        if (array_key_exists('provider_key', $provisionable)) {
            $selection->providerKey = trim((string) ($provisionable['provider_key'] ?? ''));
        }
        if (array_key_exists('provider_settings', $provisionable) && is_array($provisionable['provider_settings'])) {
            /** @var array<string, mixed> $settings */
            $settings = $provisionable['provider_settings'];
            $selection->providerSettings = $settings;
        }

        $domain = (array) ($data['domain_registration'] ?? []);
        if (array_key_exists('registrar_key', $domain)) {
            $selection->domainRegistrarKey = (string) ($domain['registrar_key'] ?? '');
        }
        if (array_key_exists('dns_provider_key', $domain)) {
            $selection->domainDnsProviderKey = (string) ($domain['dns_provider_key'] ?? '');
        }
        if (array_key_exists('domain_name', $domain)) {
            $selection->domainName = (string) ($domain['domain_name'] ?? '');
        }
        if (array_key_exists('auto_renew', $domain)) {
            $selection->domainAutoRenew = (bool) $domain['auto_renew'];
        }
        if (array_key_exists('years', $domain)) {
            $selection->domainYears = (int) $domain['years'];
        }
        if (array_key_exists('allowed_tlds', $domain) && is_array($domain['allowed_tlds'])) {
            $selection->domainAllowedTlds = implode(', ', array_map('strval', $domain['allowed_tlds']));
        }

        $digital = (array) ($data['digital_secret'] ?? []);
        if (array_key_exists('source', $digital)) {
            $selection->digitalSecretSource = (string) $digital['source'];
        }

        if (array_key_exists('stock_quantity', $data)) {
            $selection->stockQuantity = (int) $data['stock_quantity'];
        }

        return $selection;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    private function apiErrors(array $errors): array
    {
        $mapped = [];
        foreach ($errors as $key => $messages) {
            foreach (self::ERROR_KEYS as $from => $to) {
                if ($key === $from || (str_ends_with($from, '.') && str_starts_with($key, $from))) {
                    $key = $to.substr($key, strlen($from));
                    break;
                }
            }
            $mapped[$key] = $messages;
        }

        return $mapped;
    }

    /** @return array<string, mixed> */
    private function payload(Product $product): array
    {
        $product->load('capabilities');
        $rows = $product->capabilities->keyBy('capability');
        $availableKeys = $this->registry->availableKeys();
        $enabled = $rows->keys()->map(static fn (mixed $key): string => (string) $key)->sort()->values()->all();

        return [
            'product_id' => $product->id,
            'enabled' => $enabled,
            'unavailable' => array_values(array_diff($enabled, $availableKeys)),
            'capabilities' => array_map(static function (ProductCapabilityDefinition $definition) use ($rows): array {
                $row = $rows->get($definition->key);

                return [
                    'key' => $definition->key,
                    'label' => __($definition->label),
                    'description' => $definition->description === '' ? null : __($definition->description),
                    'requires' => $definition->requires,
                    'module' => $definition->providedByModule,
                    'enabled' => $row instanceof ProductCapability,
                    // The public config: secret provider settings are already redacted.
                    'config' => $row instanceof ProductCapability && $row->config !== [] ? $row->config : null,
                ];
            }, $this->registry->available()),
            'stock_quantity' => app()->bound(ProductStock::class) && $product->hasCapability('inventory')
                ? app(ProductStock::class)->quantityFor($product)
                : null,
        ];
    }
}
