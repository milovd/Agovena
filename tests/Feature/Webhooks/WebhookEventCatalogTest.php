<?php

declare(strict_types=1);

use App\Agovena\Webhooks\Contracts\WebhookEventSource;
use App\Agovena\Webhooks\CoreWebhookEvents;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookEventDefinition;
use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookField;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;

function fixtureSource(string $moduleId, array $definitions): WebhookEventSource
{
    return new class($moduleId, $definitions) implements WebhookEventSource
    {
        public function __construct(private string $id, private array $definitions) {}

        public function moduleId(): string
        {
            return $this->id;
        }

        public function events(): array
        {
            return $this->definitions;
        }
    };
}

function fixtureEvent(string $name, array $fields = []): WebhookEventDefinition
{
    return new WebhookEventDefinition(
        name: $name,
        group: 'services',
        label: 'fixture::webhooks.'.$name,
        groupLabel: 'fixture::webhooks.group',
        description: 'Fixture event.',
        fields: $fields ?: [new WebhookField('service_id', 'integer', 'Service id.')],
    );
}

it('lists every event a merchant needs, in stable groups', function (): void {
    $catalog = app(WebhookEventCatalog::class);

    expect($catalog->all())->toContain(
        'customer.registered',
        'order.created', 'order.paid', 'order.cancelled', 'order.refunded',
        'payment.recorded', 'payment.failed', 'refund.recorded',
        'invoice.issued', 'invoice.paid', 'invoice.overdue', 'invoice.voided', 'credit_note.issued',
        'subscription.created', 'subscription.renewed', 'subscription.renewal_failed', 'subscription.cancelled', 'subscription.ended',
        'ticket.created', 'ticket.customer_replied', 'ticket.closed',
        'product.low_stock', 'product.out_of_stock',
        'backup.failed', 'package.update_available', 'maintenance.enabled', 'maintenance.disabled',
    )->and($catalog->all())->not->toContain(CoreWebhookEvents::TEST_EVENT)
        ->and(array_keys($catalog->groups()))->toBe(['orders', 'payments', 'invoices', 'customers', 'subscriptions', 'support', 'inventory', 'operations']);
});

it('keeps the six events of v0.0.x under the same names', function (): void {
    expect(app(WebhookEventCatalog::class)->all())->toContain(
        'order.created', 'order.paid', 'order.cancelled', 'payment.recorded', 'refund.recorded', 'credit_note.issued',
    );
});

it('gives every Core event a version, a translated label in both languages and a documented field list', function (string $locale): void {
    app()->setLocale($locale);
    foreach (app(WebhookEventCatalog::class)->definitions(includeUnsubscribable: true) as $definition) {
        expect($definition->version)->toBeGreaterThanOrEqual(1)
            ->and(Lang::has($definition->label, $locale, false))->toBeTrue($definition->name.' label '.$locale)
            ->and(Lang::has($definition->groupLabel, $locale, false))->toBeTrue($definition->name.' group '.$locale)
            ->and($definition->description)->not->toBe('');
        foreach ($definition->fields as $field) {
            expect($field->description)->not->toBe('', $definition->name.'.'.$field->name);
            if ($field->label !== null) {
                expect(Lang::has($field->label, $locale, false))->toBeTrue($field->label.' '.$locale);
            }
        }
    }
})->with(['en', 'nl']);

it('lets a Module register its own events without Core knowing the Module', function (): void {
    Queue::fake();
    $catalog = app(WebhookEventCatalog::class);
    $catalog->register(fixtureSource('fixture-module', [fixtureEvent('service.fixtured')]));

    expect($catalog->all())->toContain('service.fixtured')
        ->and($catalog->sourceOf('service.fixtured'))->toBe('fixture-module')
        ->and($catalog->sourceOf('order.paid'))->toBe('core')
        ->and(collect($catalog->schema())->firstWhere('name', 'service.fixtured'))->toMatchArray([
            'version' => 1,
            'group' => 'services',
            'source' => 'fixture-module',
            'subscribable' => true,
        ]);

    WebhookEndpoint::query()->create([
        'name' => 'Ops', 'url' => 'https://example.com/hook', 'secret' => 's',
        'events' => ['service.fixtured'], 'active' => true,
    ]);
    app(WebhookEventPublisher::class)->publish('service.fixtured', ['service_id' => 4, 'root_password' => 'x']);

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->payload['data'])->toBe(['service_id' => 4])
        ->and($delivery->payload['version'])->toBe(1);
});

