<?php

declare(strict_types=1);

use Agovena\Extensions\Pterodactyl\HttpPterodactylApi;
use Agovena\Extensions\Pterodactyl\PterodactylApi;
use Agovena\Extensions\Pterodactyl\PterodactylPanelUrl;
use Agovena\Extensions\Pterodactyl\PterodactylProviderException;
use Agovena\Extensions\Pterodactyl\PterodactylProvisioner;
use Agovena\Extensions\Pterodactyl\PterodactylServer;
use Agovena\Extensions\Pterodactyl\PterodactylStatusMapper;
use Agovena\Modules\Provisioning\CapacityReservationService;
use Agovena\Modules\Provisioning\EloquentProvisionedServiceResolver;
use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\Servers as ProvisioningServers;
use Agovena\Modules\Provisioning\Http\Livewire\Customer\ServiceShow;
use Agovena\Modules\Provisioning\Models\CapacityReservation;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use Agovena\Modules\Provisioning\ProvisioningOrchestrator;
use Agovena\Modules\Provisioning\ProvisioningService;
use Agovena\Modules\Provisioning\ServiceInstanceRuntimeSecretStore;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Customer\AddressData;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Provisioning\Contracts\Provisioner;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Provisioning\RunProvisionerAction;
use App\Agovena\Provisioning\ServiceInstanceInfo;
use App\Enums\ProductOptionType;
use App\Livewire\Admin\Products\Create as CreateProductForm;
use App\Livewire\Admin\Products\Edit as EditProductForm;
use App\Livewire\Admin\Products\OptionsEditor;
use App\Livewire\Storefront\ProductConfigure;
use App\Models\Customer;
use App\Models\ExtensionSetting;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;
use App\Models\ProvisioningServer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FakePterodactylApi;

uses(CreatesStaff::class);

function enablePterodactyl(?FakePterodactylApi $api = null): FakePterodactylApi
{
    app(ModuleManager::class)->discover();
    app(ExtensionManager::class)->discover();
    $api ??= new FakePterodactylApi;
    app()->instance(PterodactylApi::class, $api);
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    installAndEnableExtension('pterodactyl');
    app()->forgetInstance(PterodactylProvisioner::class);

    $settings = app(ExtensionSettingsRepository::class);
    $settings->set('pterodactyl', 'panel_url', 'https://panel.example.test');
    $settings->set('pterodactyl', 'application_api_key', '[REDACTED]', secret: true);
    $settings->set('pterodactyl', 'client_api_key', '[REDACTED]', secret: true);
    $settings->set('pterodactyl', 'user_id', '1');
    $settings->set('pterodactyl', 'verify_tls', true);
    $settings->set('pterodactyl', 'timeout', '15');

    return $api;
}

test('server connections are extension driven and encrypt their credentials', function () {
    enablePterodactyl();

    Livewire::actingAs($this->createStaff())
        ->test(ProvisioningServers::class)
        ->set('name', 'Primary panel')
        ->set('providerKey', 'pterodactyl')
        ->set('settings.panel_url', 'https://panel.example.test')
        ->set('settings.application_api_key', '[REDACTED]')
        ->set('settings.user_id', '1')
        ->call('save')
        ->assertHasNoErrors();

    $server = ProvisioningServer::query()->where('name', 'Primary panel')->firstOrFail();
    $raw = (string) DB::table('provisioning_servers')->where('id', $server->id)->value('settings');

    expect($server->settings['application_api_key'])->toBe('[REDACTED]')
        ->and($raw)->not->toContain('[REDACTED]');
});

test('product creation exposes and persists pterodactyl automation only when the integration is enabled', function () {
    enablePterodactyl();
    $server = ProvisioningServer::query()->create([
        'name' => 'Primary panel',
        'provider_key' => 'pterodactyl',
        'settings' => [
            'panel_url' => 'https://panel.example.test',
            'application_api_key' => '[REDACTED]',
            'client_api_key' => '[REDACTED]',
            'user_id' => '1',
            'verify_tls' => true,
            'timeout' => '15',
        ],
        'is_active' => true,
    ]);

    Livewire::actingAs($this->createStaff())
        ->test(CreateProductForm::class)
        ->assertSee(__('admin.products.tabs.automation'))
        ->set('configureProvisioning', true)
        ->assertSee('Primary panel')
        ->set('provisioningServerId', $server->id)
        ->assertSee(__('pterodactyl::messages.product.location_id'))
        ->set('name', 'Managed Game Server')
        ->set('price', '19.99')
        ->set('currency', 'EUR')
        ->set('providerSettings.location_id', '1')
        ->set('providerSettings.nest_id', '1')
        ->set('providerSettings.egg_id', '15')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::query()->where('slug', 'managed-game-server')->firstOrFail();
    $capability = $product->capability('provisionable');

    expect($capability)->not->toBeNull()
        ->and($capability->config['server_id'] ?? null)->toBe($server->id)
        ->and($capability->config['provider_key'] ?? null)->toBe('pterodactyl')
        ->and($capability->config['provider_settings']['egg_id'] ?? null)->toBe('15');
});

test('pterodactyl product mappings require location nest and egg', function () {
    enablePterodactyl();
    $product = Product::factory()->create();

    Livewire::actingAs($this->createStaff())
        ->test(EditProductForm::class, ['product' => $product])
        ->call('applyPreset', 'hosted_service')
        ->set('providerKey', 'pterodactyl')
        ->set('providerSettings.location_id', '')
        ->set('providerSettings.nest_id', '')
        ->set('providerSettings.egg_id', '')
        ->call('saveCapabilities')
        ->assertHasErrors([
            'providerSettings.location_id',
            'providerSettings.nest_id',
            'providerSettings.egg_id',
        ]);
});

test('pterodactyl selected server capacity keys retain location boundaries', function () {
    enablePterodactyl();
    $provisioner = app(PterodactylProvisioner::class);

    $connection = [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'user_id' => '1',
    ];
    $first = $provisioner->capacityKeyForSettings(['location_id' => '1'], 7, $connection);
    $samePool = $provisioner->capacityKeyForSettings(['location_id' => '1'], 8, $connection);
    $samePoolTrailingSlash = $provisioner->capacityKeyForSettings(['location_id' => '1'], 8, array_merge($connection, [
        'panel_url' => 'https://panel.example.test/',
    ]));
    $secondPanel = $provisioner->capacityKeyForSettings(['location_id' => '1'], 8, array_merge($connection, [
        'panel_url' => 'https://secondary-panel.example.test',
    ]));

    expect($first)->toBe($samePool)
        ->and($first)->toBe($samePoolTrailingSlash)
        ->and($first)->not->toBe($secondPanel)
        ->and($first)->not->toBe('');
});

test('pterodactyl rejects invalid canonical relationship ids instead of using alternates', function () {
    enablePterodactyl();
    $provisioner = app(PterodactylProvisioner::class);
    $method = new ReflectionMethod($provisioner, 'serverRelatedId');

    expect($method->invoke($provisioner, [
        'node_id' => 0,
        'node' => ['id' => 7],
    ], ['node_id', 'node']))->toBeNull();
});

test('pterodactyl selected server without a snapshot has no capacity key', function () {
    enablePterodactyl();
    expect(app(PterodactylProvisioner::class)->capacityKeyForSettings(['location_id' => '1'], 7, null))
        ->toBe('');
});

test('pterodactyl capacity keys remove the default https port', function () {
    enablePterodactyl();
    $provisioner = app(PterodactylProvisioner::class);
    $base = ['panel_url' => 'https://panel.example.test', 'application_api_key' => '[REDACTED]', 'user_id' => '1'];
    $withPort = array_merge($base, ['panel_url' => 'https://panel.example.test:443']);

    expect($provisioner->capacityKeyForSettings(['location_id' => '1'], 7, $base))
        ->toBe($provisioner->capacityKeyForSettings(['location_id' => '1'], 7, $withPort));
});

test('pterodactyl maps malformed suspended values to manual review', function () {
    expect(PterodactylStatusMapper::lifecycleStatus(['status' => 'active', 'suspended' => 'false']))
        ->toBe('manual_review');
});

test('pterodactyl rejects an empty server identifier', function () {
    enablePterodactyl();
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'user_id' => '1',
    ]);
    Http::fake([
        'https://panel.example.test/api/application/servers/10*' => Http::response([
            'data' => ['attributes' => ['id' => 10, 'identifier' => '']],
        ]),
    ]);

    expect(fn () => $api->getServer(10))
        ->toThrow(PterodactylProviderException::class);
});

test('pterodactyl server validation requires a user id', function () {
    $api = enablePterodactyl();
    $result = app(PterodactylProvisioner::class)->testServer([
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'user_id' => '',
    ]);

    expect($result->ok)->toBeFalse();
});

test('unknown pterodactyl statuses require manual review', function () {
    expect(PterodactylStatusMapper::lifecycleStatus(['status' => 'transferring']))
        ->toBe('manual_review')
        ->and(PterodactylStatusMapper::lifecycleStatus([]))
        ->toBe('manual_review');
});

test('pterodactyl credentials are encrypted and never redisplayed', function () {
    enablePterodactyl();
    $row = ExtensionSetting::query()
        ->where('extension_id', 'pterodactyl')
        ->where('key', 'application_api_key')
        ->first();

    expect($row)->not->toBeNull()
        ->and($row->is_secret)->toBeTrue()
        ->and($row->value)->not->toContain('[REDACTED]')
        ->and(Crypt::decryptString((string) $row->value))->toBe('[REDACTED]');
});

function pterodactylBilling(): AddressData
{
    return AddressData::fromArray([
        'name' => 'Panel Buyer',
        'line1' => 'Street 1',
        'city' => 'Amsterdam',
        'postal_code' => '1000 AA',
        'country' => 'NL',
    ]);
}

/**
 * @param  array<string, mixed>  $settings
 */
function makePterodactylProduct(array $settings = []): Product
{
    $product = Product::factory()->active()->create(['price_amount' => 5000]);
    app(ProductCapabilityManager::class)->enable($product, 'provisionable', [
        'provider_key' => 'pterodactyl',
        'provider_settings' => array_merge([
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
            'cpu' => '200',
            'environment' => "SERVER_JARFILE=custom.jar\nFOO=bar",
        ], $settings),
    ]);

    return $product->fresh(['capabilities']);
}

function payForPterodactylProduct(Product $product, ?Customer $customer = null, array $selections = []): ServiceInstance
{
    $customer ??= Customer::factory()->create();
    app(CartService::class)->add($product->id, 1, $selections);
    app(CustomerCreditLedger::class)->credit($customer, 100000, 'Pterodactyl fixture');
    $order = app(PlaceOrder::class)->handle([
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'customer_id' => $customer->id,
        'billing' => pterodactylBilling(),
        'apply_credit' => true,
        'payment_method' => 'account_balance',
    ]);

    return ServiceInstance::query()->where('order_id', $order->id)->firstOrFail();
}

test('pterodactyl registers only when the extension is enabled', function () {
    installAndEnableModule('provisioning');

    expect(app(ProvisionerRegistry::class)->get('pterodactyl'))->toBeNull()
        ->and(app(ProvisionerRegistry::class)->get('manual'))->not->toBeNull();

    enablePterodactyl();

    expect(app(ProvisionerRegistry::class)->get('pterodactyl'))->toBeInstanceOf(PterodactylProvisioner::class)
        ->and(app(ProvisionerRegistry::class)->get('manual'))->not->toBeNull();

    app(ExtensionManager::class)->disable('pterodactyl');

    expect(app(ProvisionerRegistry::class)->get('pterodactyl'))->toBeNull()
        ->and(app(ProvisionerRegistry::class)->get('manual'))->not->toBeNull();
});

test('provisioning module works without pterodactyl and keeps the manual provider', function () {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);

    $product = Product::factory()->active()->create(['price_amount' => 1000]);
    app(ProductCapabilityManager::class)->enable($product, 'provisionable', ['provider_key' => 'manual']);
    $customer = Customer::factory()->create();
    app(CartService::class)->add($product->id, 1);
    app(CustomerCreditLedger::class)->credit($customer, 100000, 'Pterodactyl fixture');
    $order = app(PlaceOrder::class)->handle([
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'customer_id' => $customer->id,
        'billing' => pterodactylBilling(),
        'apply_credit' => true,
        'payment_method' => 'account_balance',
    ]);

    $instance = ServiceInstance::query()->firstOrFail();

    expect($instance->status)->toBe(ServiceInstanceStatus::Pending)
        ->and($instance->provider_key)->toBe('manual')
        ->and(app(ProvisionerRegistry::class)->get('pterodactyl'))->toBeNull()
        ->and($order->payment?->status->value)->toBe('paid');
});

