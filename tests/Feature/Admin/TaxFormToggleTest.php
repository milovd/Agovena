<?php

declare(strict_types=1);

use App\Livewire\Admin\Taxes\Index as TaxesIndex;
use App\Models\TaxRate;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;
use Tests\Support\FormToggleHtml;

uses(CreatesStaff::class);

test('the tax header button toggles the form and the footer holds the only cancel', function (): void {
    $manager = $this->createStaff();

    $component = Livewire::actingAs($manager)->test(TaxesIndex::class);
    $closed = $component->html();
    expect(FormToggleHtml::header($closed))->toContain('wire:click="toggleForm"')->toContain('aria-expanded="false"')
        ->and($closed)->not->toContain('id="tax-rate-form"');

    $open = $component->call('toggleForm')->assertSet('showForm', true)->html();
    expect(FormToggleHtml::header($open))->toContain('wire:click="toggleForm"')->toContain('aria-expanded="true"')
        ->not->toContain(__('common.cancel'))
        ->and(substr_count($open, 'wire:click="cancel"'))->toBe(1)
        ->and(FormToggleHtml::footer($open))->toContain('wire:click="cancel"');

    $component->call('toggleForm')->assertSet('showForm', false);
});

test('toggling the tax form while a rate is being edited closes it and clears the edit', function (): void {
    $manager = $this->createStaff();
    $rate = TaxRate::query()->create(['name' => 'Edited', 'rate_bps' => 600, 'country' => 'BE', 'is_active' => true, 'is_disabled' => false, 'applies_to_shipping' => false]);

    Livewire::actingAs($manager)->test(TaxesIndex::class)
        ->call('edit', $rate->id)
        ->assertSet('showForm', true)
        ->call('toggleForm')
        ->assertSet('showForm', false)
        ->assertSet('editingId', null);
});

test('view-only tax staff get neither the toggle nor a forged toggle action', function (): void {
    $viewer = $this->createStaff(permissions: ['taxes.view']);

    $component = Livewire::actingAs($viewer)->test(TaxesIndex::class);
    expect($component->html())->not->toContain('wire:click="toggleForm"');
    $component->call('toggleForm')->assertForbidden();
});

test('the tax country rates list is a list section with an icon tile', function (): void {
    $manager = $this->createStaff();

    $html = Livewire::actingAs($manager)->test(TaxesIndex::class)->html();

    expect($html)->toMatch('/ag-list-section__header[^>]*>\s*<span[^>]*class="ag-icon-tile"/');
});
