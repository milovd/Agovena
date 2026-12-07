<?php

declare(strict_types=1);

use App\Livewire\Admin\Invoices\Show;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function invoiceForAdminVisualTest(): Invoice
{
    $invoice = Invoice::query()->create([
        'number' => 'INV-VISUAL-01',
        'status' => 'issued',
        'customer_name' => 'Visual Customer',
        'customer_email' => 'visual@example.test',
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 1299,
        'tax_amount' => 0,
        'total_amount' => 1299,
        'currency' => 'EUR',
    ]);

    InvoiceItem::query()->create([
        'invoice_id' => $invoice->id,
        'kind' => 'product',
        'label' => 'Domain Registration',
        'quantity' => 1,
        'unit_amount' => 1299,
        'line_total_amount' => 1299,
        'currency' => 'EUR',
    ]);

    return $invoice;
}

it('keeps invoice list filters and permitted row actions in a focusable compact list', function (): void {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.update', 'invoices.delete']);
    $invoice = invoiceForAdminVisualTest();

    $this->actingAs($staff)->get(route('admin.invoices.index'))
        ->assertOk()
        ->assertSee('admin-page--invoices', false)
        ->assertSee('wire:model.live.debounce.300ms="search"', false)
        ->assertSee('wire:model.live="status"', false)
        ->assertSee('role="region"', false)
        ->assertSee('tabindex="0"', false)
        ->assertSee('ag-table__mobile-meta', false)
        ->assertSee($invoice->number)
        ->assertSee('visual@example.test')
        ->assertSee(route('admin.invoices.show', $invoice), false)
        ->assertSee(__('admin.invoices.view_action'), false)
        ->assertDontSee(route('admin.invoices.edit', $invoice), false)
        ->assertSee(route('admin.invoices.pdf', $invoice), false)
        ->assertSee('confirmDelete('.$invoice->id.')', false);
});

it('keeps invoice list management controls permission-gated', function (): void {
    $staff = $this->createStaff([], ['invoices.view']);
    $invoice = invoiceForAdminVisualTest();

    $this->actingAs($staff)->get(route('admin.invoices.index'))
        ->assertOk()
        ->assertSee(route('admin.invoices.show', $invoice), false)
        ->assertSee(route('admin.invoices.pdf', $invoice), false)
        ->assertDontSee(route('admin.invoices.edit', $invoice), false)
        ->assertDontSee('confirmDelete('.$invoice->id.')', false);
});

it('keeps invoice snapshot and document actions visible in the detail hierarchy', function (): void {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.update', 'invoices.delete', 'invoices.void']);
    $invoice = invoiceForAdminVisualTest();

    $this->actingAs($staff)->get(route('admin.invoices.show', $invoice))
        ->assertOk()
        ->assertSee('admin-invoice__summary', false)
        ->assertSee('admin-invoice__documents', false)
        ->assertSee('admin-invoice__items', false)
        ->assertSee('admin-invoice__details', false)
        ->assertSee('admin-invoice__financial-actions', false)
        ->assertSee('Domain Registration')
        ->assertSee('Visual Customer')
        ->assertSee(__('admin.invoices.order_none'))
        ->assertSee('wire:click="save"', false)
        ->assertDontSee(route('admin.invoices.edit', $invoice), false)
        ->assertSee(route('admin.invoices.print', $invoice), false)
        ->assertSee(route('admin.invoices.pdf', $invoice), false)
        ->assertSee('wire:click="startDelete"', false)
        ->assertSee('wire:click="startVoid"', false);
});

it('keeps the Invoices and Design tabs at the same place on both pages', function (): void {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.design']);

    $design = $this->actingAs($staff)->get(route('admin.invoices.design'))->assertOk()->getContent();
    $bar = substr($design, strpos($design, '<header class="theme-editor__bar">'));
    $bar = substr($bar, 0, strpos($bar, '</header>'));

    // Not centred in the editor bar: the tabs follow the bar, left, as on the list under its title.
    expect($bar)->not->toContain('class="ag-tabs"')
        ->and(strpos($design, 'class="ag-tabs"'))->toBeGreaterThan(strpos($design, '</header>'))
        ->and(strpos($design, 'class="ag-tabs"'))->toBeLessThan(strpos($design, 'class="theme-editor__body"'));
});

it('has every new invoice page string in both languages', function (string $locale): void {
    app()->setLocale($locale);

    foreach (['view_action', 'unsaved', 'discard', 'edit.billing_name', 'edit.merchant_heading', 'show_lede', 'immutable_hint', 'action_help.credit', 'action_help.debit', 'action_help.void', 'action_help.refund', 'void_points.kept', 'void_points.cancelled', 'void_points.final'] as $key) {
        expect(__('admin.invoices.'.$key))->not->toBe('admin.invoices.'.$key);
    }
})->with(['en', 'nl']);

it('explains every financial action and confirms a void in a modal', function (): void {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.void']);
    $invoice = invoiceForAdminVisualTest();

    Livewire\Livewire::actingAs($staff)->test(Show::class, ['invoice' => $invoice])
        ->assertSee(__('admin.invoices.action_help.void'))
        ->assertDontSee('id="void-invoice-title"', false)
        ->call('startVoid')
        ->assertSee(__('admin.invoices.void_confirm_title', ['number' => $invoice->number]))
        ->assertSee(__('admin.invoices.void_points.kept'))
        ->assertSee('id="void-invoice-title"', false);
});

it('updates the invoice design preview in place and marks a picked card at once', function (): void {
    $staff = $this->createStaff([], ['invoices.view', 'invoices.design']);
    $html = $this->actingAs($staff)->get(route('admin.invoices.design'))->assertOk()->getContent();

    expect($html)->toContain('wire:key="invoice-preview-frame"')
        ->and(substr_count($html, 'x-on:click="pick"'))->toBeGreaterThan(5)
        ->and($html)->not->toContain(__('admin.invoice_design.theme_override'));
});
