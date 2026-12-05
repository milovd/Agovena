<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Customer\DeleteSelectedCustomers;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Models\Customer;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function confirmCustomerBulkPassword(User $staff): void
{
    session([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);
}

it('offers bulk selection with an overflow menu only to staff who manage customers', function (): void {
    $customer = Customer::factory()->create(['name' => 'Bulk Target']);

    $html = Livewire::actingAs($this->createStaff())->test(CustomersIndex::class)
        ->assertSee('data-bulk-model="selectedCustomerIds"', false)
        ->assertSee('aria-label="'.__('admin.customers.bulk_select_row', ['name' => $customer->name]).'"', false)
        ->assertSee('aria-controls="customer-bulk-actions"', false)
        ->assertSee('wire:click="bulkDeleteCustomers"', false)
        ->assertSee('wire:confirm="'.e(__('admin.customers.bulk_confirm_delete')).'"', false)
        ->html();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ag-bulk-selection__actions ")]') as $menu) {
        expect($menu->getAttribute('class'))->toContain('ag-menu')
            ->and($xpath->query('.//button[contains(@class, "ag-icon-btn--danger")]', $menu))->toHaveCount(0);
    }

    Livewire::actingAs($this->createStaff([], ['customers.view']))->test(CustomersIndex::class)
        ->assertDontSee('selectedCustomerIds', false)
        ->assertDontSee('bulkDeleteCustomers', false);
});

it('asks for the staff password before deleting the selected customers', function (): void {
    $staff = $this->createStaff();
    $customer = Customer::factory()->create();

    Livewire::actingAs($staff)->test(CustomersIndex::class)
        ->set('selectedCustomerIds', [(string) $customer->id])
        ->call('bulkDeleteCustomers')
        ->assertSet('pendingPasswordAction', 'bulkDeleteCustomers')
        ->assertSet('showingPasswordConfirmation', true);

    expect($customer->fresh()->anonymized_at)->toBeNull();
});

it('anonymizes the selected customers on the current page and keeps anonymized and own accounts', function (): void {
    $staff = $this->createStaff();
    $own = $staff->ensureCustomer();
    $first = Customer::factory()->create(['name' => 'First Bulk']);
    $second = Customer::factory()->create(['name' => 'Second Bulk']);
    $alreadyGone = Customer::factory()->create();
    $alreadyGone->user->forceFill(['anonymized_at' => now()])->save();
    $untouched = Customer::factory()->create(['name' => 'Untouched Bulk']);
    confirmCustomerBulkPassword($staff);

    Livewire::actingAs($staff)->test(CustomersIndex::class)
        ->set('selectedCustomerIds', array_map('strval', [$first->id, $second->id, $alreadyGone->id, $own->id, 999999]))
        ->call('bulkDeleteCustomers')
        ->assertHasNoErrors()
        ->assertSet('selectedCustomerIds', [])
        ->assertSet('bulkDeleteResult', ['deleted' => 2, 'kept' => 2, 'skipped' => 1, 'failed' => 0])
        ->assertSee(__('admin.customers.bulk_delete_result', ['deleted' => 2, 'kept' => 2, 'skipped' => 1, 'failed' => 0]));

    expect($first->fresh()->anonymized_at)->not->toBeNull()
        ->and($second->fresh()->anonymized_at)->not->toBeNull()
        ->and($own->fresh()->anonymized_at)->toBeNull()
        ->and($untouched->fresh()->anonymized_at)->toBeNull();
});

it('refuses bulk customer deletion without permission, without a selection and above the limit', function (): void {
    $customer = Customer::factory()->create();

    Livewire::actingAs($this->createStaff([], ['customers.view']))->test(CustomersIndex::class)
        ->set('selectedCustomerIds', [(string) $customer->id])
        ->call('bulkDeleteCustomers')
        ->assertForbidden();

    $manager = $this->createStaff();
    confirmCustomerBulkPassword($manager);
    Livewire::actingAs($manager)->test(CustomersIndex::class)
        ->call('bulkDeleteCustomers')
        ->assertHasErrors(['selectedCustomerIds']);
    Livewire::actingAs($manager)->test(CustomersIndex::class)
        ->set('selectedCustomerIds', array_fill(0, 501, (string) $customer->id))
        ->call('bulkDeleteCustomers')
        ->assertHasErrors(['selectedCustomerIds']);

    expect($customer->fresh()->anonymized_at)->toBeNull();
});

it('clears the customer selection when the search or status filter changes', function (): void {
    $customer = Customer::factory()->create();

    Livewire::actingAs($this->createStaff())->test(CustomersIndex::class)
        ->set('selectedCustomerIds', [(string) $customer->id])
        ->set('search', 'x')
        ->assertSet('selectedCustomerIds', [])
        ->set('selectedCustomerIds', [(string) $customer->id])
        ->set('status', 'active')
        ->assertSet('selectedCustomerIds', []);
});

it('re-checks the manage permission per customer inside the domain action', function (): void {
    $customer = Customer::factory()->create();
    $viewer = $this->createStaff([], ['customers.view']);

    expect(app(DeleteSelectedCustomers::class)->handle([$customer->id], $viewer))->toBe(['deleted' => 0, 'kept' => 0, 'skipped' => 1, 'failed' => 0])
        ->and($customer->fresh()->anonymized_at)->toBeNull();
});

it('has the customer bulk and workspace copy in English and Dutch', function (string $locale): void {
    app()->setLocale($locale);

    foreach (['bulk_select_page', 'bulk_deselect_page', 'bulk_select_row', 'bulk_selected', 'bulk_delete', 'bulk_confirm_delete', 'bulk_delete_result', 'bulk_limit', 'bulk_empty', 'amount_minor_hint', 'credit_history'] as $key) {
        expect(__('admin.customers.'.$key))->not->toBe('admin.customers.'.$key);
    }
})->with(['en', 'nl']);
