<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Products;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Capabilities\ProductCapabilitySelection;
use App\Agovena\Catalog\Capabilities\SaveProductCapabilities;
use App\Agovena\Catalog\Contracts\ProductStock;
use App\Agovena\Catalog\DeleteProduct;
use App\Agovena\Catalog\ProductGallery;
use App\Agovena\Catalog\SyncProductCurrencyPrices;
use App\Agovena\Catalog\UpdateProduct;
use App\Agovena\Extensions\ExtensionConfigurationStatus;
use App\Agovena\Extensions\ExtensionSettingDefinition;
use App\Agovena\Provisioning\Contracts\ConfiguresProvisioningServers;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Provisioning\ProvisioningServerConfiguration;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Product;
use App\Models\ProvisioningServer;
use App\Support\MoneyFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

final class Edit extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Product $product;

    public string $name = '';

    public string $subtitle = '';

    public string $slug = '';

    public string $sku = '';

    public string $description = '';

    /** @var array<string, array<string, string>> Name, subtitle and description per extra store language. */
    public array $translations = [];

    /** @var list<array{label: string, value: string}> */
    public array $specRows = [
        ['label' => '', 'value' => ''],
    ];

    public bool $show_details = true;

    public bool $show_specifications = true;

    public bool $show_delivery_card = true;

    public string $delivery_title = '';

    public string $delivery_text = '';

    public bool $show_returns_card = true;

    public string $returns_title = '';

    public string $returns_text = '';

    public string $status = 'draft';

    public string $price = '0.00';

    public string $currency = 'EUR';

    /** @var array<string, string> Major-unit overrides keyed by currency code (empty = no override). */
    public array $currencyPrices = [];

    public ?int $category_id = null;

    /** @var list<TemporaryUploadedFile>|TemporaryUploadedFile|null */
    public $uploads = null;

    public bool $confirmingDelete = false;

    /** @var array<string, bool> */
    public array $capabilityEnabled = [];

    public string $sellingPreset = '';

    public bool $hostedServiceSubscription = false;

    public int $stockQuantity = 0;

    public int $weightGrams = 0;

    public string $subscriptionInterval = 'month';

    public int $subscriptionIntervalCount = 1;

    public int $subscriptionTrialDays = 0;

    public string $providerKey = '';

    public ?int $provisioningServerId = null;

    /** @var array<string, mixed> */
    public array $providerSettings = [];

    public string $domainRegistrarKey = '';

    public string $domainDnsProviderKey = '';

    public string $domainName = '';

    public bool $domainAutoRenew = false;

    public int $domainYears = 1;

    public string $domainAllowedTlds = 'test, invalid';

    public string $digitalSecretSource = 'pool';

    public function mount(Product $product): void
    {
        $this->authorize('products.update');

        $this->product = $product->load(['images', 'capabilities', 'currencyPrices']);
        $this->name = $product->name;
        $this->subtitle = (string) $product->subtitle;
        $this->slug = $product->slug;
        $this->sku = (string) $product->sku;
        $this->description = (string) $product->description;
        $this->translations = is_array($product->translations) ? $product->translations : [];
        $this->show_details = (bool) $product->show_details;
        $this->show_specifications = (bool) $product->show_specifications;
        $this->show_delivery_card = $product->show_delivery_card ?? ! $product->hasCapability('domain_registration');
        $this->delivery_title = (string) $product->delivery_title;
        $this->delivery_text = (string) $product->delivery_text;
        $this->show_returns_card = $product->show_returns_card ?? ! $product->hasCapability('domain_registration');
        $this->returns_title = (string) $product->returns_title;
        $this->returns_text = (string) $product->returns_text;
        $this->status = $product->status->value;
        $this->price = MoneyFormatter::majorInputFromMinor($product->price_amount, $product->currency);
        $this->currency = $product->currency;
        $this->category_id = $product->category_id;
        $this->currencyPrices = $this->emptyCurrencyPriceInputs($product->currency);
        foreach ($product->currencyPrices as $row) {
            $this->currencyPrices[strtoupper($row->currency)] = MoneyFormatter::majorInputFromMinor(
                $row->price_amount,
                $row->currency,
            );
        }

        /** @var list<array{label: string, value: string}> $specs */
        $specs = $product->specifications ?? [];
        $this->specRows = $specs === []
            ? [['label' => '', 'value' => '']]
            : array_map(static fn (array $row): array => [
                'label' => $row['label'],
                'value' => $row['value'],
            ], $specs);

        foreach ($product->capabilities as $row) {
            $this->capabilityEnabled[$row->capability] = true;
            if ($row->capability === 'shippable') {
                $this->weightGrams = (int) (($row->config['weight_grams'] ?? 0));
            }
            if ($row->capability === 'subscribable') {
                $this->subscriptionInterval = (string) ($row->config['interval'] ?? 'month');
                $this->subscriptionIntervalCount = max(1, (int) ($row->config['interval_count'] ?? 1));
                $this->subscriptionTrialDays = max(0, (int) ($row->config['trial_days'] ?? 0));
            }
            if ($row->capability === 'provisionable') {
                $this->providerKey = (string) ($row->config['provider_key'] ?? '');
                $serverId = $row->config['server_id'] ?? null;
                $this->provisioningServerId = is_numeric($serverId) ? (int) $serverId : null;
                $settings = $row->config['provider_settings'] ?? [];
                $this->providerSettings = is_array($settings) ? $settings : [];
            }
            if ($row->capability === 'domain_registration') {
                $this->domainRegistrarKey = (string) ($row->config['registrar_key'] ?? '');
                $this->domainDnsProviderKey = (string) ($row->config['dns_provider_key'] ?? '');
                $this->domainName = (string) ($row->config['domain_name'] ?? '');
                $this->domainAutoRenew = (bool) ($row->config['auto_renew'] ?? false);
                $this->domainYears = max(1, (int) ($row->config['years'] ?? 1));
                $allowedTlds = $row->config['allowed_tlds'] ?? ['test', 'invalid'];
                $this->domainAllowedTlds = is_array($allowedTlds)
                    ? implode(', ', array_map('strval', $allowedTlds))
                    : (string) $allowedTlds;
            }
            if ($row->capability === 'digital_secret') {
                $source = (string) ($row->config['source'] ?? 'pool');
                $this->digitalSecretSource = in_array($source, ['pool', 'manual', 'provider'], true)
                    ? $source
                    : 'pool';
            }
        }

        if (app()->bound(ProductStock::class)) {
            $this->stockQuantity = app(ProductStock::class)
                ->quantityFor($product);
        }
    }

    public function updatedCurrency(string $value): void
    {
        $this->currencyPrices = $this->emptyCurrencyPriceInputs($value);
        foreach ($this->product->currencyPrices as $row) {
            $code = strtoupper($row->currency);
            if ($code === strtoupper($value)) {
                continue;
            }
            $this->currencyPrices[$code] = MoneyFormatter::majorInputFromMinor(
                $row->price_amount,
                $row->currency,
            );
        }
    }

    public function addSpecRow(): void
    {
        $this->specRows[] = ['label' => '', 'value' => ''];
    }

    public function removeSpecRow(int $index): void
    {
        $specRows = $this->specRows;
        unset($specRows[$index]);
        $this->specRows = array_values($specRows);
        if ($this->specRows === []) {
            $this->specRows = [['label' => '', 'value' => '']];
        }
    }

    public function applyPreset(string $preset): void
    {
        $available = collect(app(ProductCapabilityRegistry::class)->available())
            ->pluck('key')
            ->all();

        if ($preset === 'simple') {
            foreach (array_keys($this->capabilityEnabled) as $key) {
                $this->capabilityEnabled[$key] = false;
            }
            foreach ($available as $key) {
                $this->capabilityEnabled[$key] = false;
            }
        }

        $requested = match ($preset) {
            'physical' => ['physical', 'inventory', 'shippable'],
            'digital' => ['digital_secret'],
            'downloadable' => ['digital'],
            'subscription' => ['subscribable'],
            'hosted_service' => $this->hostedServiceSubscription
                ? ['provisionable', 'subscribable']
                : ['provisionable'],
            'event_ticket' => ['event_ticket'],
            default => [],
        };

        foreach ($requested as $key) {
            if (in_array($key, $available, true)) {
                $this->capabilityEnabled[$key] = true;
            }
        }

        $this->sellingPreset = in_array($preset, [
            'simple',
            'physical',
            'digital',
            'downloadable',
            'subscription',
            'hosted_service',
            'event_ticket',
        ], true) ? $preset : 'simple';
    }

    public function updatedHostedServiceSubscription(): void
    {
        if ($this->sellingPreset === 'hosted_service') {
            $this->applyPreset('hosted_service');
        }
    }

    public function updatedUploads(ProductGallery $gallery): void
    {
        $this->authorize('products.update');

        $this->validate([
            'uploads' => ['required'],
            'uploads.*' => ['image', 'mimes:'.ProductGallery::ALLOWED_MIMES, 'max:'.ProductGallery::MAX_KILOBYTES],
        ]);

        $files = is_array($this->uploads) ? $this->uploads : [$this->uploads];
        $gallery->add($this->product, array_filter(
            $files,
            static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile,
        ));

        $this->uploads = null;
        $this->product->refresh()->load('images');
        session()->flash('status', __('admin.products.flash.photos_uploaded'));
    }

    public function setPrimaryImage(int $imageId, ProductGallery $gallery): void
    {
        $this->authorize('products.update');

        $gallery->setPrimary($this->product, $gallery->find($this->product, $imageId));
        $this->product->refresh()->load('images');
        session()->flash('status', __('admin.products.flash.primary_updated'));
    }

    public function moveImage(int $imageId, string $direction, ProductGallery $gallery): void
    {
        $this->authorize('products.update');

        $gallery->move($this->product, $gallery->find($this->product, $imageId), $direction);
        $this->product->refresh()->load('images');
    }

    public function removeImage(int $imageId, ProductGallery $gallery): void
    {
        $this->authorize('products.update');

        $gallery->remove($this->product, $gallery->find($this->product, $imageId));
        $this->product->refresh()->load('images');
        session()->flash('status', __('admin.products.flash.photo_removed'));
    }

    public function save(UpdateProduct $update, SyncProductCurrencyPrices $syncPrices): void
    {
        $this->authorize('products.update');

        $currencyRule = Currency::query()->where('is_active', true)->exists()
            ? Rule::exists('currencies', 'code')->where('is_active', true)
            : ['string', 'size:3'];

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($this->product->id)],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($this->product->id)],
            'description' => ['nullable', 'string'],
            'translations' => ['array'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.subtitle' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => ['nullable', 'string', 'max:20000'],
            'specRows' => ['array'],
            'specRows.*.label' => ['nullable', 'string', 'max:120'],
            'specRows.*.value' => ['nullable', 'string', 'max:255'],
            'show_details' => ['boolean'],
            'show_specifications' => ['boolean'],
            'show_delivery_card' => ['boolean'],
            'delivery_title' => ['nullable', 'string', 'max:120'],
            'delivery_text' => ['nullable', 'string', 'max:1000'],
            'show_returns_card' => ['boolean'],
            'returns_title' => ['nullable', 'string', 'max:120'],
            'returns_text' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'price' => ['required', 'string', 'max:20'],
            'currency' => ['required', $currencyRule],
            'currencyPrices' => ['array'],
            'currencyPrices.*' => ['nullable', 'string', 'max:20'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        try {
            $priceAmount = MoneyFormatter::minorFromMajorInput($data['price'], $data['currency']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'price' => $e->getMessage(),
            ]);
        }

        $overrideMinors = [];
        foreach ($data['currencyPrices'] as $code => $major) {
            $code = strtoupper((string) $code);
            $major = trim((string) $major);
            if ($major === '' || $code === strtoupper($data['currency'])) {
                continue;
            }
            try {
                $overrideMinors[$code] = MoneyFormatter::minorFromMajorInput($major, $code);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages([
                    'currencyPrices.'.$code => $e->getMessage(),
                ]);
            }
        }

        $update->handle($this->product, [
            'name' => $data['name'],
            'subtitle' => $data['subtitle'] ?: null,
            'slug' => $data['slug'] ?: null,
            'sku' => $data['sku'] ?: null,
            'description' => $data['description'] ?: null,
            'translations' => $data['translations'] ?? [],
            'specifications' => $data['specRows'],
            'show_details' => (bool) $data['show_details'],
            'show_specifications' => (bool) $data['show_specifications'],
            'show_delivery_card' => (bool) $data['show_delivery_card'],
            'delivery_title' => $data['delivery_title'] ?: null,
            'delivery_text' => $data['delivery_text'] ?: null,
            'show_returns_card' => (bool) $data['show_returns_card'],
            'returns_title' => $data['returns_title'] ?: null,
            'returns_text' => $data['returns_text'] ?: null,
            'status' => $data['status'],
            'price_amount' => $priceAmount,
            'currency' => $data['currency'],
            'category_id' => $data['category_id'],
        ]);

        $syncPrices->handle(
            $this->product->fresh()
                ?? throw (new ModelNotFoundException)->setModel(Product::class, [$this->product->getKey()]),
            $overrideMinors,
        );

        $this->product->refresh()->load(['images', 'currencyPrices']);
        session()->flash('status', __('admin.products.flash.updated'));
    }

    public function saveCapabilities(SaveProductCapabilities $save): void
    {
        $this->authorize('products.update');

        $this->product = $save->handle($this->product, new ProductCapabilitySelection(
            enabled: array_keys(array_filter($this->capabilityEnabled)),
            weightGrams: $this->weightGrams,
            subscriptionInterval: $this->subscriptionInterval,
            subscriptionIntervalCount: $this->subscriptionIntervalCount,
            subscriptionTrialDays: $this->subscriptionTrialDays,
            providerKey: $this->providerKey,
            provisioningServerId: $this->provisioningServerId,
            providerSettings: $this->providerSettings,
            domainRegistrarKey: $this->domainRegistrarKey,
            domainDnsProviderKey: $this->domainDnsProviderKey,
            domainName: $this->domainName,
            domainAutoRenew: $this->domainAutoRenew,
            domainYears: $this->domainYears,
            domainAllowedTlds: $this->domainAllowedTlds,
            digitalSecretSource: $this->digitalSecretSource,
            stockQuantity: $this->stockQuantity,
        ));

        $provisionable = $this->product->capability('provisionable');
        $publicSettings = $provisionable?->config['provider_settings'] ?? [];
        $this->providerSettings = is_array($publicSettings) ? $publicSettings : [];

        foreach ($this->product->capabilities as $row) {
            $this->capabilityEnabled[$row->capability] = true;
        }

        session()->flash('status', __('admin.products.flash.capabilities_updated'));
    }

    public function setDraft(): void
    {
        $this->authorize('products.update');

        $this->product->forceFill([
            'status' => ProductStatus::Draft,
        ])->save();

        $this->status = ProductStatus::Draft->value;
        session()->flash('status', __('admin.products.flash.set_draft'));
    }

    public function confirmDelete(): void
    {
        $this->authorize('products.delete');
        $this->confirmingDelete = true;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDelete = false;
    }

    public function deleteProduct(DeleteProduct $delete): void
    {
        $this->authorize('products.delete');

        try {
            $delete->handle($this->product);
            session()->flash('status', __('admin.products.flash.deleted'));
            $this->redirect(route('admin.products.index'), navigate: true);
        } catch (ValidationException $e) {
            $this->confirmingDelete = false;
            session()->flash('error', $e->errors()['product'][0] ?? $e->getMessage());
        }
    }

    public function updatedProviderKey(): void
    {
        $defaults = [];
        foreach ($this->providerSettingDefinitions() as $definition) {
            $defaults[$definition->key] = $this->providerSettings[$definition->key] ?? $definition->default ?? '';
        }
        $this->providerSettings = $defaults;
    }

    public function updatedProvisioningServerId(?int $serverId): void
    {
        if ($serverId === null) {
            return;
        }
        $server = ProvisioningServer::query()->where('is_active', true)->find($serverId);
        if ($server !== null) {
            $this->providerKey = $server->provider_key;
            $this->updatedProviderKey();
        }
    }

    /**
     * @return list<ExtensionSettingDefinition>
     */
    private function providerSettingDefinitions(): array
    {
        return app(SaveProductCapabilities::class)->providerSettingDefinitions($this->providerKey);
    }

    public function render(AdminRegistrar $admin, DeleteProduct $delete, ProductCapabilityRegistry $capabilities): View
    {
        $this->authorize('products.update');
        $provisioners = collect(app(ProvisionerRegistry::class)->all())
            ->map(static fn ($provisioner): array => [
                'id' => $provisioner->id(),
                'label' => $provisioner->label(),
            ])
            ->all();

        $productTabs = array_values(array_filter(
            $admin->productTabs(),
            static fn ($tab): bool => $tab->permission === null || auth()->user()?->can($tab->permission) === true,
        ));
        $provisioningServers = collect(app(ProvisionerRegistry::class)->all())
            ->contains(static fn ($provisioner): bool => $provisioner instanceof ConfiguresProvisioningServers)
            ? ProvisioningServer::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('livewire.admin.products.form', [
            'categories' => Category::query()->orderBy('name')->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'mode' => 'edit',
            'galleryImages' => $this->product->images,
            'isReferenced' => $delete->isReferencedByOrders($this->product),
            'availableCapabilities' => $capabilities->available(),
            'isOrderable' => ! $this->product->status->isPurchasable()
                || $capabilities->productIsAvailable($this->product->load('capabilities')),
            'provisioners' => $provisioners,
            'canConfigureProvisioning' => $provisioners !== [],
            'providerSettingDefinitions' => $this->providerSettingDefinitions(),
            'domainRegistrars' => $this->domainProviderOptions('Agovena\\Modules\\Domains\\DomainRegistrarRegistry'),
            'domainDnsProviders' => $this->domainProviderOptions('Agovena\\Modules\\Domains\\DomainDnsProviderRegistry'),
            'provisioningServers' => $provisioningServers,
            'unconfiguredServerIds' => app(ProvisioningServerConfiguration::class)->unconfiguredIds($provisioningServers),
            'productTabs' => $productTabs,
        ])->layout('layouts.admin', [
            'title' => __('admin.products.form.edit_title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /** @return list<array{key: string, capabilities: list<string>, configured: bool}> */
    private function domainProviderOptions(string $registryClass): array
    {
        if (! class_exists($registryClass) || ! app()->bound($registryClass)) {
            return [];
        }

        $configuration = app(ExtensionConfigurationStatus::class);

        return collect(app($registryClass)->all())
            ->map(static fn (object $provider): array => [
                'key' => (string) $provider->key(),
                'capabilities' => array_values(array_map('strval', $provider->capabilities())),
                'configured' => $configuration->runtimeIsConfigured($provider),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function emptyCurrencyPriceInputs(string $nativeCurrency): array
    {
        $native = strtoupper($nativeCurrency);
        $inputs = [];
        foreach (Currency::query()->where('is_active', true)->orderBy('code')->pluck('code') as $code) {
            $code = strtoupper((string) $code);
            if ($code === $native) {
                continue;
            }
            $inputs[$code] = '';
        }

        return $inputs;
    }
}