test('multiple provisioners can coexist', function () {
    enablePterodactyl();
    app(ProvisionerRegistry::class)->register(new class implements Provisioner
    {
        public function id(): string
        {
            return 'other-panel';
        }

        public function label(): string
        {
            return 'Other panel';
        }
    });

    expect(collect(app(ProvisionerRegistry::class)->all())->map(fn (Provisioner $provisioner): string => $provisioner->id())->all())
        ->toContain('manual', 'pterodactyl', 'other-panel');
});

test('product location options load live panel choices and preserve the selected value in cart', function () {
    $api = enablePterodactyl();
    $api->locations = [
        ['id' => 1, 'short' => 'ams', 'long' => 'Amsterdam'],
        ['id' => 2, 'short' => 'fra', 'long' => 'Frankfurt'],
    ];

    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location_id',
        'label' => 'Server region',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('Amsterdam')
        ->assertSee('Frankfurt')
        ->set('optionSelections.location_id', '2')
        ->call('continueConfiguration')
        ->assertRedirect(route('storefront.cart'));

    expect(app(CartService::class)->lines()[0]->selections['location_id'])->toBe('2');
});

test('checkout revalidates live provider selections before creating an order', function () {
    $api = enablePterodactyl();
    $api->locations = [
        ['id' => 1, 'short' => 'ams', 'long' => 'Amsterdam'],
        ['id' => 2, 'short' => 'fra', 'long' => 'Frankfurt'],
    ];
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location_id',
        'label' => 'Server region',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);
    app(CartService::class)->add($product->id, 1, ['location_id' => '2']);
    $api->locations = [['id' => 1, 'short' => 'ams', 'long' => 'Amsterdam']];
    $customer = Customer::factory()->create();
    app(CustomerCreditLedger::class)->credit($customer, 100000, 'Checkout validation fixture');

    expect(fn () => app(PlaceOrder::class)->handle([
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'customer_id' => $customer->id,
        'billing' => pterodactylBilling(),
        'apply_credit' => true,
        'payment_method' => 'account_balance',
    ]))->toThrow(ValidationException::class)
        ->and(DB::table('orders')->count())->toBe(0);
});

test('live choices use the product connection without exposing its credentials', function () {
    $api = enablePterodactyl();
    $panelUrl = 'https://tenant-panel.example.test';
    $api->locationsByPanel[$panelUrl] = [
        ['id' => 99, 'short' => 'tenant', 'long' => 'Tenant Frankfurt'],
    ];
    $server = ProvisioningServer::query()->create([
        'name' => 'Tenant Panel',
        'provider_key' => 'pterodactyl',
        'settings' => [
            'panel_url' => $panelUrl,
            'application_api_key' => 'fake-tenant-key-not-real',
            'user_id' => '5',
        ],
        'is_active' => true,
    ]);
    $product = Product::factory()->active()->create(['price_amount' => 5000]);
    app(ProductCapabilityManager::class)->enable($product, 'provisionable', [
        'server_id' => $server->id,
        'provider_key' => 'pterodactyl',
        'provider_settings' => [
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
        ],
    ]);
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location_id',
        'label' => 'Server region',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('Tenant Frankfurt')
        ->assertDontSee('Default location')
        ->assertDontSee('fake-tenant-key-not-real');

    expect($api->connectionPanelUrls)->toContain($panelUrl);
});

test('invalid live provider options are rejected before they enter the cart', function () {
    $api = enablePterodactyl();
    $api->locations = [['id' => 1, 'short' => 'ams', 'long' => 'Amsterdam']];
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location_id',
        'label' => 'Server region',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    expect(fn () => app(CartService::class)->add($product->id, 1, ['location_id' => '999']))
        ->toThrow(ValidationException::class)
        ->and(app(CartService::class)->isEmpty())->toBeTrue();
});

test('selected live location reaches provisioning while node placement stays automatic', function () {
    $api = enablePterodactyl();
    $api->locations = [
        ['id' => 1, 'short' => 'ams', 'long' => 'Amsterdam'],
        ['id' => 2, 'short' => 'fra', 'long' => 'Frankfurt'],
    ];
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location_id',
        'label' => 'Server region',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    $instance = payForPterodactylProduct($product, selections: ['location_id' => '2']);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastCreatePayload['deploy']['locations'] ?? null)->toBe([2])
        ->and($api->lastCreatePayload['deploy'] ?? [])->not->toHaveKey('node_id');
});

test('egg choices refresh from the selected live nest', function () {
    $api = enablePterodactyl();
    $api->nests = [
        ['id' => 1, 'name' => 'Minecraft Nest'],
        ['id' => 2, 'name' => 'FiveM Nest'],
    ];
    $api->eggsByNest = [
        1 => [['id' => 15, 'name' => 'Vanilla Minecraft']],
        2 => [['id' => 25, 'name' => 'FiveM Server']],
    ];
    $product = makePterodactylProduct(['nest_id' => '1', 'egg_id' => '15']);
    foreach ([['nest_id', 'Game family'], ['egg_id', 'Game template']] as [$key, $label]) {
        ProductOption::query()->create([
            'product_id' => $product->id,
            'key' => $key,
            'label' => $label,
            'type' => ProductOptionType::Select,
            'is_required' => true,
            'is_active' => true,
            'sort' => 0,
            'price_adjustment_amount' => 0,
            'constraints' => [],
        ]);
    }

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('Minecraft Nest')
        ->assertSee('Vanilla Minecraft')
        ->set('optionSelections.nest_id', '2')
        ->assertSee('FiveM Nest')
        ->assertSee('FiveM Server')
        ->assertDontSee('Vanilla Minecraft');
});

test('environment option uses live egg variables and reaches provisioning from encrypted cart state', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct(['environment' => '']);
    $staff = $this->createStaff();

    Livewire::actingAs($staff)
        ->test(OptionsEditor::class, ['productId' => $product->id])
        ->call('create')
        ->set('extensionField', 'environment')
        ->call('save')
        ->assertHasNoErrors();

    $option = ProductOption::query()->where('product_id', $product->id)->firstOrFail();
    expect($option->type->value)->toBe('textarea');

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('SERVER_JARFILE')
        ->assertSee('MC_VERSION')
        ->assertDontSee('LOCKED_SETTING')
        ->assertDontSee('HIDDEN_SETTING')
        ->set('optionSelections.environment', 'MC_VERSION=1.21')
        ->call('continueConfiguration')
        ->assertRedirect(route('storefront.cart'));

    $rawCart = session('agovena.cart');
    expect(json_encode($rawCart, JSON_THROW_ON_ERROR))->not->toContain('MC_VERSION=1.21')
        ->and(app(CartService::class)->lines()[0]->selections['environment'])->toBe('MC_VERSION=1.21');

    app(CartService::class)->clear();
    $instance = payForPterodactylProduct($product, selections: ['environment' => 'MC_VERSION=1.21']);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastCreatePayload['environment']['MC_VERSION'] ?? null)->toBe('1.21');
});

test('environment option rejects names not declared by the selected egg', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct(['environment' => '']);
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'environment',
        'label' => 'Environment variables',
        'type' => ProductOptionType::Textarea,
        'is_required' => false,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => ['max_length' => 5000],
    ]);

    expect(fn () => app(CartService::class)->add($product->id, 1, ['environment' => 'UNKNOWN_OPTION=not-allowed']))
        ->toThrow(ValidationException::class)
        ->and(app(CartService::class)->isEmpty())->toBeTrue()
        ->and($api->createCalls)->toBe(0);
});

test('environment option rejects egg variables that are not customer editable and viewable', function () {
    enablePterodactyl();
    $product = makePterodactylProduct(['environment' => '']);
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'environment',
        'label' => 'Environment variables',
        'type' => ProductOptionType::Textarea,
        'is_required' => false,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => ['max_length' => 5000],
    ]);

    foreach (['LOCKED_SETTING=changed', 'HIDDEN_SETTING=changed'] as $selection) {
        expect(fn () => app(CartService::class)->add($product->id, 1, ['environment' => $selection]))
            ->toThrow(ValidationException::class)
            ->and(app(CartService::class)->isEmpty())->toBeTrue();
    }
});

test('environment option validates submitted values and required defaults against egg rules', function () {
    enablePterodactyl();
    $product = makePterodactylProduct(['environment' => '']);
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'environment',
        'label' => 'Environment variables',
        'type' => ProductOptionType::Textarea,
        'is_required' => false,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => ['max_length' => 5000],
    ]);

    foreach (['MC_VERSION=1.22', 'SERVER_JARFILE='] as $selection) {
        expect(fn () => app(CartService::class)->add($product->id, 1, ['environment' => $selection]))
            ->toThrow(ValidationException::class)
            ->and(app(CartService::class)->isEmpty())->toBeTrue();
    }
});

test('merchant can configure per-product choices for a standard extension resource field', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct();

    Livewire::actingAs($this->createStaff())
        ->test(OptionsEditor::class, ['productId' => $product->id])
        ->call('create')
        ->set('extensionField', 'memory')
        ->assertSet('type', ProductOptionType::Number->value)
        ->set('type', ProductOptionType::Select->value)
        ->set('choicesText', "1024:1 GiB\n2048:2 GiB")
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('1 GiB')
        ->assertSee('2 GiB')
        ->set('optionSelections.memory', '2048')
        ->call('continueConfiguration')
        ->assertRedirect(route('storefront.cart'));

    app(CartService::class)->clear();
    $instance = payForPterodactylProduct($product, selections: ['memory' => '2048']);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastCreatePayload['limits']['memory'] ?? null)->toBe(2048);
});

test('standard pterodactyl resource options reject fractional values before carting', function () {
    enablePterodactyl();
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'memory',
        'label' => 'Memory',
        'type' => ProductOptionType::Number,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    expect(fn () => app(CartService::class)->add($product->id, 1, ['memory' => '1024.5']))
        ->toThrow(ValidationException::class)
        ->and(app(CartService::class)->isEmpty())->toBeTrue();
});

test('pterodactyl validates values from static preset choices against its resource rules', function () {
    enablePterodactyl();
    $product = makePterodactylProduct();
    $option = ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'memory',
        'label' => 'Memory',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);
    $option->choices()->create([
        'value' => '1024.5',
        'label' => 'Invalid fractional memory',
        'price_adjustment_amount' => 0,
        'sort' => 0,
        'is_active' => true,
    ]);

    expect(fn () => app(CartService::class)->add($product->id, 1, ['memory' => '1024.5']))
        ->toThrow(ValidationException::class)
        ->and(app(CartService::class)->isEmpty())->toBeTrue();
});

test('customer configured server name reaches the Pterodactyl create payload', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct();

    Livewire::actingAs($this->createStaff())
        ->test(OptionsEditor::class, ['productId' => $product->id])
        ->call('create')
        ->set('extensionField', 'servername')
        ->set('is_required', true)
        ->call('save')
        ->assertHasNoErrors();

    $instance = payForPterodactylProduct($product, selections: ['servername' => 'My Custom Server']);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastCreatePayload['name'] ?? null)->toBe('My Custom Server');
});

test('additional allocation options map to the provider allocation limit', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'additional_allocations',
        'label' => 'Additional allocations',
        'type' => ProductOptionType::Number,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => ['min' => 0, 'max' => 20],
    ]);

    $instance = payForPterodactylProduct($product, selections: ['additional_allocations' => '2']);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastCreatePayload['feature_limits']['allocations'] ?? null)->toBe(3);
});

