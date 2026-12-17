<?php

declare(strict_types=1);

use App\Agovena\Webhooks\DeliverWebhook;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Livewire\Admin\Webhooks\Index;
use App\Models\AuditLog;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeDiscordWebhook;

uses(CreatesStaff::class);

function adminWebhook(array $attributes = []): WebhookEndpoint
{
    return WebhookEndpoint::query()->create($attributes + [
        'name' => 'Shop alerts',
        'destination' => 'discord',
        'url' => FakeDiscordWebhook::URL,
        'secret' => 'secret',
        'events' => ['order.paid'],
        'active' => true,
    ]);
}

it('starts a new webhook with only the order events selected', function (): void {
    $this->actingAs($this->createStaff());

    Livewire::test(Index::class)
        ->call('toggleForm')
        ->assertSet('events', ['order.created', 'order.paid', 'order.cancelled', 'order.refunded'])
        ->assertSet('allEvents', false)
        ->assertSet('includePersonalData', false);
});

it('saves "all events" as a wildcard that also covers events added later', function (): void {
    $this->actingAs($this->createStaff());

    Livewire::test(Index::class)
        ->call('toggleForm')
        ->set('name', 'Everything')
        ->set('url', 'https://example.com/all')
        ->set('secret', 'generic-secret')
        ->set('allEvents', true)
        ->set('events', [])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(__('admin.webhooks.all_events_short'));

    expect(WebhookEndpoint::query()->sole()->events)->toBe(['*']);
});

it('creates a Discord webhook without a signing secret and with customer details off by default', function (): void {
    $this->actingAs($this->createStaff());

    Livewire::test(Index::class)
        ->call('toggleForm')
        ->set('destination', 'discord')
        ->assertSee(__('admin.webhooks.url_help_discord'))
        ->assertSee(__('admin.webhooks.secret_help_discord'))
        ->set('name', 'Discord orders')
        ->set('url', 'https://discord.com/api/webhooks/123456/abcDEF')
        ->set('events', ['order.created', 'order.paid', 'order.created'])
        ->call('save')
        ->assertHasNoErrors();

    $endpoint = WebhookEndpoint::query()->sole();
    expect($endpoint->secret)->toHaveLength(48)
        ->and($endpoint->events)->toBe(['order.created', 'order.paid'])
        ->and($endpoint->include_personal_data)->toBeFalse();
});

it('refuses a Discord webhook whose address is not a Discord webhook URL', function (): void {
    $this->actingAs($this->createStaff());

    Livewire::test(Index::class)
        ->call('toggleForm')
        ->set('destination', 'discord')
        ->set('name', 'Wrong')
        ->set('url', 'https://example.com/api/webhooks/1/abc')
        ->set('events', ['order.paid'])
        ->call('save')
        ->assertHasErrors(['url'])
        ->assertSee(__('admin.webhooks.validation_discord_url'));

    expect(WebhookEndpoint::query()->count())->toBe(0);
});

