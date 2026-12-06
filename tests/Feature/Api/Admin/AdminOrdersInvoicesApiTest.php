<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function makeManagedOrder(Customer $customer, int $amount = 2500): Order
{
    $product = Product::factory()->active()->create(['price_amount' => $amount]);
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'subtotal_amount' => $amount,
        'total_amount' => $amount,
    ]);
    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_amount' => $amount,
        'line_total_amount' => $amount,
    ]);
    Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => $amount,
        'status' => PaymentStatus::Pending,
    ]);

    return $order->fresh();
}

test('management order list filters by status and customer and shows full detail', function () {
    $staff = $this->createStaff([], ['orders.view']);
    $alice = Customer::factory()->create();
    $bob = Customer::factory()->create();
    $aliceOrder = makeManagedOrder($alice);
    $bobOrder = makeManagedOrder($bob);
    $bobOrder->update(['status' => OrderStatus::Cancelled]);
    $token = $staff->createToken('Orders', ['orders.view'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'links', 'meta']);

    $this->asToken($token)->getJson('/api/v1/admin/orders?status=cancelled')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', $bobOrder->number);

    $this->asToken($token)->getJson('/api/v1/admin/orders?customer_id='.$alice->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $aliceOrder->id);

    $this->asToken($token)->getJson('/api/v1/admin/orders?q='.urlencode($alice->email))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->asToken($token)->getJson('/api/v1/admin/orders/'.$aliceOrder->id)
        ->assertOk()
        ->assertJsonPath('data.number', $aliceOrder->number)
        ->assertJsonPath('data.list_status', 'awaiting_payment')
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.items.0.product_id', $aliceOrder->items->first()->product_id)
        ->assertJsonMissing(['storefront_token']);

    $this->asToken($token)->getJson('/api/v1/admin/orders?status=bogus')->assertUnprocessable();
    $this->asToken($token)->getJson('/api/v1/admin/orders/999999')->assertNotFound();
});

test('management api records a manual payment and cancels an unpaid order through the domain actions', function () {
    $staff = $this->createStaff([], ['orders.view', 'payments.record', 'orders.cancel']);
    $customer = Customer::factory()->create();
    $paidOrder = makeManagedOrder($customer);
    $cancelOrder = makeManagedOrder($customer);
    $token = $staff->createToken('Ops', ['orders.view', 'payments.record', 'orders.cancel'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$paidOrder->id.'/payments', ['reference' => 'BANK-42'])
        ->assertOk()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.payment.status', 'paid')
        ->assertJsonPath('data.payment.reference', 'BANK-42');
    expect($paidOrder->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Invoice::query()->where('order_id', $paidOrder->id)->exists())->toBeTrue();

    // A paid order cannot be cancelled through the unpaid-order action.
    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$paidOrder->id.'/cancel')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error');

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$cancelOrder->id.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
    expect($cancelOrder->fresh()->status)->toBe(OrderStatus::Cancelled);

    // orders.delete is neither on the token nor held by this staff user; the scope check reports first.
    $this->asToken($token)->deleteJson('/api/v1/admin/orders/'.$cancelOrder->id)
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope');
    $wildcard = $staff->createToken('Wildcard', ['*'])->plainTextToken;
    $this->asToken($wildcard)->deleteJson('/api/v1/admin/orders/'.$cancelOrder->id)
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');
    expect(Order::query()->whereKey($cancelOrder->id)->exists())->toBeTrue();
});

test('management order writes are rejected when the token lacks the write ability', function () {
    $staff = $this->createStaff([], ['orders.view', 'payments.record']);
    $customer = Customer::factory()->create();
    $order = makeManagedOrder($customer);
    $token = $staff->createToken('Read', ['orders.view'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/payments')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope')
        ->assertJsonPath('errors.required_ability.0', 'payments.record');
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

test('management invoice list, detail, pdf and void go through the invoice domain', function () {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.void']);
    $customer = Customer::factory()->create();
    $issued = Invoice::query()->create([
        'number' => 'INV-API-1',
        'status' => InvoiceStatus::Issued,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 1000,
        'tax_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'EUR',
    ]);
    $paid = Invoice::query()->create([
        'number' => 'INV-API-2',
        'status' => InvoiceStatus::Paid,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'paid_at' => now(),
        'subtotal_amount' => 2000,
        'tax_amount' => 0,
        'total_amount' => 2000,
        'currency' => 'EUR',
    ]);
    $token = $staff->createToken('Billing', ['invoices.view', 'invoices.void'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/invoices?status=paid')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'INV-API-2');

    $this->asToken($token)->getJson('/api/v1/admin/invoices?q=INV-API')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $detail = $this->asToken($token)->getJson('/api/v1/admin/invoices/'.$issued->id)
        ->assertOk()
        ->assertJsonPath('data.number', 'INV-API-1')
        ->assertJsonPath('data.can_void', true)
        ->json('data');
    expect($detail['pdf_url'])->toContain('/api/v1/admin/invoices/'.$issued->id.'/pdf');

    $pdf = $this->asToken($token)->get('/api/v1/admin/invoices/'.$issued->id.'/pdf');
    $pdf->assertOk();
    expect((string) $pdf->headers->get('content-type'))->toContain('application/pdf');

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$paid->id.'/void')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error');

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$issued->id.'/void')
        ->assertOk()
        ->assertJsonPath('data.status', 'void');
    expect($issued->fresh()->status)->toBe(InvoiceStatus::Void)
        ->and(AuditLog::query()->where('action', 'like', 'invoice.%')->exists())->toBeTrue();

    // invoices.delete is not granted to this staff user (wildcard token, so only the permission is missing).
    $wildcard = $staff->createToken('Wildcard', ['*'])->plainTextToken;
    $this->asToken($wildcard)->deleteJson('/api/v1/admin/invoices/'.$issued->id)
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_permission');

    $this->asToken($token)->getJson('/api/v1/admin/credit-notes')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
