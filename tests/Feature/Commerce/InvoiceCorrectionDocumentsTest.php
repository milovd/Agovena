<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Invoices\ImmutableDocumentException;
use App\Agovena\Invoices\IssueCreditNote;
use App\Agovena\Invoices\IssueDebitNote;
use App\Enums\InvoiceStatus;
use App\Livewire\Admin\DebitNotes\Create as AdminDebitNoteCreate;
use App\Models\AuditLog;
use App\Models\DebitNote;
use App\Models\DebitNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * @param  array<string, mixed>  $overrides
 */
function issuedInvoiceForDocumentTest(array $overrides = [], bool $taxOnTop = true): Invoice
{
    $invoice = Invoice::query()->create(array_merge([
        'number' => 'INV-IMM-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
        'status' => InvoiceStatus::Paid,
        'customer_name' => 'Ada Customer',
        'customer_email' => 'ada@example.test',
        'billing_name' => 'Ada Customer',
        'billing_line1' => 'Main street 1',
        'billing_city' => 'Gent',
        'billing_postal_code' => '9000',
        'billing_country' => 'BE',
        'merchant_name' => 'Agovena Store',
        'issued_at' => now()->toDateString(),
        'paid_at' => now(),
        'subtotal_amount' => 10000,
        'tax_amount' => 2100,
        'tax_rate_name' => 'VAT',
        'tax_rate_bps' => 2100,
        'total_amount' => $taxOnTop ? 12100 : 10000,
        'currency' => 'EUR',
    ], $overrides));

    InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => 'product',
        'label' => 'Hosting plan',
        'quantity' => 1,
        'unit_amount' => 10000,
        'line_total_amount' => 10000,
        'currency' => 'EUR',
    ]);

    return $invoice->load('items');
}

describe('issued invoice immutability', function (): void {
    it('blocks changes to the amounts and identity of an issued invoice', function (string $attribute, mixed $value): void {
        $invoice = issuedInvoiceForDocumentTest();

        expect(fn () => $invoice->update([$attribute => $value]))
            ->toThrow(ImmutableDocumentException::class, $attribute);

        expect($invoice->fresh()?->getAttribute($attribute))->not->toBe($value);
    })->with([
        'total' => ['total_amount', 1],
        'subtotal' => ['subtotal_amount', 1],
        'tax' => ['tax_amount', 0],
        'tax rate' => ['tax_rate_bps', 600],
        'number' => ['number', 'INV-REWRITTEN'],
        'currency' => ['currency', 'USD'],
        'issue date' => ['issued_at', '2020-01-01'],
        'seller VAT number' => ['merchant_vat_number', 'BE0000000000'],
    ]);

    it('blocks moving a paid or void invoice to another status', function (InvoiceStatus $from, InvoiceStatus $to): void {
        $invoice = issuedInvoiceForDocumentTest(['status' => $from, 'paid_at' => $from === InvoiceStatus::Paid ? now() : null]);

        $invoice->status = $to;

        expect(fn () => $invoice->save())->toThrow(ImmutableDocumentException::class);
    })->with([
        'paid to issued' => [InvoiceStatus::Paid, InvoiceStatus::Issued],
        'paid to void' => [InvoiceStatus::Paid, InvoiceStatus::Void],
        'void to issued' => [InvoiceStatus::Void, InvoiceStatus::Issued],
        'void to paid' => [InvoiceStatus::Void, InvoiceStatus::Paid],
    ]);

    it('blocks rewriting the payment date once recorded', function (): void {
        $invoice = issuedInvoiceForDocumentTest();
        $invoice->paid_at = now()->subYear();

        expect(fn () => $invoice->save())->toThrow(ImmutableDocumentException::class, 'paid_at');
    });

    it('still allows the forward status moves and snapshot edits the services rely on', function (): void {
        $invoice = issuedInvoiceForDocumentTest(['status' => InvoiceStatus::Issued, 'paid_at' => null]);

        $invoice->update(['billing_city' => 'Antwerpen', 'due_at' => now()->addWeek()->toDateString()]);
        $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);

        $voidable = issuedInvoiceForDocumentTest(['status' => InvoiceStatus::Issued, 'paid_at' => null]);
        $voidable->update(['status' => InvoiceStatus::Void]);

        expect($invoice->fresh()?->status)->toBe(InvoiceStatus::Paid)
            ->and($invoice->fresh()?->billing_city)->toBe('Antwerpen')
            ->and($voidable->fresh()?->status)->toBe(InvoiceStatus::Void);
    });

    it('blocks editing or deleting single invoice lines', function (): void {
        $item = issuedInvoiceForDocumentTest()->items->firstOrFail();

        expect(fn () => $item->update(['unit_amount' => 1]))->toThrow(ImmutableDocumentException::class)
            ->and(fn () => $item->delete())->toThrow(ImmutableDocumentException::class)
            ->and($item->fresh()?->unit_amount)->toBe(10000);
    });

    it('blocks rewriting an issued credit note and its lines', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();
        $creditNote = app(IssueCreditNote::class)->handle($invoice, $staff, 'Goodwill');

        expect(fn () => $creditNote->update(['total_amount' => 1]))->toThrow(ImmutableDocumentException::class)
            ->and(fn () => $creditNote->items->firstOrFail()->update(['quantity' => 9]))->toThrow(ImmutableDocumentException::class);
    });
});

