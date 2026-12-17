<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Webhooks\Contracts\WebhookEventSource;
use App\Agovena\Webhooks\DeliverWebhook;
use App\Agovena\Webhooks\DiscordMessage;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookEventDefinition;
use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookField;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\Support\FakeDiscordWebhook;

/** @return array<string, mixed> */
function discordFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path('tests/fixtures/webhooks/'.$name.'.json')), true, flags: JSON_THROW_ON_ERROR);
}

function discordEndpoint(array $events = ['*'], bool $personal = false): WebhookEndpoint
{
    return WebhookEndpoint::query()->create([
        'name' => 'Shop alerts',
        'destination' => 'discord',
        'url' => FakeDiscordWebhook::URL,
        'secret' => 'unused-by-discord',
        'events' => $events,
        'include_personal_data' => $personal,
        'active' => true,
    ]);
}

/** Plausible data for every declared field, so each event renders with all of its fields. */
function sampleDataFor(WebhookEventDefinition $definition): array
{
    $data = [];
    foreach ($definition->fields as $field) {
        $data[$field->name] = match ($field->type) {
            'integer' => 12,
            'money' => 123456,
            'currency' => 'EUR',
            'boolean' => true,
            'datetime' => '2026-12-17T10:00:00+00:00',
            'date' => '2026-12-31',
            'email' => 'customer@example.com',
            'enum' => 'paid',
            default => 'Sample '.$field->name,
        };
    }

    return $data;
}

beforeEach(function (): void {
    Queue::fake();
    config(['app.url' => 'https://shop.example.com']);
    URL::forceRootUrl('https://shop.example.com');
    URL::forceScheme('https');
});

it('renders every subscribable event as a valid Discord embed instead of a JSON dump', function (): void {
    $catalog = app(WebhookEventCatalog::class);
    $endpoint = discordEndpoint(personal: true);

    foreach ($catalog->definitions(includeUnsubscribable: true) as $definition) {
        WebhookDelivery::query()->delete();
        if ($definition->name === 'webhook.test') {
            app(WebhookEventPublisher::class)->sendTest($endpoint);
        } else {
            app(WebhookEventPublisher::class)->publish($definition->name, sampleDataFor($definition));
        }
        $delivery = WebhookDelivery::query()->sole();
        $message = app(DiscordMessage::class)->build($delivery->payload);
        $embed = $message['embeds'][0];

        expect(FakeDiscordWebhook::validate($message))->toBe([], $definition->name)
            ->and($message['allowed_mentions'])->toBe(['parse' => []])
            ->and($embed['title'])->toStartWith($definition->translatedLabel())
            ->and($embed['title'])->not->toContain($definition->name)
            ->and($embed['color'])->toBe(DiscordMessage::COLOURS[$definition->tone])
            ->and($embed['footer']['text'])->toEndWith(' · '.$definition->name)
            ->and(json_encode($embed))->not->toContain('{\"');

        foreach ($embed['fields'] as $field) {
            expect($field['name'])->not->toMatch('/^[a-z_]+$/', $definition->name.' shows a raw field key');
        }
        if ($definition->adminRoute !== null) {
            expect($embed['url'] ?? null)->toStartWith('https://shop.example.com/admin', $definition->name);
        }
    }
});

it('delivers an order paid embed with amount, order number and an Admin link to a fake Discord endpoint', function (): void {
    $discord = FakeDiscordWebhook::fake();
    discordEndpoint(['order.paid']);
    $fixture = discordFixture('order.paid');

    app(WebhookEventPublisher::class)->publish('order.paid', $fixture['data']);
    $delivery = WebhookDelivery::query()->sole();
    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe('delivered')
        ->and($discord->rejections)->toBe([])
        ->and($discord->accepted)->toHaveCount(1);

    $embed = $discord->accepted[0]['embeds'][0];
    $fields = collect($embed['fields'])->pluck('value', 'name');
    expect($embed['title'])->toBe('Order paid · ORD-2026-0042')
        ->and($embed['color'])->toBe(DiscordMessage::COLOURS['success'])
        ->and($embed['url'])->toBe('https://shop.example.com/admin/orders/42')
        ->and($fields['Total'])->toContain('49.99')
        ->and($fields['Total'])->toContain('€')
        ->and($fields['Items'])->toBe('3')
        ->and($fields['Status'])->toBe('Paid')
        ->and($fields)->not->toHaveKey('Customer')
        ->and($fields)->not->toHaveKey('Email');

    $sent = json_encode($discord->accepted);
    foreach (['4111111111111111', 'hunter2', 'agv_secret', 'Main Street', 'ada@example.com', 'Ada Lovelace'] as $leak) {
        expect($sent)->not->toContain($leak);
    }
});