it('never lets a Module replace a Core event or another Module event', function (): void {
    $catalog = app(WebhookEventCatalog::class);
    $catalog->register(fixtureSource('first', [fixtureEvent('service.claimed')]));
    $catalog->register(fixtureSource('second', [fixtureEvent('service.claimed'), fixtureEvent('order.paid')]));

    expect($catalog->sourceOf('service.claimed'))->toBe('first')
        ->and($catalog->sourceOf('order.paid'))->toBe('core')
        ->and($catalog->find('order.paid')?->group)->toBe('orders');
});

it('ignores a Module source that throws, so one broken Module does not stop webhooks', function (): void {
    $catalog = app(WebhookEventCatalog::class);
    $catalog->register(new class implements WebhookEventSource
    {
        public function moduleId(): string
        {
            return 'broken';
        }

        public function events(): array
        {
            throw new RuntimeException('Broken Module.');
        }
    });

    expect($catalog->all())->toContain('order.paid');
});

it('ignores events outside the catalog, as older Modules may publish nothing registered', function (): void {
    Queue::fake();
    WebhookEndpoint::query()->create([
        'name' => 'Everything', 'url' => 'https://example.com/hook', 'secret' => 's', 'events' => ['*'], 'active' => true,
    ]);

    app(WebhookEventPublisher::class)->publish('unknown.event', ['secret' => 'x']);
    app(WebhookEventPublisher::class)->publish(CoreWebhookEvents::TEST_EVENT, ['message' => 'not on demand']);

    expect(WebhookDelivery::query()->count())->toBe(0);
});

it('sends every event to a webhook that subscribes to all events, including Module events added later', function (): void {
    Queue::fake();
    WebhookEndpoint::query()->create([
        'name' => 'Everything', 'url' => 'https://example.com/hook', 'secret' => 's', 'events' => ['*'], 'active' => true,
    ]);
    app(WebhookEventCatalog::class)->register(fixtureSource('later', [fixtureEvent('service.later')]));

    app(WebhookEventPublisher::class)->publish('order.paid', ['order_id' => 1]);
    app(WebhookEventPublisher::class)->publish('service.later', ['service_id' => 2]);

    expect(WebhookDelivery::query()->pluck('event_type')->all())->toBe(['order.paid', 'service.later']);
});

it('rejects definitions that would send secrets or payment details', function (string $name): void {
    expect(fn () => new WebhookField($name, 'string', 'Forbidden.'))->toThrow(InvalidArgumentException::class);
})->with(['password', 'root_password', 'api_key', 'access_token', 'webhook_secret', 'card_number', 'iban', 'cvc', 'license_key', 'totp_code_secret', 'session_id', 'recovery_codes', 'two_factor_secret', 'authorization_header']);

it('rejects broken definitions', function (): void {
    expect(fn () => new WebhookEventDefinition('Order Paid', 'orders', 'l', 'g', 'd', []))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WebhookEventDefinition('order.paid', 'orders', 'l', 'g', 'd', [new WebhookField('total', 'money', 'Total.', currencyField: 'currency')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WebhookEventDefinition('order.paid', 'orders', 'l', 'g', 'd', [], version: 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WebhookEventDefinition('order.paid', 'orders', 'l', 'g', 'd', [], tone: 'rainbow'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WebhookEventDefinition('order.paid', 'orders', 'l', 'g', 'd', [], headlineField: 'missing'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WebhookField('total', 'array', 'Lists are never sent.'))->toThrow(InvalidArgumentException::class);
});