test('merchant can enable a live extension field per product and customers see its provider choices', function () {
    $api = enablePterodactyl();
    $api->locations = [
        ['id' => 3, 'short' => 'ams', 'long' => 'Amsterdam'],
        ['id' => 4, 'short' => 'fra', 'long' => 'Frankfurt'],
    ];
    $product = makePterodactylProduct();

    Livewire::actingAs($this->createStaff())
        ->test(OptionsEditor::class, ['productId' => $product->id])
        ->call('create')
        ->set('extensionField', 'location_id')
        ->set('is_required', true)
        ->call('save')
        ->assertHasNoErrors();

    $option = ProductOption::query()->where('product_id', $product->id)->firstOrFail();
    expect($option->key)->toBe('location_id')
        ->and($option->type)->toBe(ProductOptionType::Select)
        ->and($option->choices()->count())->toBe(0);

    Livewire::test(ProductConfigure::class, ['slug' => $product->slug])
        ->assertSee('Amsterdam')
        ->assertSee('Frankfurt');
});

test('paid pterodactyl order provisions a server and stores extension-owned mapping', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($instance->provider_key)->toBe('pterodactyl')
        ->and($instance->external_ref)->toBe('10')
        ->and($api->createCalls)->toBe(1)
        ->and(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeTrue()
        ->and(Schema::hasColumn('products', 'egg_id'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'nest_id'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'pterodactyl_location'))->toBeFalse()
        ->and($instance->meta['provider_settings']['egg_id'] ?? null)->toBe('15');
});

test('pterodactyl verifies egg default environment when no override is configured', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct(['environment' => '']));
    $api->serversById[10]['environment']['SERVER_JARFILE'] = 'drifted.jar';

    expect(fn () => app(PterodactylProvisioner::class)->syncStatus(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class);
});

test('pterodactyl environment is encrypted in order and service snapshots', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());

    $orderSnapshot = (string) DB::table('order_items')
        ->where('id', $instance->order_item_id)
        ->value('options_snapshot');
    $serviceMeta = (string) DB::table('service_instances')
        ->where('id', $instance->id)
        ->value('meta');
    $orderItemArray = OrderItem::query()->findOrFail($instance->order_item_id)->toArray();
    $serviceArray = $instance->fresh()->toArray();

    expect($api->lastCreatePayload['environment']['SERVER_JARFILE'] ?? null)->toBe('custom.jar')
        ->and($api->lastCreatePayload['environment']['FOO'] ?? null)->toBe('bar')
        ->and($orderSnapshot)->not->toContain('custom.jar')
        ->and($orderSnapshot)->not->toContain('FOO=bar')
        ->and($orderSnapshot)->not->toContain('value_encrypted')
        ->and($serviceMeta)->not->toContain('custom.jar')
        ->and($serviceMeta)->not->toContain('FOO=bar')
        ->and($orderItemArray)->not->toHaveKey('provisioning_provider_settings_snapshot')
        ->and($serviceArray)->not->toHaveKey('provider_settings_snapshot')
        ->and($instance->meta['provider_settings']['environment'] ?? null)->toBe('[REDACTED]');
});

test('semantic environment option values are redacted in order and service snapshots', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct();
    ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'environment',
        'label' => 'Environment',
        'type' => ProductOptionType::Text,
        'is_required' => false,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);

    $instance = payForPterodactylProduct($product, selections: ['environment' => 'LEAK=value']);
    $orderSnapshot = (string) DB::table('order_items')
        ->where('id', $instance->order_item_id)
        ->value('options_snapshot');
    $serviceMeta = (string) DB::table('service_instances')
        ->where('id', $instance->id)
        ->value('meta');

    expect($orderSnapshot)->not->toContain('LEAK=value')
        ->and($serviceMeta)->not->toContain('LEAK=value')
        ->and($api->createCalls)->toBe(1)
        ->and($api->lastCreatePayload['environment'] ?? null)->toMatchArray(['LEAK' => 'value']);
});

test('product capability secrets are not copied into the public product editor state', function () {
    enablePterodactyl();
    $product = makePterodactylProduct(['environment' => 'SECRET=value']);

    Livewire::actingAs($this->createStaff())
        ->test(EditProductForm::class, ['product' => $product])
        ->assertSet('providerSettings.environment', '[REDACTED]');
});

test('legacy plaintext environment is redacted before runtime resolution', function () {
    enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $meta = $instance->meta;
    unset($meta['provider_settings_encrypted']);
    $meta['provider_settings']['environment'] = 'LEGACY=value';
    $meta['options_snapshot']['__provisioning']['provider_settings']['environment'] = 'LEGACY=value';
    $instance->meta = $meta;
    $instance->provider_settings_snapshot = null;
    $instance->save();
    $runtimeStore = app(ServiceInstanceRuntimeSecretStore::class);
    $runtimeSettings = $runtimeStore->get($instance->id) ?? [];
    $providerSettings = $runtimeSettings['provider_settings'] ?? [];
    $providerSettings['environment'] = '[REDACTED]';
    $runtimeStore->put($instance->id, $runtimeSettings['server_settings'] ?? [], $providerSettings);

    $info = EloquentProvisionedServiceResolver::info($instance->fresh());

    expect($info->meta['provider_settings']['environment'] ?? null)->toBe('[REDACTED]')
        ->and($info->meta['options_snapshot']['__provisioning']['provider_settings']['environment'] ?? null)->toBe('[REDACTED]');

    $provisioner = app(ProvisionerRegistry::class)->get('pterodactyl');
    expect(fn () => $provisioner?->provision($info))->toThrow(ValidationException::class);
});

test('legacy service settings are encrypted before metadata redaction', function () {
    enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $legacyProviderSettings = [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'environment' => '[REDACTED]',
    ];
    $legacyServerSettings = [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'user_id' => '1',
    ];
    DB::table('service_instances')->where('id', $instance->id)->update([
        'meta' => json_encode([
            'provider_settings' => $legacyProviderSettings,
            'server_settings' => $legacyServerSettings,
        ], JSON_THROW_ON_ERROR),
        'server_settings_snapshot' => null,
    ]);
    app(ServiceInstanceRuntimeSecretStore::class)->forget($instance->id);

    $migration = require optionalModuleRoot('provisioning').'/database/migrations/2026_09_01_000100_migrate_legacy_runtime_secrets.php';
    $migration->up();
    $row = DB::table('service_instances')->where('id', $instance->id)->first();
    $meta = json_decode((string) $row->meta, true);
    $runtime = DB::table('service_instance_runtime_secrets')->where('service_instance_id', $instance->id)->first();

    expect($meta['provider_settings']['application_api_key'] ?? null)->toBe('[REDACTED]')
        ->and($meta['provider_settings_encrypted'] ?? null)->toBeNull()
        ->and($runtime)->not->toBeNull()
        ->and(Crypt::decryptString((string) $runtime->provider_settings_encrypted))
        ->toBe(json_encode($legacyProviderSettings))
        ->and(Crypt::decryptString((string) $runtime->server_settings_encrypted))
        ->toBe(json_encode($legacyServerSettings))
        ->and($row->server_settings_snapshot)->toBeNull();

    $providerCipher = $runtime->provider_settings_encrypted;
    $serverCipher = $runtime->server_settings_encrypted;
    $migration->up();
    $rerun = DB::table('service_instances')->where('id', $instance->id)->first();
    $rerunMeta = json_decode((string) $rerun->meta, true);
    $rerunRuntime = DB::table('service_instance_runtime_secrets')->where('service_instance_id', $instance->id)->first();

    expect($rerunMeta['provider_settings_encrypted'] ?? null)->toBeNull()
        ->and($rerunRuntime->provider_settings_encrypted)->toBe($providerCipher)
        ->and($rerunRuntime->server_settings_encrypted)->toBe($serverCipher)
        ->and($rerun->server_settings_snapshot)->toBeNull();
});

test('pterodactyl uses the selected server user id when creating a server', function () {
    $api = enablePterodactyl();
    $server = ProvisioningServer::query()->create([
        'name' => 'Secondary panel',
        'provider_key' => 'pterodactyl',
        'settings' => [
            'panel_url' => 'https://secondary-panel.example.test',
            'application_api_key' => '[REDACTED]',
            'user_id' => '42',
        ],
        'is_active' => true,
    ]);
    $product = makePterodactylProduct();
    $capability = $product->capability('provisionable');
    $capability->config = array_merge($capability->config, ['server_id' => $server->id]);
    $capability->save();
    payForPterodactylProduct($product);

    $instance = ServiceInstance::query()->latest('id')->firstOrFail();

    $runtimeSettings = app(ServiceInstanceRuntimeSecretStore::class)->get($instance->id);

    expect($runtimeSettings['server_settings']['user_id'] ?? null)->toBe('42')
        ->and($instance->server_settings_snapshot)->toBeNull();
    expect($api->lastCreatePayload['user'] ?? null)->toBe(42);
});

test('pterodactyl does not fall back to global credentials for an unavailable selected server', function () {
    $api = enablePterodactyl();
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-PANEL-UNAVAILABLE',
        'status' => ServiceInstanceStatus::Provisioning,
        'provider_key' => 'pterodactyl',
        'customer_email' => 'panel@example.test',
        'meta' => [
            'provider_settings' => [
                'location_id' => '1',
                'nest_id' => '1',
                'egg_id' => '15',
            ],
            'server_settings_required' => true,
            'server_settings' => [],
            'server_settings_unavailable' => true,
        ],
    ]);

    $provisioner = app(ProvisionerRegistry::class)->get('pterodactyl');
    expect($provisioner)->toBeInstanceOf(PterodactylProvisioner::class);

    expect(fn () => $provisioner->provision(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class)
        ->and($api->createCalls)->toBe(0);
});

test('matching product option keys override provider defaults for that order', function () {
    $api = enablePterodactyl();
    $product = makePterodactylProduct(['memory' => '1024']);
    $option = ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'memory',
        'label' => 'Memory',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
        'price_adjustment_amount' => 0,
        'constraints' => null,
    ]);
    ProductOptionChoice::query()->create([
        'product_option_id' => $option->id,
        'value' => '2048',
        'label' => '2 GiB',
        'price_adjustment_amount' => 0,
        'sort' => 0,
        'is_active' => true,
    ]);

    payForPterodactylProduct($product, selections: ['memory' => '2048']);
    $created = array_values($api->serversById)[0];

    expect($created['limits']['memory'] ?? null)->toBe(2048);
});

test('installing panel status leaves the service provisioning', function () {
    $api = enablePterodactyl();
    $api->nextStatus = 'installing';
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect($instance->status)->toBe(ServiceInstanceStatus::Provisioning)
        ->and($instance->external_ref)->toBe('10')
        ->and(CapacityReservation::query()->where('order_id', $instance->order_id)->exists())->toBeTrue();

    $api->serversById[10]['status'] = 'active';
    $instance = app(ProvisioningOrchestrator::class)->sync($instance);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active);
});

test('pterodactyl manual-review async states retain capacity reservations', function () {
    $api = enablePterodactyl();
    $api->nextStatus = 'transferring';
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect($instance->status)->toBe(ServiceInstanceStatus::ManualReview)
        ->and(CapacityReservation::query()->where('order_id', $instance->order_id)->exists())->toBeTrue();
});

test('pterodactyl readback rejects a persisted identifier or uuid mismatch before actions', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $api->serversById[10]['uuid'] = 'different-uuid';

    expect(fn () => app(PterodactylProvisioner::class)->runAction(
        EloquentProvisionedServiceResolver::info($instance),
        'start',
    ))->toThrow(ValidationException::class);
    expect($api->powerCalls)->toBe([]);
});

test('duplicate provisioning retry does not create a second server', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    app(ProvisioningOrchestrator::class)->provision($instance);

    expect($api->createCalls)->toBe(1)
        ->and(PterodactylServer::query()->count())->toBe(1);
});

