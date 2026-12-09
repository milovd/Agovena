<?php

declare(strict_types=1);

use App\Agovena\Invoices\IssueCreditNote;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Support\MoneyFormatter;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('the order page lists a credit note as a negative amount instead of failing', function () {
    $staff = $this->createStaff();
    $order = Order::factory()->create(['status' => OrderStatus::Paid, 'currency' => 'EUR']);

    $invoice = Invoice::query()->create([
        'number' => 'INV-ORDER-NOTE-00001',
        'status' => InvoiceStatus::Paid,
        'order_id' => $order->id,
        'customer_name' => 'Ada Customer',
        'customer_email' => 'ada@example.test',
        'merchant_name' => 'Agovena Store',
        'issued_at' => now()->toDateString(),
        'paid_at' => now(),
        'subtotal_amount' => 10000,
        'tax_amount' => 0,
        'total_amount' => 10000,
        'currency' => 'EUR',
    ]);
    $item = InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => 'product',
        'label' => 'Hosting plan',
        'quantity' => 2,
        'unit_amount' => 5000,
        'line_total_amount' => 10000,
        'currency' => 'EUR',
    ]);

    $note = app(IssueCreditNote::class)->handle($invoice->load('items'), $staff, 'Returned one unit', [$item->id => 1]);

    $this->actingAs($staff)
        ->get(route('admin.orders.show', $order))
        ->assertOk()
        ->assertSee($invoice->number)
        ->assertSee($note->number)
        ->assertSee('-'.MoneyFormatter::format(5000, 'EUR'), false);
});
