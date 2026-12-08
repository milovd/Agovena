<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Invoices\IssueCreditNote;
use App\Agovena\Invoices\IssueDebitNote;
use App\Enums\InvoiceStatus;
use App\Livewire\Admin\CreditNotes\Create as CreditNoteCreate;
use App\Livewire\Admin\DebitNotes\Create as DebitNoteCreate;
use App\Models\CreditNote;
use App\Models\DebitNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function billingNoteInvoice(): Invoice
{
    $invoice = Invoice::query()->create([
        'number' => 'INV-NOTE-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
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
        'total_amount' => 12100,
        'currency' => 'EUR',
    ]);

    InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => 'product',
        'label' => 'Hosting plan',
        'quantity' => 2,
        'unit_amount' => 5000,
        'line_total_amount' => 10000,
        'currency' => 'EUR',
    ]);

    return $invoice->load('items');
}

/**
 * Issues a note through the real action, then adds a custom property the way an invoice snapshot carries it.
 *
 * @return array{0: CreditNote|DebitNote, 1: Invoice}
 */
function issuedBillingNote(string $type, bool $withLines = true): array
{
    $staff = test()->createStaff();
    $invoice = billingNoteInvoice();

    if ($type === 'credit') {
        $note = app(IssueCreditNote::class)->handle($invoice, $staff, 'Customer returned one unit', [$invoice->items->first()->id => 1]);
        DB::table('credit_notes')->where('id', $note->id)->update([
            'custom_properties_snapshot' => json_encode([['key' => 'po', 'label' => 'Purchase order', 'value' => 'PO-4412']]),
        ]);
        if (! $withLines) {
            DB::table('credit_note_items')->where('credit_note_id', $note->id)->delete();
        }
    } else {
        $note = app(IssueDebitNote::class)->handle($invoice, $staff, 'Extra migration work', [
            ['label' => 'Migration work', 'quantity' => 2, 'unit_amount' => 2500],
        ]);
        DB::table('debit_notes')->where('id', $note->id)->update([
            'custom_properties_snapshot' => json_encode([['key' => 'po', 'label' => 'Purchase order', 'value' => 'PO-4412']]),
        ]);
        if (! $withLines) {
            DB::table('debit_note_items')->where('debit_note_id', $note->id)->delete();
        }
    }

    return [$note->fresh(), $invoice];
}

function noteXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

function hasClass(string $class): string
{
    return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
}

dataset('billing note types', ['credit', 'debit']);

