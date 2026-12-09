<?php

declare(strict_types=1);

use App\Agovena\Support\CreateTicket;
use App\Enums\CreditNoteStatus;
use App\Enums\InvoiceStatus;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\TicketMessageAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

// The /account routes run without the Admin middleware (admin access, privileged 2FA), so
// staff permissions must not open other customers' documents there; staff use /admin.
beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

function sec1Invoice(Customer $owner): Invoice
{
    return Invoice::query()->create([
        'number' => 'INV-SEC1-'.$owner->id,
        'status' => InvoiceStatus::Paid,
        'order_id' => null,
        'customer_id' => $owner->id,
        'customer_name' => $owner->name,
        'customer_email' => $owner->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 1000,
        'tax_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'EUR',
    ]);
}

test('invoice documents on account routes are owner-only, also for staff with invoices.view', function (string $route) {
    $invoice = sec1Invoice(Customer::factory()->create());
    $staff = $this->createStaff(['email_verified_at' => now()], ['invoices.view'], withTwoFactor: false);

    $this->actingAs($staff)->get(route($route, $invoice))->assertNotFound();
})->with(['customer.invoices.print', 'customer.invoices.pdf']);

test('credit note documents on account routes are owner-only, also for staff with invoices.view', function (string $route) {
    $owner = Customer::factory()->create();
    $invoice = sec1Invoice($owner);
    $creditNote = CreditNote::query()->create([
        'number' => 'CN-SEC1-'.$owner->id,
        'status' => CreditNoteStatus::Issued,
        'invoice_id' => $invoice->id,
        'customer_id' => $owner->id,
        'customer_name' => $owner->name,
        'customer_email' => $owner->email,
        'issued_at' => now()->toDateString(),
        'reason' => 'Test',
        'subtotal_amount' => 1000,
        'tax_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'EUR',
    ]);
    $staff = $this->createStaff(['email_verified_at' => now()], ['invoices.view'], withTwoFactor: false);

    $this->actingAs($staff)->get(route($route, $creditNote))->assertNotFound();
})->with(['customer.credit-notes.print', 'customer.credit-notes.pdf']);

test('ticket attachments on the account route are owner-only, also for staff with tickets.view', function () {
    $customer = Customer::factory()->create();
    app(CreateTicket::class)->handle($customer, 'Help', 'Body', attachments: [UploadedFile::fake()->image('id-card.png', 24, 24)]);
    $attachment = TicketMessageAttachment::query()->firstOrFail();
    $staff = $this->createStaff(['email_verified_at' => now()], ['tickets.view'], withTwoFactor: false);

    $this->actingAs($staff)->get(route('customer.ticket-attachments.download', $attachment))->assertForbidden();
});

test('staff still open invoices and ticket attachments through the Admin routes', function () {
    $customer = Customer::factory()->create();
    $invoice = sec1Invoice($customer);
    app(CreateTicket::class)->handle($customer, 'Help', 'Body', attachments: [UploadedFile::fake()->image('id-card.png', 24, 24)]);
    $attachment = TicketMessageAttachment::query()->firstOrFail();
    $staff = $this->createStaff(['email_verified_at' => now()], ['invoices.view', 'tickets.view']);

    $this->actingAs($staff)->get(route('admin.invoices.print', $invoice))->assertOk();
    $this->actingAs($staff)->get(route('admin.ticket-attachments.download', $attachment))->assertOk();
});
