<?php

declare(strict_types=1);

use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Models\Customer;
use App\Support\MoneyFormatter;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('customer workspace uses the shared header, metric cards and card sections', function (): void {
    $customer = Customer::factory()->create(['email' => 'workspace@example.test']);

    $component = Livewire::actingAs($this->createStaff())
        ->test(AdminCustomerShow::class, ['customer' => $customer]);
    $html = $component->html();

    expect(substr_count($html, 'class="ag-metric"'))->toBe(4)
        ->and(substr_count($html, 'class="ag-card customer-workspace__card'))->toBeGreaterThanOrEqual(8)
        ->and($html)->toContain('workspace@example.test')
        ->toContain(e(__('admin.customers.customer_since', ['date' => $customer->created_at?->format('d M Y')])))
        ->toContain('class="ag-card__footer"')
        ->toContain(e(__('admin.customers.amount_minor_hint', ['example' => MoneyFormatter::format(1000, 'EUR')])))
        ->not->toContain('customer-workspace__hero')
        ->not->toContain('customer-workspace__eyebrow')
        ->not->toContain('customer-workspace__metric-icon');

    $component
        ->assertSee('customer-workspace__activity-grid', false)
        ->assertSee('id="profile-heading"', false)
        ->assertSee('id="contact-details-heading"', false)
        ->assertSee('id="addresses-heading"', false)
        ->assertSee('id="activity-heading"', false)
        ->assertSee('id="capabilities-heading"', false)
        ->assertSee('id="security-heading"', false)
        ->assertSee('id="credits-heading"', false)
        ->assertSee('id="access-heading"', false)
        ->assertSee('id="actions-heading"', false)
        ->assertSee('wire:submit="saveProfile"', false)
        ->assertSee('wire:submit="adjustCredit"', false)
        ->assertSee('wire:submit="saveRoles"', false)
        ->assertSee('wire:submit="changePassword"', false)
        ->assertSee('wire:click="anonymize"', false);
});

test('view only customer staff retains context without editing or lifecycle controls', function (): void {
    $customer = Customer::factory()->create();
    $staff = $this->createStaff([], ['customers.view']);

    Livewire::actingAs($staff)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->assertSee('id="profile-heading"', false)
        ->assertSee('id="activity-heading"', false)
        ->assertSee('id="security-heading"', false)
        ->assertSee('id="credits-heading"', false)
        ->assertDontSee('wire:submit="saveProfile"', false)
        ->assertDontSee('wire:submit="adjustCredit"', false)
        ->assertDontSee('wire:submit="saveRoles"', false)
        ->assertDontSee('wire:submit="changePassword"', false)
        ->assertDontSee('wire:click="markEmailUnverified"', false)
        ->assertDontSee('wire:click="markEmailVerified"', false)
        ->assertDontSee('wire:click="anonymize"', false)
        ->assertDontSee('id="actions-heading"', false);
});

test('the customer workspace does not nest a second main landmark inside the Admin content area', function (): void {
    $customer = Customer::factory()->create(['email' => 'landmark@example.test']);

    $html = Livewire::actingAs($this->createStaff())
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->html();

    // The Admin layout owns the single <main>. A second one breaks the landmark outline for screen readers.
    expect(substr_count($html, '<main'))->toBe(0)
        ->and($html)->toContain('class="customer-workspace__main"');
});
