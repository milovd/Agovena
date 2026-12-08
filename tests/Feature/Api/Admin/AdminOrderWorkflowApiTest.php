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
use App\Models\Refund;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function workflowOrder(Customer $customer, int $amount = 2500): Order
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
    Payment::factory()->create(['order_id' => $order->id, 'amount' => $amount, 'status' => PaymentStatus::Pending]);

    return $order->fresh();
}

function workflowBilling(): array
{
    return ['name' => 'Ada Lovelace', 'line1' => 'Keizersgracht 1', 'city' => 'Amsterdam', 'postal_code' => '1015 AA', 'country' => 'NL'];
}

function workflowStandaloneInvoice(Customer $customer, string $number, int $amount = 2500): Invoice
{
    return Invoice::query()->create([
        'number' => $number,
        'status' => InvoiceStatus::Issued,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => $amount,
        'tax_amount' => 0,
        'total_amount' => $amount,
        'currency' => 'EUR',
    ]);
}

test('management api creates an order for a customer through the checkout domain and replays idempotently', function () {
    $staff = $this->createStaff([], ['orders.create']);
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 1500]);
    $token = $staff->createToken('Orders', ['orders.create'])->plainTextToken;
    $payload = [
        'customer_id' => $customer->id,
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
        'billing' => workflowBilling(),
        'idempotency_key' => 'erp-order-1001',
    ];

    $created = $this->asToken($token)->postJson('/api/v1/admin/orders', $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.customer.id', $customer->id)
        ->assertJsonPath('data.customer.email', $customer->email)
        ->assertJsonPath('data.items.0.product_id', $product->id)
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.subtotal_amount', 3000)
        ->assertJsonPath('data.billing.city', 'Amsterdam')
        ->assertJsonPath('data.payment.status', 'pending')
        ->json('data');

    $this->asToken($token)->postJson('/api/v1/admin/orders', $payload)
        ->assertOk()
        ->assertJsonPath('data.id', $created['id']);
    expect(Order::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'order.created_by_staff')->where('subject_id', $created['id'])->exists())->toBeTrue();

    $draft = Product::factory()->create(['status' => 'draft', 'price_amount' => 900]);
    $this->asToken($token)->postJson('/api/v1/admin/orders', [
        'customer_id' => $customer->id,
        'items' => [['product_id' => $draft->id, 'quantity' => 1]],
        'billing' => workflowBilling(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0']);

    $this->asToken($token)->postJson('/api/v1/admin/orders', ['items' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_id', 'items', 'billing']);
    expect(Order::query()->count())->toBe(1);
});

test('management api edits order details and lines through SaveOrderChanges', function () {
    $staff = $this->createStaff([], ['orders.view', 'orders.update']);
    $customer = Customer::factory()->create();
    $order = workflowOrder($customer);
    $item = $order->items->first();
    $extra = Product::factory()->active()->create(['price_amount' => 700]);
    $token = $staff->createToken('Edit', ['orders.update'])->plainTextToken;

    $this->asToken($token)->patchJson('/api/v1/admin/orders/'.$order->id, [
        'customer_name' => 'Ada Updated',
        'billing' => workflowBilling(),
        'shipping_same_as_billing' => true,
        'lines' => [
            ['id' => $item->id, 'product_id' => $item->product_id, 'quantity' => 2, 'unit_amount' => 2500],
            ['product_id' => $extra->id, 'quantity' => 1, 'unit_amount' => 650],
        ],
    ])->assertOk()
        ->assertJsonPath('data.customer.name', 'Ada Updated')
        ->assertJsonPath('data.shipping.city', 'Amsterdam')
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.subtotal_amount', 5650);

    expect($order->fresh()->customer_email)->toBe($customer->email)
        ->and(AuditLog::query()->where('action', 'order.updated')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/orders/'.$order->id, [
        'customer_email' => 'not-an-email',
        'lines' => [['product_id' => $extra->id, 'quantity' => 0, 'unit_amount' => -1]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['customer_email', 'lines.0.quantity', 'lines.0.unit_amount']);

    $order->payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
    $order->update(['status' => OrderStatus::Paid]);
    $this->asToken($token)->patchJson('/api/v1/admin/orders/'.$order->id, [
        'lines' => [['id' => $item->id, 'product_id' => $item->product_id, 'quantity' => 5, 'unit_amount' => 2500]],
    ])->assertUnprocessable()->assertJsonPath('code', 'validation_error');
});

test('management api changes the order customer through ChangeOrderCustomer', function () {
    $staff = $this->createStaff([], ['orders.update']);
    $alice = Customer::factory()->create();
    $bob = Customer::factory()->create();
    $order = workflowOrder($alice);
    $token = $staff->createToken('Edit', ['orders.update'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/customer', ['customer_id' => $bob->id])
        ->assertOk()
        ->assertJsonPath('data.customer.id', $bob->id)
        ->assertJsonPath('data.customer.email', $bob->email);
    expect(AuditLog::query()->where('action', 'order.customer_changed')->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/customer', ['customer_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customer_id']);
});

test('management api issues and reissues the order invoice', function () {
    $staff = $this->createStaff([], ['invoices.manage']);
    $customer = Customer::factory()->create();
    $order = workflowOrder($customer);
    $token = $staff->createToken('Billing', ['invoices.manage'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoice/reissue', ['reason' => 'Nothing to replace'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_error');

    $first = $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoice')
        ->assertCreated()
        ->assertJsonPath('data.status', 'issued')
        ->assertJsonPath('data.order.id', $order->id)
        ->json('data');

    // Issuing again is idempotent and returns the existing invoice.
    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoice')
        ->assertOk()
        ->assertJsonPath('data.id', $first['id']);

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoice/reissue', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $replacement = $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoice/reissue', ['reason' => 'Corrected billing address'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'issued')
        ->json('data');
    expect($replacement['id'])->not->toBe($first['id'])
        ->and(Invoice::query()->find($first['id'])->status)->toBe(InvoiceStatus::Void)
        ->and(AuditLog::query()->where('action', 'invoice.reissued')->exists())->toBeTrue();
});

test('management api records a refund on a paid order through RecordRefund', function () {
    $staff = $this->createStaff([], ['payments.record', 'payments.refund']);
    $customer = Customer::factory()->create();
    $order = workflowOrder($customer, 4000);
    $token = $staff->createToken('Refunds', ['payments.record', 'payments.refund'])->plainTextToken;

    // An unpaid order has nothing to refund.
    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/refunds', ['amount' => 1000, 'reason' => 'Damaged'])
        ->assertUnprocessable();

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/payments', ['reference' => 'BANK-7'])->assertOk();

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/refunds', ['amount' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount', 'reason']);

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/refunds', ['amount' => 1500, 'reason' => 'Damaged on arrival'])
        ->assertCreated()
        ->assertJsonPath('data.amount', 1500)
        ->assertJsonPath('data.currency', $order->currency)
        ->assertJsonPath('data.order_id', $order->id)
        ->assertJsonPath('data.reason', 'Damaged on arrival');

    expect((int) Refund::query()->where('order_id', $order->id)->sum('amount'))->toBe(1500)
        ->and(AuditLog::query()->where('action', 'like', 'refund.%')->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/refunds', ['amount' => 999999, 'reason' => 'Too much'])
        ->assertUnprocessable();
});

test('management api links and unlinks a standalone invoice on an unpaid order', function () {
    $staff = $this->createStaff([], ['invoices.manage']);
    $customer = Customer::factory()->create();
    $order = workflowOrder($customer);
    $invoice = workflowStandaloneInvoice($customer, 'INV-LINK-1');
    $other = workflowStandaloneInvoice(Customer::factory()->create(), 'INV-LINK-2');
    $token = $staff->createToken('Billing', ['invoices.manage'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoices', ['invoice_id' => $other->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['invoice']);

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/invoices', ['invoice_id' => $invoice->id])
        ->assertOk()
        ->assertJsonPath('data.invoices.0.id', $invoice->id);
    expect($invoice->fresh()->order_id)->toBe($order->id);

    $this->asToken($token)->deleteJson('/api/v1/admin/orders/'.$order->id.'/invoices/'.$other->id)->assertNotFound();

    $this->asToken($token)->deleteJson('/api/v1/admin/orders/'.$order->id.'/invoices/'.$invoice->id)
        ->assertOk()
        ->assertJsonCount(0, 'data.invoices');
    expect($invoice->fresh()->order_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'invoice.linked_to_order')->exists())->toBeTrue();
});
