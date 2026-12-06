<?php

declare(strict_types=1);

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management categories support crud with hierarchy and delete guards', function () {
    $staff = $this->createStaff([], ['categories.view', 'categories.create', 'categories.update', 'categories.delete']);
    $token = $staff->createToken('Catalog', ['*'])->plainTextToken;

    $parent = $this->asToken($token)->postJson('/api/v1/admin/categories', [
        'name' => 'Lighting',
        'description' => 'Lamps and bulbs',
    ])->assertCreated()
        ->assertJsonPath('data.slug', 'lighting')
        ->assertJsonPath('data.is_active', true)
        ->json('data');

    $child = $this->asToken($token)->postJson('/api/v1/admin/categories', [
        'name' => 'Desk lamps',
        'parent_id' => $parent['id'],
        'is_active' => false,
    ])->assertCreated()->json('data');

    // Only one level of nesting is supported by Core.
    $this->asToken($token)->postJson('/api/v1/admin/categories', [
        'name' => 'Too deep',
        'parent_id' => $child['id'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);

    $this->asToken($token)->postJson('/api/v1/admin/categories', ['name' => 'Lighting', 'slug' => 'lighting'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);

    $this->asToken($token)->getJson('/api/v1/admin/categories?is_active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Desk lamps');

    $this->asToken($token)->getJson('/api/v1/admin/categories?parent_id='.$parent['id'])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->asToken($token)->patchJson('/api/v1/admin/categories/'.$child['id'], ['name' => 'Table lamps', 'is_active' => true])
        ->assertOk()
        ->assertJsonPath('data.name', 'Table lamps')
        ->assertJsonPath('data.is_active', true);

    Product::factory()->active()->create(['category_id' => $child['id']]);
    $this->asToken($token)->deleteJson('/api/v1/admin/categories/'.$child['id'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error');

    $this->asToken($token)->deleteJson('/api/v1/admin/categories/'.$parent['id'])
        ->assertUnprocessable();

    Product::query()->where('category_id', $child['id'])->delete();
    $this->asToken($token)->deleteJson('/api/v1/admin/categories/'.$child['id'])->assertOk();
    $this->asToken($token)->deleteJson('/api/v1/admin/categories/'.$parent['id'])->assertOk();
    expect(Category::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'category.created')->count())->toBe(2);
});

test('management customers can be listed, searched, created and updated', function () {
    Notification::fake();
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('CRM', ['customers.view', 'customers.manage'])->plainTextToken;
    $existing = Customer::factory()->create(['name' => 'Existing Person', 'email' => 'existing@example.test']);

    $this->asToken($token)->getJson('/api/v1/admin/customers?q=existing')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'existing@example.test');

    $this->asToken($token)->getJson('/api/v1/admin/customers/'.$existing->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'Existing Person')
        ->assertJsonMissingPath('data.password');

    $this->asToken($token)->postJson('/api/v1/admin/customers', [
        'name' => 'Dup',
        'email' => 'existing@example.test',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

    $created = $this->asToken($token)->postJson('/api/v1/admin/customers', [
        'name' => 'New Buyer',
        'email' => 'New.Buyer@example.test',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'New Buyer')
        ->assertJsonPath('data.email', 'new.buyer@example.test')
        ->json('data');
    expect($created['email_verified_at'])->not->toBeNull()
        ->and(User::query()->where('email', 'new.buyer@example.test')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'customer.created')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/customers/'.$created['id'], ['name' => 'Renamed Buyer'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Buyer')
        ->assertJsonPath('data.email', 'new.buyer@example.test');

    $this->asToken($token)->patchJson('/api/v1/admin/customers/'.$created['id'], ['email' => 'existing@example.test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $readOnly = $this->createStaff(['email' => 'viewer@example.test'], ['customers.view']);
    $viewer = $readOnly->createToken('Viewer', ['*'])->plainTextToken;
    $this->asToken($viewer)->postJson('/api/v1/admin/customers', ['name' => 'x', 'email' => 'x@example.test'])
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');
});

test('management discounts support crud and refuse deleting redeemed codes', function () {
    $staff = $this->createStaff([], ['discounts.view', 'discounts.manage']);
    $token = $staff->createToken('Marketing', ['*'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/discounts', [
        'code' => 'bad',
        'type' => 'percent',
        'value' => 150,
    ])->assertUnprocessable()->assertJsonValidationErrors(['value']);

    $percent = $this->asToken($token)->postJson('/api/v1/admin/discounts', [
        'code' => 'spring10',
        'type' => 'percent',
        'value' => 10,
    ])->assertCreated()
        ->assertJsonPath('data.code', 'SPRING10')
        ->assertJsonPath('data.currency', null)
        ->assertJsonPath('data.is_active', true)
        ->json('data');

    $fixed = $this->asToken($token)->postJson('/api/v1/admin/discounts', [
        'code' => 'FIVE',
        'type' => 'fixed',
        'value' => 500,
        'currency' => 'eur',
        'max_uses' => 10,
        'is_active' => false,
    ])->assertCreated()
        ->assertJsonPath('data.currency', 'EUR')
        ->json('data');

    $this->asToken($token)->getJson('/api/v1/admin/discounts?is_active=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $percent['id']);

    $this->asToken($token)->patchJson('/api/v1/admin/discounts/'.$fixed['id'], ['value' => 750, 'is_active' => true])
        ->assertOk()
        ->assertJsonPath('data.value', 750)
        ->assertJsonPath('data.is_active', true);

    $buyer = Customer::factory()->create();
    DiscountCode::query()->findOrFail($fixed['id'])->redemptions()->create([
        'customer_id' => $buyer->id,
        'order_id' => Order::factory()->create(['customer_id' => $buyer->id])->id,
        'code' => 'FIVE',
        'amount' => 750,
    ]);
    $this->asToken($token)->deleteJson('/api/v1/admin/discounts/'.$fixed['id'])
        ->assertUnprocessable();

    $this->asToken($token)->deleteJson('/api/v1/admin/discounts/'.$percent['id'])->assertOk();
    expect(DiscountCode::query()->count())->toBe(1);
});

test('management support tickets can be listed, read with internal notes, replied to and updated', function () {
    Notification::fake();
    $staff = $this->createStaff([], ['tickets.view', 'tickets.manage']);
    $token = $staff->createToken('Helpdesk', ['tickets.view', 'tickets.manage'])->plainTextToken;
    $customer = Customer::factory()->create();
    $ticket = Ticket::query()->create([
        'number' => 'TKT-API-1',
        'customer_id' => $customer->id,
        'subject' => 'Where is my order',
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::High,
        'last_reply_at' => now(),
    ]);
    Ticket::query()->create([
        'number' => 'TKT-API-2',
        'customer_id' => $customer->id,
        'subject' => 'Closed one',
        'status' => TicketStatus::Closed,
        'priority' => TicketPriority::Low,
        'last_reply_at' => now()->subDay(),
    ]);

    $this->asToken($token)->getJson('/api/v1/admin/support-tickets?status=open')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'TKT-API-1');

    $this->asToken($token)->getJson('/api/v1/admin/support-tickets?unassigned=1')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->asToken($token)->postJson('/api/v1/admin/support-tickets/'.$ticket->id.'/messages', ['body' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body']);

    $this->asToken($token)->postJson('/api/v1/admin/support-tickets/'.$ticket->id.'/messages', ['body' => 'Internal note', 'is_internal' => true])
        ->assertCreated()
        ->assertJsonPath('data.messages.0.is_internal', true);

    $this->asToken($token)->postJson('/api/v1/admin/support-tickets/'.$ticket->id.'/messages', ['body' => 'Shipped today'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'answered')
        ->assertJsonCount(2, 'data.messages');
    expect(AuditLog::query()->where('action', 'ticket.replied')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/support-tickets/'.$ticket->id, [
        'status' => 'closed',
        'assigned_staff_user_id' => $staff->id,
    ])->assertOk()
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.assigned_staff_user_id', $staff->id);

    $this->asToken($token)->getJson('/api/v1/admin/support-tickets?assigned_staff_user_id='.$staff->id)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // The customer-facing ticket detail never exposes internal notes.
    $customerToken = $customer->user->createToken('Customer', ['tickets.read'])->plainTextToken;
    $this->asToken($customerToken)->getJson('/api/v1/support-tickets/'.$ticket->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.messages')
        ->assertJsonPath('data.messages.0.body', 'Shipped today');
});

test('management webhooks support crud with event catalog and url validation', function () {
    $staff = $this->createStaff([], ['webhooks.view', 'webhooks.manage']);
    $token = $staff->createToken('Integrations', ['*'])->plainTextToken;

    $events = $this->asToken($token)->getJson('/api/v1/admin/webhooks/events')->assertOk()->json('data');
    expect($events)->toContain('order.paid');

    $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'ERP',
        'url' => 'http://insecure.example.test/hook',
        'secret' => 'whsec_test',
        'events' => ['order.paid'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['url']);

    $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'ERP',
        'url' => 'https://example.com/hook',
        'secret' => 'whsec_test',
        'events' => ['not.an.event'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['events.0']);

    $endpoint = $this->asToken($token)->postJson('/api/v1/admin/webhooks', [
        'name' => 'ERP',
        'url' => 'https://example.com/hook',
        'secret' => 'whsec_test',
        'events' => ['order.paid', 'order.created'],
    ])->assertCreated()
        ->assertJsonPath('data.active', true)
        ->assertJsonMissingPath('data.secret')
        ->json('data');

    $this->asToken($token)->patchJson('/api/v1/admin/webhooks/'.$endpoint['id'], ['active' => false, 'events' => ['order.paid']])
        ->assertOk()
        ->assertJsonPath('data.active', false)
        ->assertJsonPath('data.events', ['order.paid']);
    expect(WebhookEndpoint::query()->findOrFail($endpoint['id'])->secret)->toBe('whsec_test');

    $this->asToken($token)->getJson('/api/v1/admin/webhooks?active=0')->assertOk()->assertJsonCount(1, 'data');

    $this->asToken($token)->deleteJson('/api/v1/admin/webhooks/'.$endpoint['id'])->assertOk();
    expect(WebhookEndpoint::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'webhook.endpoint_deleted')->exists())->toBeTrue();
});

test('management settings expose store information without secrets', function () {
    $staff = $this->createStaff([], ['settings.view']);
    $token = $staff->createToken('Reporting', ['settings.view'])->plainTextToken;

    $response = $this->asToken($token)->getJson('/api/v1/admin/settings/store')->assertOk();
    $data = $response->json('data');

    expect($data)->toHaveKeys(['general', 'store'])
        ->and($data['general'])->toHaveKey('site_name');
    expect(json_encode($data))->not->toContain('encrypted:');
});