test('pterodactyl refuses to adopt a server owned by another panel user', function () {
    $api = enablePterodactyl();
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-ADOPT-OWNER',
        'status' => ServiceInstanceStatus::Provisioning,
        'provider_key' => 'pterodactyl',
        'customer_email' => 'adopt@example.test',
        'meta' => ['provider_settings' => [
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
        ]],
    ]);
    $server = [
        'id' => 77,
        'external_id' => 'agovena-'.$instance->id,
        'identifier' => 'adopt-owner',
        'uuid' => 'adopt-owner-uuid',
        'user' => 999,
        'node_id' => 1,
        'location_id' => 1,
        'nest' => 1,
        'egg' => 15,
        'limits' => ['memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100],
        'feature_limits' => ['databases' => 0, 'allocations' => 1, 'backups' => 0],
    ];
    $api->serversByExternalId[$server['external_id']] = $server;
    $api->serversById[77] = $server;

    expect(fn () => app(PterodactylProvisioner::class)->provision(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class);
    expect(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeFalse();
});

test('pterodactyl refuses to adopt a server with a different product configuration', function () {
    $api = enablePterodactyl();
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-ADOPT-CONFIG',
        'status' => ServiceInstanceStatus::Provisioning,
        'provider_key' => 'pterodactyl',
        'customer_email' => 'adopt-config@example.test',
        'meta' => ['provider_settings' => [
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
        ]],
    ]);
    $server = [
        'id' => 78,
        'external_id' => 'agovena-'.$instance->id,
        'identifier' => 'adopt-config',
        'uuid' => 'adopt-config-uuid',
        'user' => 1,
        'node_id' => 1,
        'location_id' => 1,
        'nest' => 1,
        'egg' => 99,
        'limits' => ['memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100],
        'feature_limits' => ['databases' => 0, 'allocations' => 1, 'backups' => 0],
    ];
    $api->serversByExternalId[$server['external_id']] = $server;
    $api->serversById[78] = $server;

    expect(fn () => app(PterodactylProvisioner::class)->provision(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class);
    expect(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeFalse();
});

test('pterodactyl recovery removes a mapping when recovered ownership is invalid', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    PterodactylServer::query()->where('service_instance_id', $instance->id)->delete();
    $api->serversById[10]['user'] = 999;
    $api->serversByExternalId['agovena-pterodactyl-'.$instance->id]['user'] = 999;

    expect(fn () => app(PterodactylProvisioner::class)->syncStatus(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class);
    expect(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeFalse();
});

test('uncertain provisioning status keeps the mapping for manual review and retry is idempotent', function () {
    $api = enablePterodactyl();
    $api->failGet = true;
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect($instance->status)->toBe(ServiceInstanceStatus::ManualReview)
        ->and($api->createCalls)->toBe(1)
        ->and(PterodactylServer::query()->count())->toBe(1);

    $api->failGet = false;
    $instance = app(ProvisioningOrchestrator::class)->provision($instance);

    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->createCalls)->toBe(1);
});

test('invalid egg and quota become safe agovena failures', function () {
    $api = enablePterodactyl();
    $api->failEgg = true;
    $eggFailed = payForPterodactylProduct(makePterodactylProduct());
    expect($eggFailed->status)->toBe(ServiceInstanceStatus::Failed)
        ->and($eggFailed->failure_message)->toBe(__('pterodactyl::messages.errors.invalid_egg'))
        ->and($eggFailed->failure_message)->not->toContain('[REDACTED]');

    $api->failEgg = false;
    $api->failQuota = true;
    $quotaFailed = payForPterodactylProduct(makePterodactylProduct());
    expect($quotaFailed->status)->toBe(ServiceInstanceStatus::Failed)
        ->and($quotaFailed->failure_message)->toBe(__('pterodactyl::messages.errors.quota'));
});

test('invalid credentials and unreachable panel fail closed before checkout', function () {
    $api = enablePterodactyl();
    $api->unauthorized = true;
    expect(fn () => payForPterodactylProduct(makePterodactylProduct()))
        ->toThrow(ValidationException::class);

    $api->unauthorized = false;
    $api->unreachable = true;
    expect(fn () => payForPterodactylProduct(makePterodactylProduct()))
        ->toThrow(ValidationException::class);

    $api->unreachable = false;
    $api->timeout = true;
    expect(fn () => payForPterodactylProduct(makePterodactylProduct()))
        ->toThrow(ValidationException::class);
});

test('malformed provider response is a safe failure at checkout', function () {
    $api = enablePterodactyl();
    $api->malformed = true;

    expect(fn () => payForPterodactylProduct(makePterodactylProduct()))
        ->toThrow(ValidationException::class);
});

test('missing product mapping fails before checkout', function () {
    $api = enablePterodactyl();

    expect(fn () => payForPterodactylProduct(makePterodactylProduct([
        'location_id' => '',
        'nest_id' => '',
        'egg_id' => '',
    ])))->toThrow(ValidationException::class)
        ->and($api->createCalls)->toBe(0);
});

test('suspend unsuspend and terminate go through the provider', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $orchestrator = app(ProvisioningOrchestrator::class);

    $instance = $orchestrator->suspend($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Suspended)
        ->and($api->serversById[10]['suspended'])->toBeTrue();

    $instance = $orchestrator->unsuspend($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->serversById[10]['suspended'])->toBeFalse();

    $instance = $orchestrator->terminate($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Terminated)
        ->and(isset($api->serversById[10]))->toBeFalse()
        ->and(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeFalse();
});

test('suspend failure does not mark the agovena service suspended', function () {
    $api = enablePterodactyl();
    $api->failSuspend = true;
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect(fn () => app(ProvisioningOrchestrator::class)->suspend($instance))
        ->toThrow(ValidationException::class);
    expect($instance->fresh()->status)->toBe(ServiceInstanceStatus::Active);
});

test('terminate failure does not mark the agovena service terminated', function () {
    $api = enablePterodactyl();
    $api->failDelete = true;
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect(fn () => app(ProvisioningOrchestrator::class)->terminate($instance))
        ->toThrow(ValidationException::class);
    expect($instance->fresh()->status)->toBe(ServiceInstanceStatus::Active);
});

test('plan change resizes the panel server using extension-owned settings', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $meta = $instance->meta;
    $meta['provider_settings']['memory'] = '2048';
    $meta['provider_settings']['disk'] = '4096';
    $meta['provider_settings_encrypted'] = Crypt::encryptString(json_encode($meta['provider_settings'], JSON_THROW_ON_ERROR));
    $instance->meta = $meta;
    $instance->save();

    $instance = app(ProvisioningOrchestrator::class)->changePlan($instance, [
        'id' => '2048',
        'provider_key' => 'pterodactyl',
        'provider_settings' => array_merge($meta['provider_settings'], [
            'memory' => '2048',
            'disk' => '4096',
            'docker_image' => 'ghcr.io/pterodactyl/games:java',
            'startup' => 'java -jar server.jar',
            'environment' => 'FOO=changed',
            'dedicated_ip' => true,
        ]),
        'capacity_key' => 'pterodactyl:location-1',
        'requirements' => ['memory' => 2048, 'disk' => 4096],
    ]);

    expect($api->buildCalls)->toBe(1)
        ->and($api->serversById[10]['limits']['memory'])->toBe(2048)
        ->and($api->lastBuildPayload['dedicated_ip'] ?? null)->toBeTrue()
        ->and($api->startupCalls)->toBe(1)
        ->and($api->lastStartupPayload['image'] ?? null)->toBe('ghcr.io/pterodactyl/games:java')
        ->and($api->lastStartupPayload['startup'] ?? null)->toBe('java -jar server.jar')
        ->and($api->lastStartupPayload['environment']['SERVER_JARFILE'] ?? null)->toBe('server.jar')
        ->and($api->lastStartupPayload['environment']['FOO'] ?? null)->toBe('changed')
        ->and($instance->status)->toBe(ServiceInstanceStatus::Active);
});

test('plan change compensation failure requires manual review', function () {
    $api = enablePterodactyl();
    $api->failBuild = true;
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect(fn () => app(ProvisioningOrchestrator::class)->changePlan($instance, [
        'id' => '4096',
        'provider_key' => 'pterodactyl',
        'provider_settings' => $instance->meta['provider_settings'] ?? [],
        'capacity_key' => 'pterodactyl:location-1',
        'requirements' => ['memory' => 1024, 'disk' => 2048],
    ]))
        ->toThrow(ValidationException::class);
    expect($instance->fresh()->status)->toBe(ServiceInstanceStatus::ManualReview)
        ->and($instance->fresh()->meta['provisioning_recovery']['reason'] ?? null)
        ->toBe('plan_change_compensation_failed')
        ->and(CapacityReservation::query()->where('order_id', $instance->order_id)->exists())->toBeTrue();
});

test('plan change revalidates target capacity before changing the panel server', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());

    expect(fn () => app(ProvisioningOrchestrator::class)->changePlan($instance, [
        'id' => 'oversized',
        'provider_key' => 'pterodactyl',
        'provider_settings' => array_merge($instance->meta['provider_settings'] ?? [], [
            'memory' => '999999',
            'disk' => '999999',
        ]),
        'capacity_key' => 'pterodactyl:location-1',
        'requirements' => ['memory' => 999999, 'disk' => 999999],
    ]))->toThrow(ValidationException::class);

    expect($api->buildCalls)->toBe(0)
        ->and(CapacityReservation::query()->count())->toBe(0)
        ->and($instance->fresh()->status)->toBe(ServiceInstanceStatus::Active);
});

test('status sync failure does not change service state', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $api->failGet = true;

    expect(fn () => app(ProvisioningOrchestrator::class)->sync($instance))
        ->toThrow(ValidationException::class);
    expect($instance->fresh()->status)->toBe(ServiceInstanceStatus::Active);
});

test('missing pterodactyl resources terminate the service and release its reservation', function () {
    $api = enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());
    CapacityReservation::query()->create([
        'order_id' => $instance->order_id,
        'order_item_id' => $instance->order_item_id,
        'product_id' => $instance->product_id,
        'provider_key' => 'pterodactyl',
        'capacity_key' => $instance->meta['provisioning_capacity_key'],
        'quantity' => 1,
        'requirements' => $instance->meta['provisioning_capacity_requirements'],
        'requirements_fingerprint' => app(CapacityReservationService::class)
            ->requirementsFingerprint($instance->meta['provisioning_capacity_requirements']),
        'expires_at' => null,
    ]);
    $api->serversById = [];

    $updated = app(ProvisioningOrchestrator::class)->sync($instance);

    expect($updated->status)->toBe(ServiceInstanceStatus::Terminated)
        ->and($updated->fresh()->meta['provider_reconciliation'] ?? null)->toBe('absent')
        ->and(CapacityReservation::query()->where('order_id', $instance->order_id)->exists())->toBeFalse();
});

test('customer portal exposes panel link and safe power actions', function () {
    $api = enablePterodactyl();
    $customer = Customer::factory()->create();
    $instance = payForPterodactylProduct(makePterodactylProduct(), $customer);

    Livewire::actingAs($customer->user)
        ->test(ServiceShow::class, ['instance' => $instance])
        ->assertSee(__('pterodactyl::messages.actions.start'))
        ->assertSee('https://panel.example.test/server/abc10')
        ->assertDontSee('[REDACTED]')
        ->assertDontSee('[REDACTED]')
        ->call('runAction', 'start')
        ->assertHasNoErrors();

    expect($api->powerCalls)->toContain('abc10:start');
});

test('manual services do not receive pterodactyl customer actions', function () {
    enablePterodactyl();
    installAndEnableModule('provisioning');
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 1000]);
    app(ProductCapabilityManager::class)->enable($product, 'provisionable', ['provider_key' => 'manual']);
    app(CartService::class)->add($product->id, 1);
    app(CustomerCreditLedger::class)->credit($customer, 100000, 'Pterodactyl fixture');
    $order = app(PlaceOrder::class)->handle([
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'customer_id' => $customer->id,
        'billing' => pterodactylBilling(),
        'apply_credit' => true,
        'payment_method' => 'account_balance',
    ]);
    $instance = app(ProvisioningService::class)->activate(ServiceInstance::query()->firstOrFail(), 'manual-ref');

    Livewire::actingAs($customer->user)
        ->test(ServiceShow::class, ['instance' => $instance])
        ->assertDontSee(__('pterodactyl::messages.actions.start'))
        ->assertSee(__('notifications.provisioning.refresh_status'));

    app(RunProvisionerAction::class)->handle($customer, $instance->id, 'refresh_status');
});