it('shows customer details in Discord only when the webhook includes them', function (): void {
    $discord = FakeDiscordWebhook::fake();
    discordEndpoint(['order.paid'], personal: true);

    app(WebhookEventPublisher::class)->publish('order.paid', discordFixture('order.paid')['data']);
    (new DeliverWebhook(WebhookDelivery::query()->sole()->id))->handle();

    $fields = collect($discord->accepted[0]['embeds'][0]['fields'])->pluck('value', 'name');
    expect($fields['Customer'])->toBe('Ada Lovelace')
        ->and($fields['Email'])->toBe('ada@example.com')
        ->and(json_encode($discord->accepted))->not->toContain('4111111111111111');
});

it('never pings anyone and escapes markdown written by customers', function (): void {
    $discord = FakeDiscordWebhook::fake();
    discordEndpoint(['ticket.created'], personal: true);

    app(WebhookEventPublisher::class)->publish('ticket.created', discordFixture('ticket.created.hostile')['data']);
    (new DeliverWebhook(WebhookDelivery::query()->sole()->id))->handle();

    expect($discord->rejections)->toBe([]);
    $message = $discord->accepted[0];
    $fields = collect($message['embeds'][0]['fields'])->pluck('value', 'name');

    expect($message['allowed_mentions'])->toBe(['parse' => []])
        ->and($fields['Subject'])->toStartWith('\@everyone \<\@&123\> check \[this link\]\(https://phish.example\) \`code\` and \*\*bold\*\*')
        ->and($fields['Customer'])->toBe('\@everyone \*\*Free\*\* \[prize\]\(https://phish.example\)')
        ->and(mb_strlen($fields['Subject']))->toBeLessThanOrEqual(DiscordMessage::FIELD_VALUE_LIMIT)
        ->and($message['embeds'][0]['color'])->toBe(DiscordMessage::COLOURS['info']);
});

it('keeps long values and many fields inside the Discord limits', function (): void {
    $fields = [];
    for ($i = 1; $i <= 30; $i++) {
        $fields[] = new WebhookField('field_'.$i, 'string', 'Long field.', label: 'Field '.$i, inline: false);
    }
    app(WebhookEventCatalog::class)->register(new class($fields) implements WebhookEventSource
    {
        public function __construct(private array $fields) {}

        public function moduleId(): string
        {
            return 'limits-fixture';
        }

        public function events(): array
        {
            return [new WebhookEventDefinition('limits.tested', 'limits', 'Limits '.str_repeat('long title ', 40), 'Limits', 'Fixture.', $this->fields, headlineField: 'field_1')];
        }
    });

    $discord = FakeDiscordWebhook::fake();
    discordEndpoint(['limits.tested']);
    $data = [];
    for ($i = 1; $i <= 30; $i++) {
        $data['field_'.$i] = str_repeat('é', 500).' end';
    }
    app(WebhookEventPublisher::class)->publish('limits.tested', $data);
    (new DeliverWebhook(WebhookDelivery::query()->sole()->id))->handle();

    expect($discord->rejections)->toBe([])
        ->and($discord->accepted)->toHaveCount(1);
    $embed = $discord->accepted[0]['embeds'][0];
    expect(mb_strlen($embed['title']))->toBeLessThanOrEqual(DiscordMessage::TITLE_LIMIT)
        ->and(count($embed['fields']))->toBeLessThanOrEqual(DiscordMessage::FIELD_COUNT_LIMIT)
        ->and(count($embed['fields']))->toBeGreaterThan(5);

    $product = discordFixture('product.low_stock')['data'];
    $message = app(DiscordMessage::class)->build(['type' => 'product.low_stock', 'data' => $product, 'links' => ['admin' => null]]);
    expect(FakeDiscordWebhook::validate($message))->toBe([])
        ->and(mb_strlen($message['embeds'][0]['title']))->toBeLessThanOrEqual(DiscordMessage::TITLE_LIMIT)
        ->and($message['embeds'][0]['title'])->toEndWith('…');
});

