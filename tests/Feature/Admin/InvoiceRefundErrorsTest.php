<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Admin\Invoices\Show;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function refundableInvoice(): Invoice
{
    $order = Order::factory()->create(['currency' => 'EUR', 'total_amount' => 5000, 'subtotal_amount' => 5000]);
    Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => 5000,
        'currency' => 'EUR',
        'method' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);

    return Invoice::query()->create([
        'number' => 'INV-REFUND-'.random_int(10000, 99999),
        'order_id' => $order->id,
        'status' => InvoiceStatus::Paid,
        'customer_name' => 'Ada Customer',
        'customer_email' => 'ada@example.test',
        'billing_name' => 'Ada Customer',
        'merchant_name' => 'Agovena Store',
        'issued_at' => now()->toDateString(),
        'paid_at' => now(),
        'subtotal_amount' => 5000,
        'total_amount' => 5000,
        'currency' => 'EUR',
    ]);
}

test('a refund the action refuses is explained in the refund dialog instead of failing silently', function (): void {
    $staff = $this->createStaff();
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->getAuthIdentifier(),
    ]);
    $invoice = refundableInvoice();

    $component = Livewire::actingAs($staff)->test(Show::class, ['invoice' => $invoice])
        ->call('startRefund');

    $component->set('refundAmount', '999999.00')->set('refundReason', 'Too much')
        ->call('recordRefund')
        ->assertHasErrors(['refundAmount']);

    $component->set('refundAmount', '10.00')->set('refundReason', '   ')
        ->call('recordRefund')
        ->assertHasErrors(['refundReason']);

    expect(Refund::query()->count())->toBe(0);

    $component->set('refundAmount', '10.00')->set('refundReason', 'Returned')
        ->call('recordRefund')
        ->assertHasNoErrors();

    expect(Refund::query()->count())->toBe(1);
});

test('the refund dialog shows the reason error next to the reason field', function (): void {
    $staff = $this->createStaff();
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->getAuthIdentifier(),
    ]);

    Livewire::actingAs($staff)->test(Show::class, ['invoice' => refundableInvoice()])
        ->call('startRefund')
        ->set('refundAmount', '10.00')
        ->set('refundReason', '')
        ->call('recordRefund')
        ->assertSee(__('admin.refunds.reason_required'));
});