test('disabling pterodactyl does not delete service data', function () {
    enablePterodactyl();
    $instance = payForPterodactylProduct(makePterodactylProduct());

    app(ExtensionManager::class)->disable('pterodactyl');

    expect(ServiceInstance::query()->whereKey($instance->id)->exists())->toBeTrue()
        ->and(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeTrue()
        ->and(app(ProvisionerRegistry::class)->get('pterodactyl'))->toBeNull();
});

test('health check reports a safe connection result', function () {
    $api = enablePterodactyl();
    $result = app(PterodactylProvisioner::class)->health();

    expect($result->ok)->toBeTrue()
        ->and($result->message)->toContain('https://panel.example.test')
        ->and($result->message)->not->toContain('[REDACTED]');

    $api->unauthorized = true;
    $failed = app(PterodactylProvisioner::class)->health();
    expect($failed->ok)->toBeFalse()
        ->and($failed->message)->not->toContain('[REDACTED]');
});

test('panel url validation allows private hosts and rejects credentials', function () {
    expect(PterodactylPanelUrl::normalize('https://192.168.10.20:8443'))->toBe('https://192.168.10.20:8443')
        ->and(fn () => PterodactylPanelUrl::normalize('ftp://panel.example.test'))
        ->toThrow(PterodactylProviderException::class)
        ->and(fn () => PterodactylPanelUrl::normalize('https://user:pass@panel.example.test'))
        ->toThrow(PterodactylProviderException::class);
});

test('http adapter calculates deployable capacity from real node resources', function () {
    installAndEnableModule('provisioning');
    installAndEnableExtension('pterodactyl');

    Http::fake([
        'https://panel.example.test/api/application/nodes*' => Http::response([
            'data' => [[
                'attributes' => [
                    'id' => 7,
                    'location_id' => 3,
                    'public' => true,
                    'maintenance_mode' => false,
                    'memory' => 2048,
                    'memory_overallocate' => 50,
                    'disk' => 4096,
                    'disk_overallocate' => 0,
                    'allocated_resources' => ['memory' => 1024, 'disk' => 2048],
                ],
            ]],
            'meta' => ['pagination' => ['total_pages' => 1]],
        ]),
    ]);

    $nodes = app(HttpPterodactylApi::class)->withConnection([
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => '[REDACTED]',
        'verify_tls' => true,
        'timeout' => 5,
        'panel_version' => 'v1',
    ])->getDeployableNodes(3, 512, 1024);

    expect($nodes)->toHaveCount(1)
        ->and($nodes[0]['capacity'])->toBe(2);
});

test('http adapter maps panel errors without leaking secrets', function () {
    installAndEnableModule('provisioning');
    installAndEnableExtension('pterodactyl');
    app(ExtensionSettingsRepository::class)->set('pterodactyl', 'panel_url', 'https://panel.example.test');
    app(ExtensionSettingsRepository::class)->set('pterodactyl', 'application_api_key', '[REDACTED]', secret: true);

    Http::fake([
        'https://panel.example.test/*' => Http::response(['errors' => [['detail' => '[REDACTED] bad']]], 500),
    ]);

    try {
        app(HttpPterodactylApi::class)->connectionTest();
        $this->fail('Expected provider exception');
    } catch (PterodactylProviderException $exception) {
        expect($exception->errorKey)->not->toContain('[REDACTED]')
            ->and($exception->getMessage())->not->toContain('[REDACTED]');
    }
});

test('http adapter loads live locations nests and eggs from the selected panel', function () {
    enablePterodactyl();
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => 'test-application-key-not-real',
        'panel_version' => 'v1',
    ]);
    Http::fake(function ($request) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $data = match ($path) {
            '/api/application/locations' => [['attributes' => ['id' => 3, 'short' => 'ams', 'long' => 'Amsterdam']]],
            '/api/application/nests' => [['attributes' => ['id' => 1, 'name' => 'Minecraft Nest']]],
            '/api/application/nests/1/eggs' => [['attributes' => ['id' => 15, 'name' => 'Vanilla Egg']]],
            default => [],
        };

        return Http::response([
            'data' => $data,
            'meta' => ['pagination' => ['total_pages' => 1]],
        ]);
    });

    $locations = $api->getLocations();
    $nests = $api->getNests();
    $eggs = $api->getEggs(1);

    expect($locations[0]['long'] ?? null)->toBe('Amsterdam')
        ->and($nests[0]['name'] ?? null)->toBe('Minecraft Nest')
        ->and($eggs[0]['name'] ?? null)->toBe('Vanilla Egg');

    Http::assertSentCount(3);
});

test('http adapter pins the request to the address the URL validator approved', function () {
    enablePterodactyl();
    skipWhenExtensionOlderThan('pterodactyl', '1.1.1', 'resolved address pinning');
    config(['app.env' => 'production']);
    $options = null;
    Http::preventStrayRequests();
    Http::fake(function ($request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        return Http::response(['data' => [], 'meta' => ['pagination' => ['total_pages' => 1]]], 200);
    });

    (new HttpPterodactylApi(app(ExtensionSettingsRepository::class), [
        'panel_url' => 'https://203.0.113.10',
        'application_api_key' => 'test-application-key-not-real',
        'panel_version' => 'v1',
    ]))->connectionTest();

    expect($options['curl'][CURLOPT_RESOLVE] ?? null)->toBe(['203.0.113.10:443:203.0.113.10'])
        ->and($options['allow_redirects'] ?? null)->toBeFalse();
    Http::assertSentCount(1);
});

test('http adapter treats timeouts as a safe failure', function () {
    installAndEnableModule('provisioning');
    installAndEnableExtension('pterodactyl');
    app(ExtensionSettingsRepository::class)->set('pterodactyl', 'panel_url', 'https://panel.example.test');
    app(ExtensionSettingsRepository::class)->set('pterodactyl', 'application_api_key', '[REDACTED]', secret: true);

    Http::fake(function () {
        throw new ConnectionException('timed out talking to [REDACTED]');
    });

    expect(fn () => app(HttpPterodactylApi::class)->connectionTest())
        ->toThrow(PterodactylProviderException::class);
});

test('core and modules do not import pterodactyl or mollie extension types', function () {
    foreach ([base_path('app'), optionalModuleRoot()] as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            expect($contents)
                ->not->toContain('Agovena\\Extensions\\Pterodactyl\\')
                ->not->toContain('Agovena\\Extensions\\Mollie\\')
                ->not->toContain('Mollie\\Api\\');
        }
    }
});

/**
 * In-test emulator of the official Pterodactyl 1.x Application and Client API
 * contracts (routes/api-application.php, routes/api-client.php,
 * PterodactylSerializer, ServerTransformer, NodeTransformer, EggTransformer,
 * StoreServerRequest, UpdateServerBuildConfigurationRequest,
 * UpdateServerStartupRequest, NodeController allowed filters, StatsTransformer).
 *
 * With version "v2" it follows the documented Pterodactyl 2.0 contract
 * (docs.pterodactyl.io/v2 API reference and "Changes From 1.x"): nest routes
 * 404, eggs are grouped by tags, servers carry no nest attribute or include.
 * Rejecting an unknown "nest" include with 400 is an emulator assumption.
 */