it('writes Discord messages in the store language, also from a queue worker', function (): void {
    app(SettingsRepository::class)->set('general', 'locale', 'nl');
    app()->setLocale('en');

    $message = app(DiscordMessage::class)->build(discordFixture('invoice.overdue'));
    $fields = collect($message['embeds'][0]['fields'])->pluck('value', 'name');

    expect($message['embeds'][0]['title'])->toBe('Factuur te laat · INV-2026-0012')
        ->and($fields)->toHaveKey('Dagen te laat')
        ->and(app()->getLocale())->toBe('en');
});

it('renders fixtures for overdue invoices and failed renewals with readable values', function (): void {
    $invoice = app(DiscordMessage::class)->build(discordFixture('invoice.overdue') + ['created_at' => '2026-12-17T08:00:00+00:00']);
    $fields = collect($invoice['embeds'][0]['fields'])->pluck('value', 'name');
    expect(FakeDiscordWebhook::validate($invoice))->toBe([])
        ->and($invoice['embeds'][0]['title'])->toBe('Invoice overdue · INV-2026-0012')
        ->and($invoice['embeds'][0]['color'])->toBe(DiscordMessage::COLOURS['danger'])
        ->and($invoice['embeds'][0]['timestamp'])->toBe('2026-12-17T08:00:00Z')
        ->and($fields['Total'])->toContain('121.00')
        ->and($fields['Due date'])->toBe('2026-12-01')
        ->and($fields['Days overdue'])->toBe('16');

    $renewal = app(DiscordMessage::class)->build(discordFixture('subscription.renewal_failed'));
    $fields = collect($renewal['embeds'][0]['fields'])->pluck('value', 'name');
    expect(FakeDiscordWebhook::validate($renewal))->toBe([])
        ->and($fields['Tries again'])->toBe('Yes')
        ->and($fields['Next attempt'])->toBe('<t:'.strtotime('2026-12-18T10:00:00+00:00').':f>')
        ->and($fields['Status'])->toBe('Past due')
        ->and($fields['Price'])->toContain('15.00');
});

it('waits as long as Discord asks after a 429 without using up an attempt', function (): void {
    $discord = FakeDiscordWebhook::fake()->rateLimitNext(2.5);
    $endpoint = discordEndpoint(['order.paid']);
    app(WebhookEventPublisher::class)->publish('order.paid', discordFixture('order.paid')['data']);
    $delivery = WebhookDelivery::query()->sole();

    $this->freezeSecond();
    (new DeliverWebhook($delivery->id))->handle();

    $delivery->refresh();
    expect($delivery->status)->toBe('retrying')
        ->and($delivery->attempt_count)->toBe(0)
        ->and($delivery->response_status)->toBe(429)
        ->and($delivery->next_attempt_at?->toDateTimeString())->toBe(now()->addSeconds(3)->toDateTimeString())
        ->and($endpoint->fresh()->rate_limited_until?->toDateTimeString())->toBe(now()->addSeconds(3)->toDateTimeString());
    Http::assertSentCount(1);

    // Still paused: the job leaves the delivery waiting and sends nothing.
    (new DeliverWebhook($delivery->id))->handle();
    Http::assertSentCount(1);
    expect($delivery->fresh()->status)->toBe('retrying');

    $this->travel(3)->seconds();
    $this->artisan('agovena:deliver-webhooks')->assertSuccessful();
    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe('delivered')
        ->and($delivery->fresh()->attempt_count)->toBe(1)
        ->and($discord->accepted)->toHaveCount(1);
});

