<?php

declare(strict_types=1);

use Agovena\Modules\Digital\DigitalDeliveryService;
use Agovena\Modules\Digital\Models\DigitalAsset;
use Agovena\Modules\Digital\Webhooks\DownloadsWebhookEvents;
use Agovena\Modules\DigitalDelivery\DigitalSecretFulfillmentService;
use Agovena\Modules\DigitalDelivery\Webhooks\DigitalDeliveryWebhookEvents;
use Agovena\Modules\Domains\Enums\DomainRegistrationStatus;
use Agovena\Modules\Domains\Models\DomainRegistration;
use Agovena\Modules\Domains\Webhooks\DomainsWebhookEvents;
use Agovena\Modules\Events\Enums\EventStatus;
use Agovena\Modules\Events\EventService;
use Agovena\Modules\Events\Models\Event;
use Agovena\Modules\Events\Models\EventPerformance;
use Agovena\Modules\Events\Models\EventTicketType;
use Agovena\Modules\Events\Webhooks\EventsWebhookEvents;
use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use Agovena\Modules\Provisioning\ProvisioningService;
use Agovena\Modules\Provisioning\Webhooks\ProvisioningWebhookEvents;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Webhooks\DeliverWebhook;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookField;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const MODULE_WEBHOOK_EVENTS = [
    'provisioning' => ['service.provisioned', 'service.suspended', 'service.unsuspended', 'service.terminated', 'service.provisioning_failed', 'service.manual_review'],
    'domains' => ['domain.registered', 'domain.renewed', 'domain.registration_failed', 'domain.expiring_soon'],
    'events' => ['event_tickets.issued'],
    'digital-delivery' => ['digital_delivery.delivered', 'digital_delivery.awaiting_manual'],
    'downloads' => ['downloads.granted'],
];

beforeEach(function (): void {
    Queue::fake([DeliverWebhook::class]);
});

/** The coordinated-packages CI job runs the dev Modules; the other jobs use optional-packages main. */
function requireModuleWebhookEvents(string $sourceClass): void
{
    if (! class_exists($sourceClass)) {
        test()->markTestSkipped('This optional-packages revision predates Module webhook events.');
    }
}

function moduleWebhook(bool $personal = false): WebhookEndpoint
{
    return WebhookEndpoint::query()->create([
        'name' => 'Module events', 'url' => 'https://example.com/hook', 'secret' => 'secret',
        'events' => ['*'], 'active' => true, 'include_personal_data' => $personal,
    ]);
}

/** @return list<array<string, mixed>> */
function moduleDeliveries(string $event): array
{
    return WebhookDelivery::query()->where('event_type', $event)->orderBy('id')->get()
        ->map(fn (WebhookDelivery $delivery): array => $delivery->payload)->all();
}

it('registers the events of each enabled Module with its own id and nothing for disabled Modules', function (): void {
    $catalog = app(WebhookEventCatalog::class);
    expect($catalog->all())->not->toContain('service.provisioned', 'domain.registered');

    installAndEnableModules(array_keys(MODULE_WEBHOOK_EVENTS));
    requireModuleWebhookEvents(ProvisioningWebhookEvents::class);
    $catalog = app(WebhookEventCatalog::class);

    foreach (MODULE_WEBHOOK_EVENTS as $moduleId => $events) {
        foreach ($events as $event) {
            $definition = $catalog->find($event);
            expect($definition)->not->toBeNull()
                ->and($catalog->sourceOf($event))->toBe($moduleId)
                ->and($definition->translatedLabel())->not->toContain('::')
                ->and($definition->translatedGroupLabel())->not->toContain('::');
            foreach ($definition->fields as $field) {
                expect(WebhookField::isForbiddenName($field->name))->toBeFalse();
            }
        }
    }

    app()->setLocale('nl');
    expect($catalog->find('service.provisioned')->translatedLabel())->toBe('Dienst geactiveerd')
        ->and($catalog->find('domain.expiring_soon')->translatedLabel())->toBe('Domein verloopt binnenkort');
});