function officialPterodactylPanel(string $version = 'v1'): object
{
    $panel = new class($version)
    {
        public function __construct(public string $version) {}

        /** @var list<array<string, mixed>> */
        public array $tags = [
            ['id' => 4, 'name' => 'Minecraft', 'slug' => 'minecraft', 'color' => null, 'is_predefined' => false, 'legacy_nest_id' => 1],
            ['id' => 5, 'name' => 'Rust', 'slug' => 'rust', 'color' => null, 'is_predefined' => false, 'legacy_nest_id' => null],
        ];

        /** @var array<int, list<int>> */
        public array $eggTags = [15 => [4]];

        /** @var array<int, array<string, mixed>> */
        public array $nodes = [
            1 => ['id' => 1, 'uuid' => 'node-uuid-1', 'public' => true, 'name' => 'ams-1', 'location_id' => 1, 'maintenance_mode' => false, 'memory' => 8192, 'memory_overallocate' => 0, 'disk' => 32768, 'disk_overallocate' => 0],
        ];

        /** @var array<int, array<string, mixed>> */
        public array $servers = [];

        /** @var list<array<string, mixed>> */
        public array $requests = [];

        public int $nextServerId = 10;

        public string $powerState = 'running';

        /** @var list<array<string, mixed>> */
        public array $eggVariables = [
            ['id' => 1, 'egg_id' => 15, 'name' => 'Server Jar File', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'required|string|max:100'],
            ['id' => 2, 'egg_id' => 15, 'name' => 'Minecraft Version', 'env_variable' => 'MC_VERSION', 'default_value' => '1.20', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string|in:1.20,1.21'],
            ['id' => 3, 'egg_id' => 15, 'name' => 'Custom Setting', 'env_variable' => 'FOO', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string'],
            ['id' => 4, 'egg_id' => 15, 'name' => 'Locked Setting', 'env_variable' => 'LOCKED_SETTING', 'default_value' => 'locked', 'user_viewable' => true, 'user_editable' => false, 'rules' => 'required|string'],
        ];

        /** @return array<string, mixed> */
        public function egg(): array
        {
            $egg = ['id' => 15, 'uuid' => 'egg-uuid-15', 'name' => 'Vanilla', 'nest' => 1, 'docker_image' => 'ghcr.io/pterodactyl/games:java', 'docker_images' => ['Java' => 'ghcr.io/pterodactyl/games:java'], 'startup' => 'java -jar {{SERVER_JARFILE}}'];
            if ($this->version === 'v2') {
                unset($egg['nest']);
            }

            return $egg;
        }

        /** @return array<string, mixed>|null */
        public function tag(int $id): ?array
        {
            return collect($this->tags)->first(static fn (array $tag): bool => $tag['id'] === $id);
        }

        /** @param list<mixed> $data */
        public function listResponse(array $data): mixed
        {
            return Http::response(['object' => 'list', 'data' => $data, 'meta' => ['pagination' => ['total' => count($data), 'count' => count($data), 'per_page' => 100, 'current_page' => 1, 'total_pages' => 1]]]);
        }

        /** @return array<string, mixed> */
        public function nodeAttributes(array $node): array
        {
            $servers = array_filter($this->servers, static fn (array $server): bool => $server['node_id'] === $node['id']);

            return $node + ['allocated_resources' => [
                'memory' => array_sum(array_column($servers, 'memory')),
                'disk' => array_sum(array_column($servers, 'disk')),
            ]];
        }

        /** @return array<string, mixed> */
        public function transform(array $server): array
        {
            $environment = [];
            foreach ($this->eggVariables as $variable) {
                $environment[$variable['env_variable']] = $server['variables'][$variable['env_variable']] ?? $variable['default_value'];
            }
            $environment['STARTUP'] = $server['startup'];
            $environment['P_SERVER_LOCATION'] = 'ams';
            $environment['P_SERVER_UUID'] = $server['uuid'];
            $environment['P_SERVER_ALLOCATION_LIMIT'] = $server['allocation_limit'];

            return [
                'id' => $server['id'],
                'external_id' => $server['external_id'],
                'uuid' => $server['uuid'],
                'identifier' => $server['uuidShort'],
                'name' => $server['name'],
                'description' => '',
                'status' => $server['status'],
                'suspended' => $server['status'] === 'suspended',
                'limits' => ['memory' => $server['memory'], 'swap' => $server['swap'], 'disk' => $server['disk'], 'io' => $server['io'], 'cpu' => $server['cpu'], 'threads' => null, 'oom_disabled' => true],
                'feature_limits' => ['databases' => $server['database_limit'], 'allocations' => $server['allocation_limit'], 'backups' => $server['backup_limit']],
                'user' => $server['owner_id'],
                'node' => $server['node_id'],
                'allocation' => $server['allocation_id'],
                ...($this->version === 'v2' ? [] : ['nest' => $server['nest_id']]),
                'egg' => $server['egg_id'],
                'container' => [
                    'startup_command' => $server['startup'],
                    'image' => $server['image'],
                    'installed' => $server['status'] === 'installing' ? 0 : 1,
                    'environment' => $environment,
                    'skip_scripts' => $server['skip_scripts'],
                ],
                'updated_at' => '2026-10-05T12:00:00+00:00',
                'created_at' => '2026-10-05T12:00:00+00:00',
            ];
        }

        /** @return array<string, mixed> */
        public function serverResource(array $server, array $includes): array
        {
            $attributes = $this->transform($server);
            foreach ($includes as $include) {
                $attributes['relationships'][$include] = match ($include) {
                    'node' => ['object' => 'node', 'attributes' => $this->nodeAttributes($this->nodes[$server['node_id']])],
                    'user' => ['object' => 'user', 'attributes' => ['id' => $server['owner_id'], 'username' => 'owner']],
                    'nest' => ['object' => 'nest', 'attributes' => ['id' => $server['nest_id'], 'name' => 'Minecraft']],
                    'egg' => ['object' => 'egg', 'attributes' => $this->egg()],
                    'location' => ['object' => 'location', 'attributes' => ['id' => $this->nodes[$server['node_id']]['location_id'], 'short' => 'ams']],
                    'allocations' => ['object' => 'list', 'data' => [['object' => 'allocation', 'attributes' => ['id' => $server['allocation_id'], 'ip' => '10.0.0.1', 'port' => 25565, 'assigned' => true]]]],
                    default => ['object' => 'null_resource', 'attributes' => null],
                };
            }

            return ['object' => 'server', 'attributes' => $attributes];
        }

        /** @param array<string, mixed> $data @param array<string, mixed> $rules */
        public function validationFails(array $data, array $rules): bool
        {
            return Validator::make($data, $rules)->fails();
        }

        /** @param array<string, mixed> $environment */
        public function environmentFails(array $environment): bool
        {
            $data = [];
            $rules = [];
            foreach ($this->eggVariables as $variable) {
                $data['environment'][$variable['env_variable']] = $environment[$variable['env_variable']] ?? null;
                $rules['environment.'.$variable['env_variable']] = $variable['rules'];
            }

            return Validator::make($data, $rules)->fails();
        }

        public function handle(Request $request): mixed
        {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $method = strtoupper($request->method());
            $body = $method === 'GET' ? [] : (json_decode($request->body() ?: '[]', true) ?: []);
            $this->requests[] = ['method' => $method, 'path' => $path, 'query' => $query, 'body' => $body, 'accept' => $request->header('Accept')[0] ?? null];
            $includes = array_filter(explode(',', (string) ($query['include'] ?? '')));
            $notFound = Http::response(['errors' => [['code' => 'NotFoundHttpException', 'status' => '404', 'detail' => 'The requested resource could not be found on the server.']]], 404);
            $invalid = static fn (string $detail) => Http::response(['errors' => [['code' => 'ValidationException', 'status' => '422', 'detail' => $detail]]], 422);

            if ($this->version === 'v2' && str_starts_with($path, '/api/application/nests')) {
                return $notFound;
            }
            if ($this->version === 'v1' && (str_starts_with($path, '/api/application/tags') || str_starts_with($path, '/api/application/eggs'))) {
                return $notFound;
            }
            if ($this->version === 'v2' && in_array('nest', $includes, true)) {
                return Http::response(['errors' => [['code' => 'InvalidIncludeQuery', 'status' => '400', 'detail' => 'Requested include(s) `nest` are not allowed.']]], 400);
            }
            if ($method === 'GET' && $path === '/api/application/nests') {
                return $this->listResponse([['object' => 'nest', 'attributes' => ['id' => 1, 'name' => 'Minecraft']]]);
            }
            if ($method === 'GET' && $path === '/api/application/tags') {
                return $this->listResponse(array_map(static fn (array $tag): array => ['object' => 'tag', 'attributes' => $tag], $this->tags));
            }
            if ($method === 'GET' && preg_match('#^/api/application/tags/(\d+)$#', $path, $match) === 1) {
                $tag = $this->tag((int) $match[1]);

                return $tag === null ? $notFound : Http::response(['object' => 'tag', 'attributes' => $tag]);
            }
            if ($method === 'GET' && $path === '/api/application/eggs') {
                $slugs = array_filter(explode(',', (string) ($query['filter']['tag'] ?? '')));
                $eggs = [];
                foreach ($this->eggTags as $eggId => $tagIds) {
                    $eggSlugs = array_map(fn (int $tagId): ?string => $this->tag($tagId)['slug'] ?? null, $tagIds);
                    if ($slugs === [] || array_intersect($slugs, $eggSlugs) !== []) {
                        $eggs[] = ['object' => 'egg', 'attributes' => ['id' => $eggId] + $this->egg()];
                    }
                }

                return $this->listResponse($eggs);
            }
            if ($method === 'GET' && $path === '/api/application/eggs/15') {
                $attributes = $this->egg();
                if (in_array('variables', $includes, true)) {
                    $attributes['relationships']['variables'] = ['object' => 'list', 'data' => array_map(
                        static fn (array $variable): array => ['object' => 'egg_variable', 'attributes' => $variable],
                        $this->eggVariables,
                    )];
                }
                if (in_array('tags', $includes, true)) {
                    $attributes['relationships']['tags'] = ['object' => 'list', 'data' => array_map(
                        fn (int $tagId): array => ['object' => 'tag', 'attributes' => $this->tag($tagId)],
                        $this->eggTags[15] ?? [],
                    )];
                }

                return Http::response(['object' => 'egg', 'attributes' => $attributes]);
            }

            if ($method === 'GET' && $path === '/api/application/servers') {
                return Http::response(['object' => 'list', 'data' => [], 'meta' => ['pagination' => ['total' => 0, 'count' => 0, 'per_page' => 1, 'current_page' => 1, 'total_pages' => 1]]]);
            }
            if ($method === 'GET' && $path === '/api/application/nodes') {
                foreach (array_keys((array) ($query['filter'] ?? [])) as $filter) {
                    if (! in_array($filter, ['uuid', 'name', 'fqdn', 'daemon_token_id'], true)) {
                        return Http::response(['errors' => [['code' => 'InvalidFilterQuery', 'status' => '400', 'detail' => 'Requested filter(s) `'.$filter.'` are not allowed.']]], 400);
                    }
                }

                return Http::response(['object' => 'list', 'data' => array_values(array_map(
                    fn (array $node): array => ['object' => 'node', 'attributes' => $this->nodeAttributes($node)],
                    $this->nodes,
                )), 'meta' => ['pagination' => ['total' => count($this->nodes), 'count' => count($this->nodes), 'per_page' => 100, 'current_page' => 1, 'total_pages' => 1]]]);
            }
            if ($method === 'GET' && $path === '/api/application/nests/1/eggs/15') {
                $attributes = $this->egg();
                if (in_array('variables', $includes, true)) {
                    $attributes['relationships']['variables'] = ['object' => 'list', 'data' => array_map(
                        static fn (array $variable): array => ['object' => 'egg_variable', 'attributes' => $variable],
                        $this->eggVariables,
                    )];
                }

                return Http::response(['object' => 'egg', 'attributes' => $attributes]);
            }
            if ($method === 'POST' && $path === '/api/application/servers') {
                if ($this->validationFails($body, [
                    'external_id' => 'sometimes|nullable|string|between:1,191',
                    'name' => 'required|string|min:1|max:191',
                    'user' => 'required|integer',
                    'egg' => 'required|integer',
                    'docker_image' => 'required|string|max:191',
                    'startup' => 'required|string',
                    'environment' => 'present|array',
                    'limits' => 'required|array',
                    'limits.memory' => 'required|numeric|min:0',
                    'limits.swap' => 'required|numeric|min:-1',
                    'limits.disk' => 'required|numeric|min:0',
                    'limits.io' => 'required|numeric|between:10,1000',
                    'limits.cpu' => 'required|numeric|min:0',
                    'feature_limits' => 'required|array',
                    'feature_limits.databases' => 'present|nullable|integer|min:0',
                    'feature_limits.allocations' => 'sometimes|nullable|integer|min:0',
                    'feature_limits.backups' => 'present|nullable|integer|min:0',
                    'deploy' => 'required|array',
                    'deploy.locations' => 'present|array',
                    'deploy.dedicated_ip' => 'required_with:deploy,boolean',
                    'deploy.port_range' => 'present|array',
                ]) || $this->environmentFails((array) ($body['environment'] ?? []))) {
                    return $invalid('The given data was invalid.');
                }
                foreach ($this->servers as $existing) {
                    if (($body['external_id'] ?? null) !== null && $existing['external_id'] === $body['external_id']) {
                        return $invalid('The external id has already been taken.');
                    }
                }
                $node = null;
                foreach ($this->nodes as $candidate) {
                    $resources = $this->nodeAttributes($candidate)['allocated_resources'];
                    if ($candidate['public'] && in_array($candidate['location_id'], $body['deploy']['locations'], true)
                        && $resources['memory'] + $body['limits']['memory'] <= $candidate['memory'] * (1 + $candidate['memory_overallocate'] / 100)
                        && $resources['disk'] + $body['limits']['disk'] <= $candidate['disk'] * (1 + $candidate['disk_overallocate'] / 100)
                    ) {
                        $node = $candidate;
                        break;
                    }
                }
                if ($node === null) {
                    return Http::response(['errors' => [['code' => 'NoViableNodeException', 'status' => '500', 'detail' => 'No nodes satisfying the requirements specified for automatic deployment could be found.']]], 500);
                }
                $id = $this->nextServerId++;
                $this->servers[$id] = [
                    'id' => $id,
                    'external_id' => $body['external_id'] ?? null,
                    'uuid' => sprintf('%08d-0000-4000-8000-000000000000', $id),
                    'uuidShort' => sprintf('%08d', $id),
                    'name' => $body['name'],
                    'status' => 'installing',
                    'owner_id' => $body['user'],
                    'node_id' => $node['id'],
                    'allocation_id' => 100 + $id,
                    'nest_id' => $this->version === 'v2' ? null : 1,
                    'egg_id' => $body['egg'],
                    'startup' => $body['startup'],
                    'image' => $body['docker_image'],
                    'skip_scripts' => (bool) ($body['skip_scripts'] ?? false),
                    'memory' => $body['limits']['memory'],
                    'swap' => $body['limits']['swap'],
                    'disk' => $body['limits']['disk'],
                    'io' => $body['limits']['io'],
                    'cpu' => $body['limits']['cpu'],
                    'database_limit' => $body['feature_limits']['databases'],
                    'allocation_limit' => $body['feature_limits']['allocations'] ?? null,
                    'backup_limit' => $body['feature_limits']['backups'],
                    'variables' => array_map(static fn (mixed $value): string => (string) ($value ?? ''), $body['environment']),
                ];

                return Http::response($this->serverResource($this->servers[$id], []), 201);
            }
            if ($method === 'GET' && preg_match('#^/api/application/servers/external/(.+)$#', $path, $match) === 1) {
                foreach ($this->servers as $server) {
                    if ($server['external_id'] === rawurldecode($match[1])) {
                        // 2.0 documents no include parameter on this route.
                        return Http::response($this->serverResource($server, $this->version === 'v2' ? [] : $includes));
                    }
                }

                return $notFound;
            }
            if (preg_match('#^/api/application/servers/(\d+)(/[a-z]+)?$#', $path, $match) === 1) {
                $id = (int) $match[1];
                $action = $match[2] ?? '';
                if (! isset($this->servers[$id])) {
                    return $notFound;
                }
                if ($method === 'GET' && $action === '') {
                    return Http::response($this->serverResource($this->servers[$id], $includes));
                }
                if ($method === 'DELETE' && $action === '') {
                    unset($this->servers[$id]);

                    return Http::response('', 204);
                }
                if ($method === 'POST' && in_array($action, ['/suspend', '/unsuspend'], true)) {
                    $this->servers[$id]['status'] = $action === '/suspend' ? 'suspended' : null;

                    return Http::response('', 204);
                }
                if ($method === 'PATCH' && $action === '/build') {
                    if ($this->validationFails($body, [
                        'allocation' => 'required|integer',
                        'memory' => 'required_without:limits|numeric|min:0',
                        'swap' => 'required_without:limits|numeric|min:-1',
                        'io' => 'required_without:limits|numeric|between:10,1000',
                        'cpu' => 'required_without:limits|numeric|min:0',
                        'disk' => 'required_without:limits|numeric|min:0',
                        'feature_limits' => 'required|array',
                        'feature_limits.databases' => 'present|nullable|integer|min:0',
                        'feature_limits.allocations' => 'sometimes|nullable|integer|min:0',
                        'feature_limits.backups' => 'present|nullable|integer|min:0',
                    ]) || $body['allocation'] !== $this->servers[$id]['allocation_id']) {
                        return $invalid('The given data was invalid.');
                    }
                    foreach (['memory', 'swap', 'disk', 'io', 'cpu'] as $key) {
                        $this->servers[$id][$key] = $body[$key];
                    }
                    $this->servers[$id]['database_limit'] = $body['feature_limits']['databases'];
                    $this->servers[$id]['allocation_limit'] = $body['feature_limits']['allocations'] ?? null;
                    $this->servers[$id]['backup_limit'] = $body['feature_limits']['backups'];

                    return Http::response($this->serverResource($this->servers[$id], []));
                }
                if ($method === 'PATCH' && $action === '/startup') {
                    if ($this->validationFails($body, [
                        'startup' => 'required|string',
                        'environment' => 'present|array',
                        'egg' => 'required|integer',
                        'image' => 'required|string|max:191',
                        'skip_scripts' => 'present|boolean',
                    ]) || ($body['environment'] !== [] && $this->environmentFails($body['environment']))) {
                        return $invalid('The given data was invalid.');
                    }
                    foreach ($body['environment'] as $key => $value) {
                        $this->servers[$id]['variables'][$key] = (string) ($value ?? '');
                    }
                    $this->servers[$id]['startup'] = $body['startup'];
                    $this->servers[$id]['image'] = $body['image'];
                    $this->servers[$id]['skip_scripts'] = $body['skip_scripts'];

                    return Http::response($this->serverResource($this->servers[$id], []));
                }
            }
            if (preg_match('#^/api/client/servers/([a-z0-9-]+)(/[a-z]+)?$#', $path, $match) === 1) {
                $server = collect($this->servers)->first(fn (array $server): bool => $server['uuidShort'] === $match[1]);
                if ($server === null) {
                    return $notFound;
                }
                $action = $match[2] ?? '';
                if ($method === 'POST' && $action === '/power') {
                    if (! in_array($body['signal'] ?? null, ['start', 'stop', 'restart', 'kill'], true)) {
                        return $invalid('The selected signal is invalid.');
                    }

                    return Http::response('', 204);
                }
                if ($method === 'GET' && $action === '/resources') {
                    return Http::response(['object' => 'stats', 'attributes' => [
                        'current_state' => $this->powerState,
                        'is_suspended' => $server['status'] === 'suspended',
                        'resources' => ['memory_bytes' => 0, 'cpu_absolute' => 0, 'disk_bytes' => 0, 'network_rx_bytes' => 0, 'network_tx_bytes' => 0, 'uptime' => 0],
                    ]]);
                }
                if ($method === 'GET' && $action === '') {
                    return Http::response(['object' => 'server', 'attributes' => [
                        'server_owner' => true,
                        'identifier' => $server['uuidShort'],
                        'internal_id' => $server['id'],
                        'uuid' => $server['uuid'],
                        'name' => $server['name'],
                        'status' => $server['status'],
                        'is_suspended' => $server['status'] === 'suspended',
                        'is_installing' => $server['status'] === 'installing',
                        'is_transferring' => false,
                    ]]);
                }
            }

            return $notFound;
        }
    };

    Http::fake(fn (Request $request) => $panel->handle($request));

    return $panel;
}

/** @return array<string, mixed> */
function officialPterodactylConnection(): array
{
    return [
        'panel_url' => 'https://panel.example.test',
        'application_api_key' => 'test-application-key-not-real',
        'client_api_key' => 'test-client-key-not-real',
        'user_id' => '1',
        'verify_tls' => true,
        'timeout' => '5',
    ];
}

function officialPterodactylProvisioner(): PterodactylProvisioner
{
    enablePterodactyl();

    return new PterodactylProvisioner(
        app(ExtensionSettingsRepository::class),
        new HttpPterodactylApi(app(ExtensionSettingsRepository::class), officialPterodactylConnection()),
    );
}

/** @param array<string, mixed> $providerSettings */
function officialPterodactylInstance(array $providerSettings = [], string $status = 'provisioning'): ServiceInstanceInfo
{
    return new ServiceInstanceInfo(
        id: 501,
        label: 'Survival server',
        status: $status,
        providerKey: 'pterodactyl',
        externalRef: null,
        meta: ['server_settings_required' => true],
        serverSettings: officialPterodactylConnection(),
        providerSettings: array_merge([
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
            'cpu' => '200',
            'environment' => "SERVER_JARFILE=custom.jar\nFOO=bar",
        ], $providerSettings),
    );
}

test('http adapter normalizes the official application server container startup command', function () {
    enablePterodactyl();
    Http::fake(['*' => Http::response(['object' => 'server', 'attributes' => [
        'id' => 12,
        'identifier' => 'abc12345',
        'container' => [
            'startup_command' => 'java -jar server.jar',
            'image' => 'ghcr.io/pterodactyl/games:java',
            'environment' => ['SERVER_JARFILE' => 'server.jar'],
        ],
    ]])]);
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), officialPterodactylConnection());

    $server = $api->getServer(12);

    expect($server['startup'])->toBe('java -jar server.jar')
        ->and($server['docker_image'])->toBe('ghcr.io/pterodactyl/games:java')
        ->and($server['environment'])->toBe(['SERVER_JARFILE' => 'server.jar']);
});

