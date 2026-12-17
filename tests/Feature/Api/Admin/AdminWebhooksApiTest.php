<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Str;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeDiscordWebhook;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('the events endpoint keeps the name list and adds documented schemas and groups', function () {
    $staff = $this->createStaff([], ['webhooks.view']);
    $token = $staff->createToken('Webhooks', ['*'])->plainTextToken;

    $response = $this->asToken($token)->getJson('/api/v1/admin/webhooks/events')->assertOk();

    expect($response->json('data'))->toContain('order.paid', 'invoice.overdue', 'ticket.created', 'product.low_stock')
        ->not->toContain('webhook.test')
        ->and(collect($response->json('groups'))->pluck('key')->all())->toContain('orders', 'support', 'operations');

    $orderPaid = collect($response->json('definitions'))->firstWhere('name', 'order.paid');
    expect($orderPaid)->toMatchArray(['version' => 1, 'group' => 'orders', 'source' => 'core', 'subscribable' => true])
        ->and(collect($orderPaid['fields'])->firstWhere('name', 'customer_email'))->toMatchArray(['type' => 'email', 'personal' => true])
        ->and(collect($orderPaid['fields'])->firstWhere('name', 'total'))->toMatchArray(['type' => 'money', 'currency_field' => 'currency']);
    expect(collect($response->json('definitions'))->firstWhere('name', 'webhook.test'))->toMatchArray(['subscribable' => false]);
});

test('a Discord webhook can be created without a secret, with all events and customer details', function () {
    $staff = $this->createStaff([], ['webhooks.view', 'webhooks.manage']);
    $token = $staff->createToken('Webhooks', ['*'])->plainTextToken;

    $created = $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'Discord',
        'destination' => 'discord',
        'url' => 'https://discord.com/api/webhooks/123456/abcDEF',
        'events' => ['*'],
        'include_personal_data' => true,
    ])->assertCreated()
        ->assertJsonPath('data.events', ['*'])
        ->assertJsonPath('data.include_personal_data', true)
        ->assertJsonMissingPath('data.secret')
        ->json('data');

    expect(WebhookEndpoint::query()->findOrFail($created['id'])->secret)->toHaveLength(48);

    $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'Not Discord',
        'destination' => 'discord',
        'url' => 'https://example.com/api/webhooks/1/abc',
        'events' => ['order.paid'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['url']);

    $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'Generic without secret',
        'url' => 'https://example.com/hook',
        'events' => ['order.paid'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['secret']);

    $this->asToken($token)->patchJson('/api/v1/admin/webhooks/'.$created['id'], ['include_personal_data' => false, 'events' => ['order.paid', '*']])
        ->assertOk()
        ->assertJsonPath('data.include_personal_data', false)
        ->assertJsonPath('data.events', ['*']);

    $this->asToken($token)->patchJson('/api/v1/admin/webhooks/'.$created['id'], ['events' => ['order.paid', 'no.such_event']])
        ->assertUnprocessable()->assertJsonValidationErrors(['events.1']);
});

test('the test endpoint sends a test message and the deliveries endpoint lists it', function () {
    $discord = FakeDiscordWebhook::fake();
    $staff = $this->createStaff([], ['webhooks.view', 'webhooks.manage']);
    $token = $staff->createToken('Webhooks', ['*'])->plainTextToken;
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Discord', 'destination' => 'discord', 'url' => FakeDiscordWebhook::URL,
        'secret' => 's', 'events' => ['order.paid'], 'active' => false,
    ]);
    WebhookDelivery::query()->create([
        'delivery_id' => (string) Str::uuid(), 'webhook_endpoint_id' => $endpoint->id,
        'event_type' => 'order.paid', 'payload' => ['type' => 'order.paid', 'version' => 1, 'data' => ['customer_email' => 'x@example.com']],
        'status' => 'dead_letter', 'response_status' => 500, 'failure_code' => 'http_500', 'attempt_count' => 5,
    ]);

    $this->asToken($token)->postJson('/api/v1/admin/webhooks/'.$endpoint->id.'/test')
        ->assertStatus(202)
        ->assertJsonPath('data.event', 'webhook.test')
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.response_status', 204);
    expect($discord->accepted)->toHaveCount(1)
        ->and(AuditLog::query()->where('action', 'webhook.test_sent')->exists())->toBeTrue();

    $list = $this->asToken($token)->getJson('/api/v1/admin/webhooks/'.$endpoint->id.'/deliveries')->assertOk();
    expect($list->json('data.0.event'))->toBe('webhook.test')
        ->and($list->json('data.1'))->toMatchArray(['event' => 'order.paid', 'status' => 'dead_letter', 'response_status' => 500, 'event_version' => 1])
        ->and($list->json('data.1'))->not->toHaveKey('payload')
        ->and($list->getContent())->not->toContain('x@example.com');

    $this->asToken($token)->getJson('/api/v1/admin/webhooks/'.$endpoint->id.'/deliveries?status=dead_letter')
        ->assertOk()->assertJsonCount(1, 'data');
    $this->asToken($token)->getJson('/api/v1/admin/webhooks/'.$endpoint->id)
        ->assertOk()->assertJsonPath('data.last_delivery.event', 'webhook.test');
});

test('a viewer token cannot send test messages', function () {
    $staff = $this->createStaff([], ['webhooks.view']);
    $token = $staff->createToken('Webhooks', ['*'])->plainTextToken;
    $endpoint = WebhookEndpoint::query()->create([
        'name' => 'Ops', 'url' => 'https://example.com/hook', 'secret' => 's', 'events' => ['order.paid'], 'active' => true,
    ]);

    $this->asToken($token)->postJson('/api/v1/admin/webhooks/'.$endpoint->id.'/test')->assertForbidden();
    $this->asToken($token)->getJson('/api/v1/admin/webhooks/'.$endpoint->id.'/deliveries')->assertOk();
    expect(WebhookDelivery::query()->count())->toBe(0);
});