it('sends service lifecycle events without provider details or failure messages', function (): void {
    installAndEnableModule('provisioning');
    requireModuleWebhookEvents(ProvisioningWebhookEvents::class);
    moduleWebhook();
    $product = Product::factory()->active()->create(['name' => 'VPS small']);
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-W1-1', 'status' => ServiceInstanceStatus::Pending, 'product_id' => $product->id,
        'customer_email' => 'svc@example.test', 'customer_name' => 'Service Buyer',
        'provider_key' => 'secret-provider', 'external_ref' => 'srv-internal-42', 'meta' => [],
    ]);
    $service = app(ProvisioningService::class);

    $instance = $service->activate($instance, 'srv-internal-42');
    $instance = $service->suspend($instance);
    $instance = $service->unsuspend($instance);
    $instance = $service->terminate($instance);
    $failed = ServiceInstance::query()->create([
        'number' => 'SVC-W1-2', 'status' => ServiceInstanceStatus::Provisioning,
        'customer_email' => 'svc@example.test', 'meta' => [],
    ]);
    $service->fail($failed, 'Panel at 10.0.0.5 refused login for admin');
    $service->fail($failed->fresh(), 'again');

    $provisioned = moduleDeliveries('service.provisioned');
    expect($provisioned)->toHaveCount(1)
        ->and($provisioned[0]['data'])->toMatchArray(['service_number' => 'SVC-W1-1', 'status' => 'active', 'product_name' => 'VPS small'])
        ->and($provisioned[0]['data'])->not->toHaveKeys(['customer_email', 'customer_name', 'external_ref', 'provider_key'])
        ->and(moduleDeliveries('service.suspended'))->toHaveCount(1)
        ->and(moduleDeliveries('service.unsuspended'))->toHaveCount(1)
        ->and(moduleDeliveries('service.terminated'))->toHaveCount(1)
        ->and(moduleDeliveries('service.provisioning_failed'))->toHaveCount(1);

    $all = json_encode(WebhookDelivery::query()->pluck('payload')->all());
    expect($all)->not->toContain('10.0.0.5')
        ->not->toContain('srv-internal-42')
        ->not->toContain('secret-provider')
        ->not->toContain('svc@example.test');
});

it('warns once per expiry date about domains that expire soon', function (): void {
    installAndEnableModule('domains');
    requireModuleWebhookEvents(DomainsWebhookEvents::class);
    moduleWebhook(personal: true);
    $soon = DomainRegistration::query()->create([
        'number' => 'DOM-W1-1', 'domain_name' => 'janssens.example', 'status' => DomainRegistrationStatus::Active,
        'expires_at' => now()->addDays(10)->addHour(), 'auto_renew' => false, 'customer_email' => 'jan@example.test',
    ]);
    DomainRegistration::query()->create([
        'number' => 'DOM-W1-2', 'domain_name' => 'later.example', 'status' => DomainRegistrationStatus::Active,
        'expires_at' => now()->addDays(90),
    ]);
    DomainRegistration::query()->create([
        'number' => 'DOM-W1-3', 'domain_name' => 'gone.example', 'status' => DomainRegistrationStatus::Cancelled,
        'expires_at' => now()->addDays(5),
    ]);

    $this->artisan('agovena:detect-expiring-domains')->assertSuccessful();
    $this->artisan('agovena:detect-expiring-domains')->assertSuccessful();

    $sent = moduleDeliveries('domain.expiring_soon');
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['data'])->toMatchArray([
            'registration_number' => 'DOM-W1-1', 'domain_name' => 'janssens.example',
            'days_left' => 10, 'auto_renew' => false, 'customer_email' => 'jan@example.test',
        ]);

    // A renewal moves the expiry date, so the next warning is sent again later.
    $soon->forceFill(['expires_at' => now()->addDays(20)])->save();
    $this->artisan('agovena:detect-expiring-domains')->assertSuccessful();
    expect(moduleDeliveries('domain.expiring_soon'))->toHaveCount(2);
});