test('http adapter discovers deployable nodes with only the official node list filters', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel();
    $panel->nodes[2] = ['id' => 2, 'uuid' => 'node-uuid-2', 'public' => true, 'name' => 'fra-1', 'location_id' => 2, 'maintenance_mode' => false, 'memory' => 8192, 'memory_overallocate' => 0, 'disk' => 32768, 'disk_overallocate' => 0];
    $panel->nodes[3] = ['id' => 3, 'uuid' => 'node-uuid-3', 'public' => false, 'name' => 'ams-private', 'location_id' => 1, 'maintenance_mode' => false, 'memory' => 8192, 'memory_overallocate' => 0, 'disk' => 32768, 'disk_overallocate' => 0];
    $panel->nodes[4] = ['id' => 4, 'uuid' => 'node-uuid-4', 'public' => true, 'name' => 'ams-unbounded', 'location_id' => 1, 'maintenance_mode' => false, 'memory' => 2048, 'memory_overallocate' => -1, 'disk' => 32768, 'disk_overallocate' => 0];
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), officialPterodactylConnection());

    $nodes = $api->getDeployableNodes(1, 1024, 2048);

    expect(array_column($nodes, 'id'))->toBe([1, 4])
        ->and($nodes[0]['capacity'])->toBe(8)
        ->and($nodes[1]['capacity'])->toBe(1)
        ->and($api->getCapacityVector(1))->toBe(['memory' => 8192 + 2027, 'disk' => 65536]);
    foreach ($panel->requests as $request) {
        expect($request['query'])->not->toHaveKey('filter');
    }
});

test('http adapter reads pterodactyl serializer relationships nested in attributes', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel();
    $panel->servers[10] = [
        'id' => 10, 'external_id' => 'agovena-501', 'uuid' => '00000010-0000-4000-8000-000000000000', 'uuidShort' => '00000010',
        'name' => 'Survival server', 'status' => null, 'owner_id' => 1, 'node_id' => 1, 'allocation_id' => 110, 'nest_id' => 1, 'egg_id' => 15,
        'startup' => 'java -jar {{SERVER_JARFILE}}', 'image' => 'ghcr.io/pterodactyl/games:java', 'skip_scripts' => false,
        'memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 200, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0,
        'variables' => [],
    ];
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), officialPterodactylConnection());

    $egg = $api->getEgg(1, 15);
    $server = $api->getServer(10);

    expect(array_column(array_column($egg['relationships']['variables']['data'] ?? [], 'attributes'), 'env_variable'))
        ->toBe(['SERVER_JARFILE', 'MC_VERSION', 'FOO', 'LOCKED_SETTING'])
        ->and($server['node']['id'] ?? null)->toBe(1)
        ->and($server['node']['location_id'] ?? null)->toBe(1)
        ->and($server['user_id'] ?? null)->toBe(1)
        ->and($server['egg']['id'] ?? null)->toBe(15);
});

test('an installed panel server with a null status is active', function () {
    expect(PterodactylStatusMapper::lifecycleStatus(['status' => null, 'suspended' => false]))->toBe('active')
        ->and(PterodactylStatusMapper::lifecycleStatus(['status' => 'reinstall_failed', 'suspended' => false]))->toBe('manual_review')
        ->and(PterodactylStatusMapper::lifecycleStatus(['suspended' => false]))->toBe('manual_review');
});

/** @param array<string, mixed> $overrides */
function pterodactylVersionedApi(array $overrides = []): HttpPterodactylApi
{
    return new HttpPterodactylApi(app(ExtensionSettingsRepository::class), array_merge(officialPterodactylConnection(), $overrides));
}

/** @return list<array<string, mixed>> */
function pterodactylApplicationRequests(object $panel): array
{
    return array_values(array_filter($panel->requests, static fn (array $request): bool => str_starts_with($request['path'], '/api/application/')));
}

test('http adapter auto-detects a 1.x panel and keeps the 1.x routes and accept header', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel('v1');
    $panel->servers[10] = officialPterodactylServerRow();
    $api = pterodactylVersionedApi();

    $nests = $api->getNests();
    $egg = $api->getEgg(1, 15);
    $server = $api->getServer(10);
    $external = $api->findServerByExternalId('agovena-501');

    $requests = pterodactylApplicationRequests($panel);
    expect($nests[0]['name'] ?? null)->toBe('Minecraft')
        ->and($egg['id'] ?? null)->toBe(15)
        ->and($server['nest_id'] ?? null)->toBe(1)
        ->and($external['id'] ?? null)->toBe(10)
        ->and($requests[0]['path'])->toBe('/api/application/nests')
        ->and($requests[0]['query'])->toBe(['per_page' => '1'])
        ->and(array_column($requests, 'path'))->toContain('/api/application/nests/1/eggs/15')
        ->and(array_column($requests, 'path'))->not->toContain('/api/application/tags')
        ->and($requests[3]['query']['include'] ?? null)->toBe('node,user,nest,egg,allocations')
        ->and(array_unique(array_column($requests, 'accept')))->toBe(['application/vnd.pterodactyl.v1+json']);
    // Detection runs once per adapter instance.
    expect(count(array_filter($requests, static fn (array $request): bool => $request['path'] === '/api/application/nests')))->toBe(2);
});

test('http adapter auto-detects a 2.0 panel and maps nests to egg tags', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel('v2');
    $panel->servers[10] = officialPterodactylServerRow(['nest_id' => null]);
    $api = pterodactylVersionedApi();

    $groups = $api->getNests();
    $eggs = $api->getEggs(4);
    $legacyEggs = $api->getEggs(1);
    $egg = $api->getEgg(4, 15);
    $legacyEgg = $api->getEgg(1, 15);
    $server = $api->getServer(10);
    $external = $api->findServerByExternalId('agovena-501');

    $requests = pterodactylApplicationRequests($panel);
    $paths = array_column($requests, 'path');
    expect(array_column($groups, 'slug'))->toBe(['minecraft', 'rust'])
        ->and(array_column($eggs, 'id'))->toBe([15])
        ->and(array_column($legacyEggs, 'id'))->toBe([15])
        ->and(array_column(array_column($egg['relationships']['variables']['data'] ?? [], 'attributes'), 'env_variable'))
        ->toBe(['SERVER_JARFILE', 'MC_VERSION', 'FOO', 'LOCKED_SETTING'])
        ->and($legacyEgg['id'] ?? null)->toBe(15)
        ->and($server)->not->toHaveKey('nest_id')
        ->and($server['egg_id'] ?? null)->toBe(15)
        ->and($server['node']['location_id'] ?? null)->toBe(1)
        ->and($external['id'] ?? null)->toBe(10)
        ->and($requests[0]['path'])->toBe('/api/application/nests')
        ->and($requests[1]['path'])->toBe('/api/application/tags')
        ->and($paths)->not->toContain('/api/application/nests/1/eggs/15')
        ->and($paths)->toContain('/api/application/eggs/15');
    $eggListQueries = array_column(array_filter($requests, static fn (array $request): bool => $request['path'] === '/api/application/eggs'), 'query');
    expect(array_unique(array_map(static fn (array $query): ?string => $query['filter']['tag'] ?? null, $eggListQueries)))->toBe(['minecraft']);
    foreach ($requests as $request) {
        expect($request['query']['include'] ?? '')->not->toContain('nest');
        if (str_starts_with($request['path'], '/api/application/servers/external/')) {
            expect($request['query'])->not->toHaveKey('include');
        }
        if ($request['path'] !== '/api/application/nests') {
            expect($request['accept'])->toBe('application/json');
        }
    }
});

