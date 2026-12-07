<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Cart\CartService;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Invoices\VoidInvoice;
use App\Agovena\Orders\ReissueOrderInvoice;
use App\Agovena\Payments\Gateways\ManualPaymentGateway;
use App\Agovena\Payments\HandlePaymentWebhook;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Payments\RecordManualPayment;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Admin\Orders\Show;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;
use Tests\Support\FakeWebhookGateway;

uses(CreatesStaff::class, ApiTokenRequests::class);

/**
 * A pending order whose first invoice was replaced: one void invoice and one open replacement.
 *
 * @return array{0: Order, 1: Invoice, 2: Invoice}
 */
function reissuedPendingOrder(User $staff): array
{
    if (! app(PaymentGatewayRegistry::class)->has('manual')) {
        app(PaymentGatewayRegistry::class)->register(app(ManualPaymentGateway::class));
    }

    $product = Product::factory()->active()->create(['price_amount' => 2500]);
    $cart = app(CartService::class);
    $cart->clear();
    $cart->add($product->id, 1);

    $order = app(PlaceOrder::class)->handle([
        'customer_name' => 'Reissue Buyer',
        'customer_email' => 'reissue-'.Str::lower(Str::random(6)).'@example.test',
        'payment_method' => 'manual',
        'idempotency_key' => (string) Str::uuid(),
    ]);

    $original = app(IssueInvoiceFromOrder::class)->handle($order);
    $replacement = app(ReissueOrderInvoice::class)->handle($order, $staff, 'Corrected billing address');

    expect($original->fresh()->status)->toBe(InvoiceStatus::Void)
        ->and($replacement?->status)->toBe(InvoiceStatus::Issued);

    return [$order->fresh(['invoices', 'payment']), $original, $replacement];
}

test('admin records a manual payment on an order whose invoice was reissued', function () {
    $staff = $this->createStaff();
    [$order, $original, $replacement] = reissuedPendingOrder($staff);

    expect($order->isAwaitingPayment())->toBeTrue();

    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);

    Livewire::actingAs($staff)
        ->test(Show::class, ['order' => $order])
        ->call('startRecordPayment')
        ->set('reference', 'BANK-REISSUE')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($replacement->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($original->fresh()->status)->toBe(InvoiceStatus::Void)
        ->and(Invoice::query()->where('order_id', $order->id)->count())->toBe(2);
});

test('management api records a payment on an order whose invoice was reissued', function () {
    $staff = $this->createStaff([], ['payments.record', 'invoices.manage']);
    [$order, , $replacement] = reissuedPendingOrder($staff);
    $token = $staff->createToken('Payments', ['payments.record'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/orders/'.$order->id.'/payments', ['reference' => 'BANK-API'])
        ->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($replacement->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('provider paid webhook settles an order whose invoice was reissued', function () {
    app(PaymentGatewayRegistry::class)->register(new FakeWebhookGateway);
    $staff = $this->createStaff();
    [$order, , $replacement] = reissuedPendingOrder($staff);
    PaymentAttempt::query()->create([
        'payment_id' => $order->payment->id,
        'order_id' => $order->id,
        'gateway_id' => 'fake-webhook',
        'status' => PaymentAttemptStatus::Processing,
        'external_id' => 'ext-reissued-1',
        'amount' => $order->payment->amount,
        'currency' => $order->payment->currency,
        'initiated_at' => now(),
    ]);

    $request = Request::create('/webhooks/payments/fake-webhook', 'POST', [
        'event_id' => 'evt-reissued-paid',
        'payment_id' => 'ext-reissued-1',
        'status' => 'paid',
    ], server: ['HTTP_X_WEBHOOK_SECRET' => 'test-secret']);

    app(HandlePaymentWebhook::class)->handle('fake-webhook', $request);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($replacement->fresh()->status)->toBe(InvoiceStatus::Paid);
});

test('voiding the replacement invoice cancels the order instead of leaving it payable', function () {
    $staff = $this->createStaff();
    [$order, , $replacement] = reissuedPendingOrder($staff);

    app(VoidInvoice::class)->handle($replacement, $staff);

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(fn () => app(RecordManualPayment::class)->handle($order->fresh(), $staff))
        ->toThrow(ValidationException::class);
});

test('an order whose only invoices are void still cannot be paid', function () {
    $staff = $this->createStaff();
    [$order] = reissuedPendingOrder($staff);

    // Voided outside the cancel flow (import rollback, provider race): nothing is left to pay.
    $order->invoices()->update(['status' => InvoiceStatus::Void]);

    expect($order->fresh(['invoices', 'payment'])->isAwaitingPayment())->toBeFalse()
        ->and(fn () => app(RecordManualPayment::class)->handle($order->fresh(), $staff))
        ->toThrow(ValidationException::class);

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});