it('keeps the domain name out of webhooks without customer details', function (): void {
    installAndEnableModule('domains');
    requireModuleWebhookEvents(DomainsWebhookEvents::class);
    moduleWebhook();
    DomainRegistration::query()->create([
        'number' => 'DOM-W1-4', 'domain_name' => 'private-name.example', 'status' => DomainRegistrationStatus::Active,
        'expires_at' => now()->addDays(3),
    ]);

    $this->artisan('agovena:detect-expiring-domains')->assertSuccessful();

    expect(moduleDeliveries('domain.expiring_soon')[0]['data'])->not->toHaveKey('domain_name')
        ->and(json_encode(moduleDeliveries('domain.expiring_soon')))->not->toContain('private-name');
});

it('sends one ticket sale per order and event, without ticket tokens', function (): void {
    installAndEnableModule('events');
    requireModuleWebhookEvents(EventsWebhookEvents::class);
    moduleWebhook();
    $event = Event::query()->create(['name' => 'Spring Concert', 'slug' => 'spring-'.Str::lower(Str::random(4)), 'status' => EventStatus::Published]);
    $performance = EventPerformance::query()->create(['event_id' => $event->id, 'starts_at' => now()->addWeek(), 'capacity' => 50]);
    $product = Product::factory()->active()->create(['name' => 'Stalls ticket', 'price_amount' => 3500]);
    app(ProductCapabilityManager::class)->enable($product, 'event_ticket');
    EventTicketType::query()->create(['event_id' => $event->id, 'performance_id' => $performance->id, 'product_id' => $product->id, 'name' => 'Stalls']);
    $order = Order::factory()->create(['customer_email' => 'fan@example.test']);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 3]);

    app(EventService::class)->issueFromPaidOrder($order);
    app(EventService::class)->issueFromPaidOrder($order);

    $sent = moduleDeliveries('event_tickets.issued');
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['data'])->toMatchArray(['event_name' => 'Spring Concert', 'ticket_count' => 3, 'order_number' => $order->number])
        ->and(json_encode($sent))->not->toContain('fan@example.test');
});

it('never sends digital codes and reports orders that wait for staff', function (): void {
    installAndEnableModule('digital-delivery');
    requireModuleWebhookEvents(DigitalDeliveryWebhookEvents::class);
    moduleWebhook(personal: true);
    $product = Product::factory()->active()->create();
    app(ProductCapabilityManager::class)->enable($product, 'digital_secret', ['source' => 'pool']);
    app(DigitalSecretFulfillmentService::class)->addPoolItems($product, ['KEY-ALPHA-1111']);
    $customer = Customer::factory()->create();
    $order = Order::factory()->create(['customer_id' => $customer->id, 'customer_email' => $customer->email]);
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 3]);

    app(DigitalSecretFulfillmentService::class)->fulfillPaidOrder($order);

    expect(moduleDeliveries('digital_delivery.delivered')[0]['data'])->toMatchArray(['delivered_count' => 1, 'order_number' => $order->number])
        ->and(moduleDeliveries('digital_delivery.awaiting_manual')[0]['data'])->toMatchArray(['pending_count' => 2])
        ->and(json_encode(WebhookDelivery::query()->pluck('payload')->all()))->not->toContain('KEY-ALPHA')->not->toContain('1111');
});

it('sends downloads.granted without download links or tokens', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('digital/w1.txt', 'file');
    installAndEnableModule('downloads');
    requireModuleWebhookEvents(DownloadsWebhookEvents::class);
    moduleWebhook();
    $product = Product::factory()->active()->create();
    app(ProductCapabilityManager::class)->enable($product, 'digital');
    DigitalAsset::query()->create(['product_id' => $product->id, 'label' => 'Guide', 'disk' => 'local', 'path' => 'digital/w1.txt', 'filename' => 'guide.txt', 'is_active' => true]);
    $order = Order::factory()->create();
    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1]);

    app(DigitalDeliveryService::class)->grantForPaidOrder($order);

    $sent = moduleDeliveries('downloads.granted');
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['data'])->toBe(['order_id' => $order->id, 'order_number' => $order->number, 'file_count' => 1, 'customer_id' => $order->customer_id]);
});