test('http adapter rejects a 2.0 egg outside the configured tag', function () {
    enablePterodactyl();
    officialPterodactylPanel('v2');
    $api = pterodactylVersionedApi(['panel_version' => 'v2']);

    expect(fn () => $api->getEgg(5, 15))->toThrow(PterodactylProviderException::class, 'pterodactyl::messages.errors.invalid_egg')
        ->and(fn () => $api->getEgg(99, 15))->toThrow(PterodactylProviderException::class, 'pterodactyl::messages.errors.invalid_egg')
        ->and(fn () => $api->getEggs(99))->toThrow(PterodactylProviderException::class, 'pterodactyl::messages.errors.invalid_egg');
});

test('http adapter runs the server lifecycle against a 2.0 panel without nest fields', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel('v2');
    $api = pterodactylVersionedApi(['panel_version' => 'v2']);
    $egg = $api->getEgg(4, 15);

    $created = $api->createServer([
        'external_id' => 'agovena-777',
        'name' => 'V2 server',
        'user' => 1,
        'nest' => 4,
        'egg' => 15,
        'docker_image' => $egg['docker_image'],
        'startup' => $egg['startup'],
        'environment' => ['SERVER_JARFILE' => 'server.jar', 'MC_VERSION' => '1.20', 'FOO' => '', 'LOCKED_SETTING' => 'locked'],
        'limits' => ['memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100],
        'feature_limits' => ['databases' => 0, 'allocations' => 1, 'backups' => 0],
        'deploy' => ['locations' => [1], 'dedicated_ip' => false, 'port_range' => []],
        'start_on_completion' => true,
    ]);
    $id = $created['id'];
    $api->suspend($id);
    $suspended = $api->getServer($id);
    $api->unsuspend($id);
    $unsuspended = $api->getServer($id);
    $api->updateStartup($id, ['egg' => 15, 'image' => $egg['docker_image'], 'startup' => $egg['startup'], 'environment' => [], 'skip_scripts' => false]);
    $api->delete($id);

    $createRequest = collect($panel->requests)->first(static fn (array $request): bool => $request['method'] === 'POST' && $request['path'] === '/api/application/servers');
    expect($created)->not->toHaveKey('nest_id')
        ->and($createRequest['body'])->not->toHaveKey('nest')
        ->and($createRequest['body']['egg'] ?? null)->toBe(15)
        ->and($suspended['suspended'])->toBeTrue()
        ->and($unsuspended['suspended'])->toBeFalse()
        ->and($api->findServerByExternalId('agovena-777'))->toBeNull()
        ->and(collect($panel->requests)->pluck('path')->all())->not->toContain('/api/application/nests');
});

test('explicit panel versions skip detection', function (string $version, string $acceptHeader) {
    enablePterodactyl();
    $panel = officialPterodactylPanel($version);
    pterodactylVersionedApi(['panel_version' => strtoupper($version)])->connectionTest();

    expect($panel->requests)->toHaveCount(1)
        ->and($panel->requests[0]['path'])->toBe('/api/application/servers')
        ->and($panel->requests[0]['accept'])->toBe($acceptHeader);
})->with([
    '1.x' => ['v1', 'application/vnd.pterodactyl.v1+json'],
    '2.0' => ['v2', 'application/json'],
]);

test('detected panel versions are cached per panel url', function () {
    enablePterodactyl();
    $panel = officialPterodactylPanel('v2');

    pterodactylVersionedApi()->connectionTest();
    pterodactylVersionedApi()->connectionTest();

    expect(array_column($panel->requests, 'path'))->toBe([
        '/api/application/nests',
        '/api/application/tags',
        '/api/application/servers',
        '/api/application/servers',
    ]);
});

test('invalid and unsupported panel versions fail closed', function () {
    enablePterodactyl();
    Http::fake(['*' => Http::response(['errors' => [['code' => 'NotFoundHttpException', 'status' => '404', 'detail' => 'Not found.']]], 404)]);

    expect(fn () => pterodactylVersionedApi(['panel_version' => 'v3'])->connectionTest())
        ->toThrow(PterodactylProviderException::class, 'pterodactyl::messages.errors.invalid_panel_version');
    Http::assertSentCount(0);

    expect(fn () => pterodactylVersionedApi()->connectionTest())
        ->toThrow(PterodactylProviderException::class, 'pterodactyl::messages.errors.unsupported_version');
    Http::assertSentCount(2);

    $health = app(PterodactylProvisioner::class)->testServer(array_merge(officialPterodactylConnection(), ['panel_version' => 'latest']));
    expect($health->ok)->toBeFalse()
        ->and($health->message)->toBe('pterodactyl::messages.errors.invalid_panel_version')
        ->and(__('pterodactyl::messages.errors.unsupported_version'))->not->toBe('pterodactyl::messages.errors.unsupported_version');
    app()->setLocale('nl');
    expect(__('pterodactyl::messages.errors.unsupported_version'))->toContain('panelversie');
});

test('panel version detection surfaces credential and panel failures', function (int $status, string $errorKey) {
    enablePterodactyl();
    Http::fake(['*' => Http::response(['errors' => [['code' => 'Error', 'status' => (string) $status, 'detail' => 'Failure.']]], $status)]);

    expect(fn () => pterodactylVersionedApi()->connectionTest())
        ->toThrow(PterodactylProviderException::class, $errorKey);
    Http::assertSentCount(1);
})->with([
    'unauthorized' => [401, 'pterodactyl::messages.errors.unauthorized'],
    'server error' => [500, 'pterodactyl::messages.errors.provider_failed'],
]);

test('a 1.x key without nest permission is still detected as 1.x', function () {
    enablePterodactyl();
    Http::fake(function (Request $request) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return $path === '/api/application/nests'
            ? Http::response(['errors' => [['code' => 'AccessDeniedHttpException', 'status' => '403', 'detail' => 'Forbidden.']]], 403)
            : Http::response(['object' => 'list', 'data' => [], 'meta' => ['pagination' => ['total_pages' => 1]]]);
    });

    pterodactylVersionedApi()->connectionTest();

    Http::assertSentCount(2);
    Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/api/application/servers')
        && $request->header('Accept') === ['application/vnd.pterodactyl.v1+json']);
});

test('pterodactyl lifecycle accepts panel 2.0 servers without a nest', function () {
    $api = enablePterodactyl();
    $api->panelV2 = true;
    $instance = payForPterodactylProduct(makePterodactylProduct());
    $orchestrator = app(ProvisioningOrchestrator::class);
    expect($api->serversById[10])->not->toHaveKey('nest');

    $instance = $orchestrator->suspend($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Suspended);
    $instance = $orchestrator->unsuspend($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Active);

    $meta = $instance->meta;
    $instance = $orchestrator->changePlan($instance, [
        'id' => '2048',
        'provider_key' => 'pterodactyl',
        'provider_settings' => array_merge($meta['provider_settings'], [
            'memory' => '2048',
            'disk' => '4096',
            'docker_image' => 'ghcr.io/pterodactyl/games:java',
            'startup' => 'java -jar server.jar',
            'environment' => 'FOO=changed',
        ]),
        'capacity_key' => 'pterodactyl:location-1',
        'requirements' => ['memory' => 2048, 'disk' => 4096],
    ]);
    expect($instance->status)->toBe(ServiceInstanceStatus::Active)
        ->and($api->lastStartupPayload['egg'] ?? null)->toBe(15)
        ->and($api->lastStartupPayload['skip_scripts'] ?? null)->toBeFalse();

    $instance = $orchestrator->terminate($instance);
    expect($instance->status)->toBe(ServiceInstanceStatus::Terminated)
        ->and(isset($api->serversById[10]))->toBeFalse();
});

test('pterodactyl refuses a panel 2.0 server whose egg left the configured tag', function () {
    $api = enablePterodactyl();
    $api->panelV2 = true;
    $api->eggsByNest[1] = [['id' => 16, 'name' => 'Alternate egg']];
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-ADOPT-V2-TAG',
        'status' => ServiceInstanceStatus::Provisioning,
        'provider_key' => 'pterodactyl',
        'customer_email' => 'adopt-v2@example.test',
        'meta' => ['provider_settings' => [
            'location_id' => '1',
            'nest_id' => '1',
            'egg_id' => '15',
            'memory' => '1024',
            'disk' => '2048',
        ]],
    ]);
    $server = [
        'id' => 79,
        'external_id' => 'agovena-'.$instance->id,
        'identifier' => 'adopt-v2',
        'uuid' => 'adopt-v2-uuid',
        'user' => 1,
        'node_id' => 1,
        'location_id' => 1,
        'egg' => 15,
        'limits' => ['memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 100],
        'feature_limits' => ['databases' => 0, 'allocations' => 1, 'backups' => 0],
    ];
    $api->serversByExternalId[$server['external_id']] = $server;
    $api->serversById[79] = $server;

    expect(fn () => app(PterodactylProvisioner::class)->provision(EloquentProvisionedServiceResolver::info($instance)))
        ->toThrow(ValidationException::class);
    expect(PterodactylServer::query()->where('service_instance_id', $instance->id)->exists())->toBeFalse();
});

/** @param array<string, mixed> $overrides @return array<string, mixed> */
function officialPterodactylServerRow(array $overrides = []): array
{
    return array_merge([
        'id' => 10, 'external_id' => 'agovena-501', 'uuid' => '00000010-0000-4000-8000-000000000000', 'uuidShort' => '00000010',
        'name' => 'Survival server', 'status' => null, 'owner_id' => 1, 'node_id' => 1, 'allocation_id' => 110, 'nest_id' => 1, 'egg_id' => 15,
        'startup' => 'java -jar {{SERVER_JARFILE}}', 'image' => 'ghcr.io/pterodactyl/games:java', 'skip_scripts' => false,
        'memory' => 1024, 'swap' => 0, 'disk' => 2048, 'io' => 500, 'cpu' => 200, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0,
        'variables' => [],
    ], $overrides);
}

test('a panel URL that is refused names the panel URL instead of the product mapping', function () {
    enablePterodactyl();
    skipWhenExtensionOlderThan('pterodactyl', '1.1.3', 'Pterodactyl connection errors that name the setting');
    Http::fake();
    $api = new HttpPterodactylApi(app(ExtensionSettingsRepository::class), [
        'panel_url' => 'http://127.0.0.1:8341',
        'application_api_key' => 'ptla_test_only',
        'user_id' => '1',
    ]);

    try {
        $api->getDeployableNodes(1, 1024, 1024);
        $this->fail('A loopback panel URL must be refused.');
    } catch (PterodactylProviderException $exception) {
        expect($exception->errorKey)->toBe('pterodactyl::messages.errors.invalid_panel_url')
            ->and(__($exception->errorKey))->not->toContain('location');
    }
    Http::assertNothingSent();
});

test('a server test without the required connection settings names those settings', function () {
    enablePterodactyl();
    skipWhenExtensionOlderThan('pterodactyl', '1.1.3', 'Pterodactyl connection errors that name the setting');
    $provisioner = app(PterodactylProvisioner::class);

    $missingKey = $provisioner->testServer(['panel_url' => 'https://panel.example.test', 'user_id' => '1']);
    $badUser = $provisioner->testServer(['panel_url' => 'https://panel.example.test', 'application_api_key' => 'ptla_test_only', 'user_id' => 'x']);

    expect($missingKey->message)->toBe('pterodactyl::messages.errors.incomplete_server')
        ->and($badUser->message)->toBe('pterodactyl::messages.errors.incomplete_server')
        ->and(__('pterodactyl::messages.errors.incomplete_server'))->toContain('API key');
});
