<?php

declare(strict_types=1);

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Physical\Enums\ReturnRequestStatus;
use App\Agovena\Physical\Enums\ShipmentStatus;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\Models\Shipment;
use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPlanChange;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api lists and shows subscriptions', function () {
    $staff = $this->createStaff([], ['subscriptions.view']);
    $token = $staff->createToken('Read', ['subscriptions.view'])->plainTextToken;
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create();
    $active = Subscription::query()->create([
        'number' => 'SUB-API-1', 'customer_id' => $customer->id, 'customer_email' => $customer->email, 'customer_name' => $customer->name,
        'product_id' => $product->id, 'status' => SubscriptionStatus::Active, 'interval' => SubscriptionInterval::Month, 'interval_count' => 1,
        'price_amount' => 1000, 'currency' => 'EUR', 'quantity' => 1, 'provider_reference' => 'sub_secret_ref',
        'current_period_start' => now(), 'current_period_end' => now()->addMonth(), 'next_billing_at' => now()->addMonth(),
    ]);
    Subscription::query()->create([
        'number' => 'SUB-API-2', 'customer_email' => 'other@example.com', 'status' => SubscriptionStatus::Cancelled,
        'interval' => SubscriptionInterval::Year, 'interval_count' => 1, 'price_amount' => 9000, 'currency' => 'EUR', 'quantity' => 1,
    ]);

    $this->asToken($token)->getJson('/api/v1/admin/subscriptions?status=active&customer_id='.$customer->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'SUB-API-1');
    $this->asToken($token)->getJson('/api/v1/admin/subscriptions/'.$active->id)
        ->assertOk()
        ->assertJsonPath('data.interval', 'month')
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonMissing(['provider_reference' => 'sub_secret_ref']);
    $this->asToken($token)->getJson('/api/v1/admin/subscriptions?status=bogus')->assertUnprocessable();
});

test('management api lists returns and shipments', function () {
    $staff = $this->createStaff([], ['returns.view', 'shipping.view']);
    $token = $staff->createToken('Read', ['returns.view', 'shipping.view'])->plainTextToken;
    $order = Order::factory()->create();
    $return = ReturnRequest::query()->create([
        'order_id' => $order->id, 'customer_email' => 'returns@example.com', 'status' => ReturnRequestStatus::Requested,
        'reason' => 'Wrong size', 'staff_notes' => 'internal', 'requested_at' => now(),
    ]);
    $shipment = Shipment::query()->create([
        'order_id' => $order->id, 'status' => ShipmentStatus::Pending, 'shipping_amount' => 495, 'currency' => 'EUR',
        'tracking_number' => '3SABC123', 'carrier_name' => 'PostNL',
    ]);

    $this->asToken($token)->getJson('/api/v1/admin/returns?status=requested')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reason', 'Wrong size');
    $this->asToken($token)->getJson('/api/v1/admin/returns/'.$return->id)->assertOk()->assertJsonPath('data.order_id', $order->id);

    $this->asToken($token)->getJson('/api/v1/admin/shipments?order_id='.$order->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.tracking_number', '3SABC123');
    $this->asToken($token)->getJson('/api/v1/admin/shipments/'.$shipment->id)->assertOk()->assertJsonPath('data.carrier_name', 'PostNL');
});

test('management api lists plan changes, audit log entries and referrals', function () {
    $staff = $this->createStaff([], ['plan-changes.view', 'audit.view', 'referrals.view']);
    $token = $staff->createToken('Read', ['plan-changes.view', 'audit.view', 'referrals.view'])->plainTextToken;
    $from = Product::factory()->active()->create();
    $to = Product::factory()->active()->create();
    ProductPlanChange::query()->create(['from_product_id' => $from->id, 'to_product_id' => $to->id, 'change_type' => 'upgrade', 'is_active' => true, 'timing' => 'immediate', 'sort' => 1]);
    app(AuditLogger::class)->log('product.updated', $from, ['source' => 'test']);
    $referrer = Customer::factory()->create();
    $code = ReferralCode::query()->create(['customer_id' => $referrer->id, 'code' => 'FRIEND10', 'is_active' => true]);
    ReferralAttribution::query()->create(['order_id' => Order::factory()->create()->id, 'referral_code_id' => $code->id, 'referrer_customer_id' => $referrer->id, 'code_snapshot' => 'FRIEND10', 'status' => 'review']);

    $this->asToken($token)->getJson('/api/v1/admin/plan-changes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.from_product_id', $from->id)
        ->assertJsonPath('data.0.change_type', 'upgrade');

    $entry = $this->asToken($token)->getJson('/api/v1/admin/audit-logs?action=product.updated')
        ->assertOk()
        ->assertJsonPath('data.0.action', 'product.updated')
        ->json('data.0');
    $this->asToken($token)->getJson('/api/v1/admin/audit-logs/'.$entry['id'])->assertOk()->assertJsonPath('data.subject_id', $from->id);

    $this->asToken($token)->getJson('/api/v1/admin/referrals?status=review')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'FRIEND10');
    $this->asToken($token)->getJson('/api/v1/admin/referral-codes')
        ->assertOk()
        ->assertJsonPath('data.0.code', 'FRIEND10');
});