it('stores the customer details choice and shows it in the list', function (): void {
    $this->actingAs($this->createStaff());

    Livewire::test(Index::class)
        ->call('toggleForm')
        ->set('name', 'CRM')
        ->set('url', 'https://example.com/crm')
        ->set('secret', 'crm-secret')
        ->set('events', ['customer.registered'])
        ->set('includePersonalData', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(__('admin.webhooks.personal_data_short'));

    $endpoint = WebhookEndpoint::query()->sole();
    expect($endpoint->include_personal_data)->toBeTrue();
    expect(AuditLog::query()->where('action', 'webhook.endpoint_created')->sole()->properties)
        ->toMatchArray(['include_personal_data' => true]);
});

it('loads a wildcard webhook into the form with "all events" on', function (): void {
    $this->actingAs($this->createStaff());
    $endpoint = adminWebhook(['events' => ['*'], 'include_personal_data' => true]);

    Livewire::test(Index::class)
        ->call('edit', $endpoint->id)
        ->assertSet('allEvents', true)
        ->assertSet('includePersonalData', true)
        ->assertSee(__('admin.webhooks.all_events_help', ['count' => count(app(WebhookEventCatalog::class)->all())]));
});

it('keeps an event of a disabled Module valid when the webhook is saved again', function (): void {
    $this->actingAs($this->createStaff());
    $endpoint = adminWebhook(['events' => ['order.paid', 'service.provisioned']]);

    Livewire::test(Index::class)
        ->call('edit', $endpoint->id)
        ->set('name', 'Renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($endpoint->fresh()->events)->toBe(['order.paid', 'service.provisioned'])
        ->and($endpoint->fresh()->name)->toBe('Renamed');
});

it('sends a test message to a Discord webhook and reports it was delivered', function (): void {
    $discord = FakeDiscordWebhook::fake();
    $this->actingAs($this->createStaff());
    $endpoint = adminWebhook(['active' => false]);

    Livewire::test(Index::class)
        ->call('sendTest', $endpoint->id)
        ->assertHasNoErrors()
        ->assertSee(__('admin.webhooks.test_delivered', ['name' => 'Shop alerts']))
        ->assertSet('deliveryEndpoint', (string) $endpoint->id)
        ->assertSee(__('admin.webhooks.catalog.webhook_test'))
        ->assertSee(__('admin.webhooks.delivery_statuses.delivered'));

    expect($discord->accepted)->toHaveCount(1)
        ->and($discord->accepted[0]['embeds'][0]['title'])->toBe(__('admin.webhooks.catalog.webhook_test'))
        ->and($discord->accepted[0]['embeds'][0]['description'])->toBe(__('admin.webhooks.test_message'))
        ->and(AuditLog::query()->where('action', 'webhook.test_sent')->exists())->toBeTrue();
});

it('reports a failed test message with the HTTP status', function (): void {
    Http::fake(['https://example.com/*' => Http::response('nope', 404)]);
    $this->actingAs($this->createStaff());
    $endpoint = adminWebhook(['destination' => 'http', 'url' => 'https://example.com/hook']);

    Livewire::test(Index::class)
        ->call('sendTest', $endpoint->id)
        ->assertHasErrors(['delivery'])
        ->assertSee(__('admin.webhooks.test_failed', ['name' => 'Shop alerts', 'reason' => 'HTTP 404']));
});

it('reports a queued test message on a real queue', function (): void {
    Queue::fake();
    $this->actingAs($this->createStaff());
    $endpoint = adminWebhook();

    Livewire::test(Index::class)
        ->call('sendTest', $endpoint->id)
        ->assertSee(__('admin.webhooks.test_queued', ['name' => 'Shop alerts']));

    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->allowInactive);
});

it('shows the last delivery per webhook and filters the log by webhook and status', function (): void {
    $this->actingAs($this->createStaff());
    $first = adminWebhook(['name' => 'First hook']);
    $second = adminWebhook(['name' => 'Second hook']);
    foreach ([[$first, 'order.paid', 'delivered'], [$second, 'order.created', 'dead_letter'], [$second, 'ticket.created', 'retrying']] as [$endpoint, $type, $status]) {
        WebhookDelivery::query()->create([
            'delivery_id' => (string) Str::uuid(), 'webhook_endpoint_id' => $endpoint->id,
            'event_type' => $type, 'payload' => ['type' => $type, 'data' => []], 'status' => $status,
        ]);
    }

    $component = Livewire::test(Index::class)
        ->assertSee(__('admin.webhooks.last_delivery'))
        ->assertSee(__('admin.webhooks.delivery_statuses.dead_letter'))
        ->assertSee(__('admin.webhooks.catalog.ticket_created'));

    $component->set('deliveryEndpoint', (string) $first->id)
        ->assertSee(__('admin.webhooks.catalog.order_paid'))
        ->assertDontSee(__('admin.webhooks.catalog.ticket_created'));

    $component->set('deliveryEndpoint', '')
        ->set('deliveryStatus', 'dead_letter')
        ->assertSee(__('admin.webhooks.catalog.order_created'))
        ->assertDontSee(__('admin.webhooks.catalog.ticket_created'));

    $component->set('deliveryStatus', 'skipped')
        ->assertSee(__('common.no_matching_results'))
        ->assertSee(__('common.clear_filter'));
});

it('does not let a viewer send a test message', function (): void {
    $this->actingAs($this->createStaff(permissions: ['webhooks.view']));
    $endpoint = adminWebhook();

    Livewire::test(Index::class)
        ->assertDontSee(__('admin.webhooks.send_test'))
        ->call('sendTest', $endpoint->id)
        ->assertForbidden();

    expect(WebhookDelivery::query()->count())->toBe(0);
});
