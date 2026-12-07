<?php

declare(strict_types=1);

use App\Agovena\Payments\RecordManualPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function billingPaidInvoice(User $staff, int $quantity = 2, int $unit = 1500): Invoice
{
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => $unit]);
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'subtotal_amount' => $quantity * $unit,
        'total_amount' => $quantity * $unit,
    ]);
    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'unit_amount' => $unit,
        'line_total_amount' => $quantity * $unit,
    ]);
    Payment::factory()->create(['order_id' => $order->id, 'amount' => $quantity * $unit, 'status' => PaymentStatus::Pending]);
    app(RecordManualPayment::class)->handle($order->fresh(), $staff, 'BANK-DOC');

    return Invoice::query()->where('order_id', $order->id)->with('items')->firstOrFail();
}

test('management api issues full and partial credit notes through IssueCreditNote', function () {
    $staff = $this->createStaff([], ['payments.record', 'invoices.view', 'invoices.credit']);
    $invoice = billingPaidInvoice($staff);
    $item = $invoice->creditableItems()->first();
    $token = $staff->createToken('Credit', ['invoices.credit'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/credit-notes', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/credit-notes', [
        'reason' => 'One lamp returned',
        'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
    ])->assertCreated()
        ->assertJsonPath('data.invoice_id', $invoice->id)
        ->assertJsonPath('data.reason', 'One lamp returned')
        ->assertJsonPath('data.items.0.quantity', 1);

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/credit-notes', ['reason' => 'Rest of the order'])
        ->assertCreated();
    expect(CreditNote::query()->where('invoice_id', $invoice->id)->count())->toBe(2)
        ->and($invoice->fresh()->remainingCreditable())->toBe(0)
        ->and(AuditLog::query()->where('action', 'credit_note.issued')->count())->toBe(2);

    // Fully credited: nothing left to credit.
    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/credit-notes', ['reason' => 'Again'])
        ->assertUnprocessable();
});

test('management api issues debit notes and lists them with pdf', function () {
    $staff = $this->createStaff([], ['payments.record', 'invoices.view', 'invoices.debit']);
    $invoice = billingPaidInvoice($staff);
    $token = $staff->createToken('Debit', ['invoices.view', 'invoices.debit'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/debit-notes', [
        'reason' => 'Late fee',
        'lines' => [['label' => 'Late fee', 'quantity' => 0, 'unit_amount' => 0]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.quantity', 'lines.0.unit_amount']);

    $note = $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$invoice->id.'/debit-notes', [
        'reason' => 'Late payment fee',
        'lines' => [['label' => 'Late fee', 'quantity' => 1, 'unit_amount' => 1250]],
    ])->assertCreated()
        ->assertJsonPath('data.invoice_id', $invoice->id)
        ->assertJsonPath('data.items.0.label', 'Late fee')
        ->assertJsonPath('data.items.0.unit_amount', 1250)
        ->json('data');
    expect(DebitNote::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'debit_note.issued')->exists())->toBeTrue();

    $this->asToken($token)->getJson('/api/v1/admin/debit-notes?invoice_id='.$invoice->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', $note['number']);
    $this->asToken($token)->getJson('/api/v1/admin/debit-notes/'.$note['id'])
        ->assertOk()
        ->assertJsonPath('data.reason', 'Late payment fee');
    $pdf = $this->asToken($token)->get('/api/v1/admin/debit-notes/'.$note['id'].'/pdf');
    $pdf->assertOk();
    expect((string) $pdf->headers->get('content-type'))->toContain('application/pdf');

    $unpaid = Invoice::query()->create([
        'number' => 'INV-UNPAID-DEBIT',
        'status' => InvoiceStatus::Issued,
        'customer_name' => 'Walk in',
        'customer_email' => 'walkin@example.com',
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 100,
        'tax_amount' => 0,
        'total_amount' => 100,
        'currency' => 'EUR',
    ]);
    $this->asToken($token)->postJson('/api/v1/admin/invoices/'.$unpaid->id.'/debit-notes', [
        'reason' => 'Not allowed',
        'lines' => [['label' => 'Fee', 'quantity' => 1, 'unit_amount' => 100]],
    ])->assertUnprocessable();
});
