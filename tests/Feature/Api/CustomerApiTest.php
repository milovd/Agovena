<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ApiTokenRequests;

uses(ApiTokenRequests::class);

test('customers can open and reply to support tickets through the api with scoped abilities', function () {
    Notification::fake();
    $alice = Customer::factory()->create();
    $bob = Customer::factory()->create();
    $readOnly = $alice->user->createToken('Read', ['tickets.read'])->plainTextToken;
    $full = $alice->user->createToken('Support', ['tickets.read', 'tickets.create', 'tickets.reply'])->plainTextToken;

    $this->asToken($readOnly)->postJson('/api/v1/support-tickets', ['subject' => 'Help', 'body' => 'Please'])
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope')
        ->assertJsonPath('errors.required_ability.0', 'tickets.create');

    $this->asToken($full)->postJson('/api/v1/support-tickets', ['subject' => '', 'body' => 'Please'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject']);

    $ticket = $this->asToken($full)->postJson('/api/v1/support-tickets', [
        'subject' => 'Where is my parcel',
        'body' => 'It has been a week.',
        'priority' => 'high',
    ])->assertCreated()
        ->assertJsonPath('data.subject', 'Where is my parcel')
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.status', TicketStatus::Open->value)
        ->assertJsonCount(1, 'data.messages')
        ->json('data');

    $this->asToken($full)->postJson('/api/v1/support-tickets/'.$ticket['id'].'/messages', ['body' => 'Any update?'])
        ->assertCreated()
        ->assertJsonCount(2, 'data.messages')
        ->assertJsonPath('data.messages.1.author_type', 'customer');

    // Another customer cannot see or reply to the ticket.
    $bobToken = $bob->user->createToken('Bob', ['*'])->plainTextToken;
    $this->asToken($bobToken)->getJson('/api/v1/support-tickets/'.$ticket['id'])->assertNotFound();
    $this->asToken($bobToken)->postJson('/api/v1/support-tickets/'.$ticket['id'].'/messages', ['body' => 'Hi'])->assertNotFound();
});

test('customers can download their own invoice pdf but not somebody else\'s', function () {
    $alice = Customer::factory()->create();
    $bob = Customer::factory()->create();
    $invoice = Invoice::query()->create([
        'number' => 'INV-PDF-1',
        'status' => InvoiceStatus::Paid,
        'customer_id' => $alice->id,
        'customer_name' => $alice->name,
        'customer_email' => $alice->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 1000,
        'tax_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'EUR',
    ]);

    $alicePdf = $this->asToken($alice->user->createToken('A', ['invoices.read'])->plainTextToken)
        ->get('/api/v1/invoices/'.$invoice->id.'/pdf');
    $alicePdf->assertOk();
    expect((string) $alicePdf->headers->get('content-type'))->toContain('application/pdf');

    $this->asToken($bob->user->createToken('B', ['invoices.read'])->plainTextToken)
        ->get('/api/v1/invoices/'.$invoice->id.'/pdf')
        ->assertNotFound();

    $this->asToken($alice->user->createToken('C', ['account.read'])->plainTextToken)
        ->getJson('/api/v1/invoices/'.$invoice->id.'/pdf')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope');
});