describe('debit notes', function (): void {
    it('issues a numbered debit note with tax added on top like the invoice', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();

        $debitNote = app(IssueDebitNote::class)->handle($invoice, $staff, 'Extra setup work', [
            ['label' => 'Setup work', 'quantity' => 2, 'unit_amount' => 2500],
        ]);

        $year = now()->format('Y');
        expect($debitNote->number)->toBe("DN-{$year}-00001")
            ->and($debitNote->invoice_id)->toBe($invoice->id)
            ->and($debitNote->subtotal_amount)->toBe(5000)
            ->and($debitNote->tax_amount)->toBe(1050)
            ->and($debitNote->total_amount)->toBe(6050)
            ->and($debitNote->tax_rate_bps)->toBe(2100)
            ->and($debitNote->billing_city)->toBe('Gent')
            ->and($debitNote->items)->toHaveCount(1)
            ->and($debitNote->items->first()?->line_total_amount)->toBe(5000)
            ->and(AuditLog::query()->where('action', 'debit_note.issued')->exists())->toBeTrue();

        $second = app(IssueDebitNote::class)->handle($invoice, $staff, 'More work', [
            ['label' => 'Extra hour', 'quantity' => 1, 'unit_amount' => 1000],
        ]);
        expect($second->number)->toBe("DN-{$year}-00002");
    });

    it('keeps tax inside the price when the invoice prices included tax', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest(['tax_amount' => 1736], taxOnTop: false);

        $debitNote = app(IssueDebitNote::class)->handle($invoice, $staff, 'Late fee', [
            ['label' => 'Late fee', 'quantity' => 1, 'unit_amount' => 1210],
        ]);

        expect($debitNote->total_amount)->toBe(1210)
            ->and($debitNote->tax_amount)->toBe(210);
    });

    it('leaves the original invoice untouched', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();
        $before = $invoice->fresh()?->only(['total_amount', 'tax_amount', 'status', 'updated_at']);

        app(IssueDebitNote::class)->handle($invoice, $staff, 'Extra', [
            ['label' => 'Extra', 'quantity' => 1, 'unit_amount' => 100],
        ]);

        expect($invoice->fresh()?->only(['total_amount', 'tax_amount', 'status', 'updated_at']))->toEqual($before)
            ->and($invoice->fresh()?->remainingCreditable())->toBe(12100);
    });

    it('refuses unpaid or void invoices', function (InvoiceStatus $status): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest(['status' => $status, 'paid_at' => null]);

        expect(fn () => app(IssueDebitNote::class)->handle($invoice, $staff, 'Extra', [
            ['label' => 'Extra', 'quantity' => 1, 'unit_amount' => 100],
        ]))->toThrow(ValidationException::class);

        expect(DebitNote::query()->count())->toBe(0);
    })->with([InvoiceStatus::Issued, InvoiceStatus::Void]);

    it('validates reason and lines', function (array $lines, string $reason): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();

        expect(fn () => app(IssueDebitNote::class)->handle($invoice, $staff, $reason, $lines))
            ->toThrow(ValidationException::class);
    })->with([
        'no reason' => [[['label' => 'X', 'quantity' => 1, 'unit_amount' => 100]], '  '],
        'no lines' => [[], 'Reason'],
        'zero amount' => [[['label' => 'X', 'quantity' => 1, 'unit_amount' => 0]], 'Reason'],
        'zero quantity' => [[['label' => 'X', 'quantity' => 0, 'unit_amount' => 100]], 'Reason'],
        'empty label' => [[['label' => ' ', 'quantity' => 1, 'unit_amount' => 100]], 'Reason'],
    ]);

    it('requires the debit permission', function (): void {
        $staff = $this->createStaff([], ['invoices.view', 'invoices.credit']);
        $invoice = issuedInvoiceForDocumentTest();

        expect(fn () => app(IssueDebitNote::class)->handle($invoice, $staff, 'Extra', [
            ['label' => 'Extra', 'quantity' => 1, 'unit_amount' => 100],
        ]))->toThrow(HttpException::class);

        $this->actingAs($staff)->get(route('admin.invoices.debit', $invoice))->assertForbidden();
    });

    it('cannot be rewritten or deleted after issue', function (): void {
        $staff = $this->createStaff();
        $debitNote = app(IssueDebitNote::class)->handle(issuedInvoiceForDocumentTest(), $staff, 'Extra', [
            ['label' => 'Extra', 'quantity' => 1, 'unit_amount' => 100],
        ]);

        expect(fn () => $debitNote->update(['total_amount' => 1]))->toThrow(ImmutableDocumentException::class)
            ->and(fn () => $debitNote->delete())->toThrow(RuntimeException::class)
            ->and(fn () => DebitNoteItem::query()->firstOrFail()->update(['unit_amount' => 1]))->toThrow(ImmutableDocumentException::class);
    });

    it('issues from admin after a recent password and renders the document', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();

        $this->actingAs($staff)->get(route('admin.invoices.show', $invoice))
            ->assertOk()
            ->assertSee(route('admin.invoices.debit', $invoice), false);

        session([
            ConfirmsRecentPassword::SESSION_KEY => time(),
            ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
        ]);

        Livewire::actingAs($staff)
            ->test(AdminDebitNoteCreate::class, ['invoice' => $invoice])
            ->set('lines.0.label', 'Extra migration')
            ->set('lines.0.quantity', '1')
            ->set('lines.0.amount', '40,00')
            ->set('reason', 'Additional migration work')
            ->call('startConfirm')
            ->assertSet('confirming', true)
            ->call('issue')
            ->assertHasNoErrors()
            ->assertRedirect();

        $debitNote = DebitNote::query()->firstOrFail();
        expect($debitNote->subtotal_amount)->toBe(4000)
            ->and($debitNote->total_amount)->toBe(4840);

        $this->actingAs($staff)->get(route('admin.debit-notes.show', $debitNote))
            ->assertOk()
            ->assertSee($debitNote->number);

        $this->actingAs($staff)->get(route('admin.debit-notes.print', $debitNote))
            ->assertOk()
            ->assertSee(__('debit_notes.number'))
            ->assertSee($invoice->number)
            ->assertSee('Additional migration work');

        $this->actingAs($staff)->get(route('admin.invoices.show', $invoice))
            ->assertSee($debitNote->number);
    });

    it('requires a recent password before issuing from admin', function (): void {
        $staff = $this->createStaff();
        $invoice = issuedInvoiceForDocumentTest();

        Livewire::actingAs($staff)
            ->test(AdminDebitNoteCreate::class, ['invoice' => $invoice])
            ->set('lines.0.label', 'Extra')
            ->set('lines.0.amount', '10')
            ->set('reason', 'Extra work')
            ->call('startConfirm')
            ->call('issue')
            ->assertSet('showingPasswordConfirmation', true);

        expect(DebitNote::query()->count())->toBe(0);
    });

    it('keeps a typed price error on its line', function (): void {
        $staff = $this->createStaff();

        Livewire::actingAs($staff)
            ->test(AdminDebitNoteCreate::class, ['invoice' => issuedInvoiceForDocumentTest()])
            ->set('lines.0.label', 'Extra')
            ->set('lines.0.amount', 'abc')
            ->set('reason', 'Extra work')
            ->call('startConfirm')
            ->assertHasErrors('lines.0.amount')
            ->assertSet('confirming', false);
    });

    it('hides debit note documents from customers', function (): void {
        $staff = $this->createStaff();
        $debitNote = app(IssueDebitNote::class)->handle(issuedInvoiceForDocumentTest(), $staff, 'Extra', [
            ['label' => 'Extra', 'quantity' => 1, 'unit_amount' => 100],
        ]);
        $outsider = $this->createStaff([], ['orders.view']);

        $this->actingAs($outsider)->get(route('admin.debit-notes.pdf', $debitNote))->assertForbidden();
    });
});