describe('billing note detail pages', function (): void {
    it('mirrors the invoice detail layout with status, date and total in the header', function (string $type): void {
        [$note] = issuedBillingNote($type);
        $route = $type === 'credit' ? 'admin.credit-notes.show' : 'admin.debit-notes.show';

        $html = $this->actingAs($this->createStaff())->get(route($route, $note))->assertOk()->getContent();
        $xp = noteXpath($html);

        $summary = $xp->query('//*['.hasClass('admin-invoice__summary').']')->item(0);
        expect($summary)->not->toBeNull()
            ->and($xp->query('.//*['.hasClass('ag-badge').']', $summary)->length)->toBe(1)
            ->and($summary->textContent)->toContain($note->issued_at->format('Y-m-d'))
            ->and($summary->textContent)->toContain(MoneyFormatter::format($note->total_amount, $note->currency));

        expect($xp->query('//*['.hasClass('ag-order-layout').']')->length)->toBe(1)
            ->and($xp->query('//section['.hasClass('ag-card').']//*['.hasClass('ag-card__header').']//*['.hasClass('ag-icon-tile').']')->length)->toBe(2);
    })->with('billing note types');

    it('lists line items in a table with the invoice totals block instead of bullets', function (string $type): void {
        [$note] = issuedBillingNote($type);
        $route = $type === 'credit' ? 'admin.credit-notes.show' : 'admin.debit-notes.show';

        $html = $this->actingAs($this->createStaff())->get(route($route, $note))->assertOk()->getContent();
        $xp = noteXpath($html);

        $table = $xp->query('//*['.hasClass('ag-table-wrap').']//table['.hasClass('ag-table').']')->item(0);
        expect($table)->not->toBeNull()
            ->and($table->textContent)->toContain($note->items->first()->label)
            ->and($xp->query('//*['.hasClass('ag-list').']')->length)->toBe(0)
            ->and($xp->query('//*['.hasClass('ag-section').']')->length)->toBe(0)
            ->and($xp->query('//*['.hasClass('ag-total').']')->length)->toBe(0);

        $totals = $xp->query('//dl['.hasClass('ag-dl--totals').']')->item(0);
        expect($totals)->not->toBeNull()
            ->and($totals->textContent)->toContain(__('common.subtotal'))
            ->and($totals->textContent)->toContain(__('common.tax'))
            ->and($totals->textContent)->toContain(MoneyFormatter::format($note->total_amount, $note->currency))
            ->and($xp->query('.//*['.hasClass('ag-dl__total').']', $totals)->length)->toBe(1);
    })->with('billing note types');

    it('keeps every detail, the custom property snapshot and the document actions', function (string $type): void {
        [$note, $invoice] = issuedBillingNote($type);
        $route = $type === 'credit' ? 'admin.credit-notes' : 'admin.debit-notes';

        $html = $this->actingAs($this->createStaff())->get(route($route.'.show', $note))->assertOk()->getContent();
        $xp = noteXpath($html);

        $details = $xp->query('//aside//section['.hasClass('ag-card').']')->item(0);
        expect($details)->not->toBeNull()
            ->and($details->textContent)
            ->toContain($note->reason)
            ->toContain('Ada Customer')
            ->toContain('ada@example.test')
            ->toContain('Main street 1')
            ->toContain('Purchase order')
            ->toContain('PO-4412')
            ->toContain($invoice->number);

        expect($xp->query('//a[@href="'.route($route.'.print', $note).'"]')->length)->toBe(1)
            ->and($xp->query('//a[@href="'.route($route.'.pdf', $note).'"]')->length)->toBe(1)
            ->and($xp->query('//a[@href="'.route('admin.invoices.show', $invoice).'"]')->length)->toBeGreaterThanOrEqual(2);
    })->with('billing note types');

    it('shows a readable empty state when a note has no lines', function (string $type): void {
        [$note] = issuedBillingNote($type, withLines: false);
        $route = $type === 'credit' ? 'admin.credit-notes.show' : 'admin.debit-notes.show';

        $html = $this->actingAs($this->createStaff())->get(route($route, $note))->assertOk()->getContent();
        $xp = noteXpath($html);

        expect($xp->query('//*['.hasClass('ag-empty').']')->length)->toBe(1)
            ->and($xp->query('//dl['.hasClass('ag-dl--totals').']')->length)->toBe(1)
            ->and($xp->query('//*['.hasClass('ag-list').']')->length)->toBe(0);
    })->with('billing note types');

    it('keeps the view permission on the detail pages', function (string $type): void {
        [$note] = issuedBillingNote($type);
        $route = $type === 'credit' ? 'admin.credit-notes.show' : 'admin.debit-notes.show';

        // createStaff() shares one limited role, so each persona is created right before it is used.
        $viewer = $this->createStaff([], ['invoices.view']);
        $this->actingAs($viewer)->get(route($route, $note))->assertOk();

        $nobody = $this->createStaff([], ['orders.view']);
        $this->actingAs($nobody)->get(route($route, $note))->assertForbidden();
    })->with('billing note types');
});