it('pauses the webhook when Discord reports an empty rate limit bucket', function (): void {
    FakeDiscordWebhook::fake()->emptyBucketNext('1.500');
    $endpoint = discordEndpoint(['order.paid', 'order.created']);
    app(WebhookEventPublisher::class)->publish('order.paid', discordFixture('order.paid')['data']);
    app(WebhookEventPublisher::class)->publish('order.created', discordFixture('order.paid')['data']);
    [$first, $second] = WebhookDelivery::query()->orderBy('id')->get()->all();

    $this->freezeSecond();
    (new DeliverWebhook($first->id))->handle();
    (new DeliverWebhook($second->id))->handle();

    expect($first->fresh()->status)->toBe('delivered')
        ->and($endpoint->fresh()->rate_limited_until?->toDateTimeString())->toBe(now()->addSeconds(2)->toDateTimeString())
        ->and($second->fresh()->status)->toBe('retrying')
        ->and($second->fresh()->attempt_count)->toBe(0);
    Http::assertSentCount(1);

    $this->travel(2)->seconds();
    (new DeliverWebhook($second->id))->handle();
    expect($second->fresh()->status)->toBe('delivered');
});

it('gives up on a delivery that is still rate limited a day later', function (): void {
    FakeDiscordWebhook::fake()->rateLimitNext(30);
    discordEndpoint(['order.paid']);
    app(WebhookEventPublisher::class)->publish('order.paid', discordFixture('order.paid')['data']);
    $delivery = WebhookDelivery::query()->sole();
    $delivery->forceFill(['created_at' => now()->subHours(DeliverWebhook::RATE_LIMIT_GIVE_UP_HOURS + 1)])->save();

    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe('dead_letter')
        ->and($delivery->fresh()->failure_code)->toBe('rate_limited');
});

it('reads the wait from the JSON body, the Retry-After header or the reset header', function (): void {
    Http::fake([
        'https://a.example.com/*' => Http::response(['retry_after' => 0.2], 429),
        'https://b.example.com/*' => Http::response('', 429, ['Retry-After' => '7']),
        'https://c.example.com/*' => Http::response('', 429, ['X-RateLimit-Reset-After' => '4.2']),
        'https://d.example.com/*' => Http::response('', 429),
        'https://e.example.com/*' => Http::response(['retry_after' => 999999], 429),
    ]);

    expect(DeliverWebhook::retryAfterSeconds(Http::post('https://a.example.com/x')))->toBe(1)
        ->and(DeliverWebhook::retryAfterSeconds(Http::post('https://b.example.com/x')))->toBe(7)
        ->and(DeliverWebhook::retryAfterSeconds(Http::post('https://c.example.com/x')))->toBe(5)
        ->and(DeliverWebhook::retryAfterSeconds(Http::post('https://d.example.com/x')))->toBeNull()
        ->and(DeliverWebhook::retryAfterSeconds(Http::post('https://e.example.com/x')))->toBe(DeliverWebhook::MAX_RATE_LIMIT_WAIT_SECONDS);
});

it('keeps sending the signed JSON envelope to generic webhooks', function (): void {
    Http::fake(['https://example.com/*' => Http::response(['ok' => true], 200)]);
    WebhookEndpoint::query()->create([
        'name' => 'ERP', 'destination' => 'http', 'url' => 'https://example.com/hook',
        'secret' => 'generic-secret', 'events' => ['order.paid'], 'active' => true,
    ]);
    app(WebhookEventPublisher::class)->publish('order.paid', discordFixture('order.paid')['data']);
    (new DeliverWebhook(WebhookDelivery::query()->sole()->id))->handle();

    Http::assertSent(function ($request): bool {
        $json = $request->data();

        return ($json['type'] ?? null) === 'order.paid'
            && ($json['version'] ?? null) === 1
            && ! isset($json['embeds'])
            && ($json['links']['admin'] ?? null) === 'https://shop.example.com/admin/orders/42'
            && $request->hasHeader('X-Agovena-Event-Version', '1')
            && array_keys($json['data']) === ['order_id', 'order_number', 'status', 'payment_status', 'total', 'currency', 'item_count', 'customer_id'];
    });
});