describe('billing note create pages', function (): void {
    function createPageHtml(string $route, Invoice $invoice, ?Closure $before = null): string
    {
        $staff = test()->createStaff();
        $page = test()->actingAs($staff)->get(route($route, $invoice));
        $page->assertOk();

        return $page->getContent();
    }

    it('wraps the credit form in a card with a footer holding issue and cancel', function (): void {
        $invoice = billingNoteInvoice();
        $xp = noteXpath(createPageHtml('admin.invoices.credit', $invoice));

        expect($xp->query('//*['.hasClass('ag-section').']')->length)->toBe(0)
            ->and($xp->query('//section['.hasClass('ag-card').']//*['.hasClass('ag-card__header').']//*['.hasClass('ag-icon-tile').']')->length)->toBe(1);

        $footer = $xp->query('//section['.hasClass('ag-card').']//*['.hasClass('ag-card__footer').']')->item(0);
        expect($footer)->not->toBeNull()
            ->and($xp->query('.//button[@*[name()="wire:click" and .="startConfirm"]]', $footer)->length)->toBe(1)
            ->and($xp->query('.//a[@href="'.route('admin.invoices.show', $invoice).'"]', $footer)->length)->toBe(1)
            ->and($footer->textContent)->toContain(__('common.cancel'));

        expect($xp->query('//label[@for="credit-mode"]')->length)->toBe(1)
            ->and($xp->query('//textarea[@id="credit-reason"]')->length)->toBe(1);
    });

    it('shows the selected lines table as a focusable scroll region with quantity inputs', function (): void {
        $invoice = billingNoteInvoice();
        $staff = $this->createStaff();

        $html = Livewire::actingAs($staff)->test(CreditNoteCreate::class, ['invoice' => $invoice])
            ->set('mode', 'partial')
            ->html();
        $xp = noteXpath($html);

        $wrap = $xp->query('//*['.hasClass('ag-table-wrap').']')->item(0);
        expect($wrap)->not->toBeNull()
            ->and($wrap->getAttribute('tabindex'))->toBe('0')
            ->and($wrap->getAttribute('role'))->toBe('region')
            ->and($wrap->getAttribute('aria-label'))->not->toBe('')
            ->and($xp->query('.//input[@type="number"]', $wrap)->length)->toBe(1)
            ->and($xp->query('.//input[@type="number" and @max="2"]', $wrap)->length)->toBe(1);
    });

    it('wraps the debit form in a card with fields, a scrollable lines table and a footer', function (): void {
        $invoice = billingNoteInvoice();
        $xp = noteXpath(createPageHtml('admin.invoices.debit', $invoice));

        expect($xp->query('//*['.hasClass('ag-section').']')->length)->toBe(0)
            ->and($xp->query('//section['.hasClass('ag-card').']//*['.hasClass('ag-card__header').']//*['.hasClass('ag-icon-tile').']')->length)->toBe(1);

        $wrap = $xp->query('//*['.hasClass('ag-table-wrap').']')->item(0);
        expect($wrap)->not->toBeNull()
            ->and($wrap->getAttribute('tabindex'))->toBe('0')
            ->and($wrap->getAttribute('role'))->toBe('region')
            ->and($xp->query('.//input', $wrap)->length)->toBe(3);

        $footer = $xp->query('//section['.hasClass('ag-card').']//*['.hasClass('ag-card__footer').']')->item(0);
        expect($footer)->not->toBeNull()
            ->and($xp->query('.//button[@*[name()="wire:click" and .="startConfirm"]]', $footer)->length)->toBe(1)
            ->and($xp->query('.//a[@href="'.route('admin.invoices.show', $invoice).'"]', $footer)->length)->toBe(1)
            ->and($xp->query('//*['.hasClass('ag-field').']//textarea[@id="debit-reason"]')->length)->toBe(1);
    });

    it('swaps the footer for the confirmation while confirming and still issues', function (string $type): void {
        $invoice = billingNoteInvoice();
        $staff = $this->createStaff();
        session([
            ConfirmsRecentPassword::SESSION_KEY => time(),
            ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
        ]);

        $component = $type === 'credit'
            ? Livewire::actingAs($staff)->test(CreditNoteCreate::class, ['invoice' => $invoice])
            : Livewire::actingAs($staff)->test(DebitNoteCreate::class, ['invoice' => $invoice])
                ->set('lines.0.label', 'Extra work')
                ->set('lines.0.quantity', '1')
                ->set('lines.0.amount', '10,00');

        $component->set('reason', 'Reason for the correction')->call('startConfirm')->assertSet('confirming', true);

        $xp = noteXpath($component->html());
        expect($xp->query('//*['.hasClass('ag-confirm').']')->length)->toBe(1)
            ->and($xp->query('//*['.hasClass('ag-card__footer').']//button[@*[name()="wire:click" and .="startConfirm"]]')->length)->toBe(0);

        $component->call('issue')->assertHasNoErrors()->assertRedirect();

        expect($type === 'credit' ? CreditNote::query()->count() : DebitNote::query()->count())->toBe(1);
    })->with('billing note types');

    it('keeps the issue permissions on the create pages', function (): void {
        $invoice = billingNoteInvoice();

        // createStaff() shares one limited role, so each persona is created right before it is used.
        $creditOnly = $this->createStaff([], ['invoices.view', 'invoices.credit']);
        $this->actingAs($creditOnly)->get(route('admin.invoices.credit', $invoice))->assertOk();
        $this->actingAs($creditOnly)->get(route('admin.invoices.debit', $invoice))->assertForbidden();

        $debitOnly = $this->createStaff([], ['invoices.view', 'invoices.debit']);
        $this->actingAs($debitOnly)->get(route('admin.invoices.debit', $invoice))->assertOk();
        $this->actingAs($debitOnly)->get(route('admin.invoices.credit', $invoice))->assertForbidden();
    });
});

describe('billing note stylesheet', function (): void {
    it('gives the lines tables a minimum width so mobile inputs stay usable', function (): void {
        $css = (string) file_get_contents(resource_path('css/admin/screens/_invoices.css'));

        expect($css)->toMatch('/\.admin-note__table[^{]*\{[^}]*min-width:\s*\d/s')
            ->and($css)->toMatch('/\.admin-note__col-qty[^{]*\{[^}]*min-width:/s')
            ->and($css)->toMatch('/\.admin-note__col-amount[^{]*\{[^}]*min-width:/s');
    });

    it('paints note links with the primary token instead of the browser default', function (): void {
        $css = (string) file_get_contents(resource_path('css/admin/screens/_invoices.css'));

        expect($css)->toMatch('/\.admin-invoice \.ag-dl a[^{]*\{[^}]*color:\s*var\(--ag-color-primary\)/s');
    });
});
