<?php

declare(strict_types=1);

use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Models\Customer;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('core list rows show a labelled trash action when delete is the only secondary action', function (string $view, string $destructiveAction, string $confirmation): void {
    $source = file_get_contents(resource_path('views/livewire/admin/'.$view.'.blade.php'));
    $start = strpos($source, '<x-ag.row-actions>');
    $row = substr($source, $start, strpos($source, '</x-ag.row-actions>', $start) - $start);

    expect($row)->toContain('class="ag-icon-btn ag-icon-btn--danger"')
        ->toContain('name="trash"')
        ->toContain('wire:click="'.$destructiveAction)
        ->toContain('title="')
        ->toContain('aria-label="')
        ->not->toContain('name="more-horizontal"')
        ->not->toContain('class="ag-menu"');

    if ($confirmation !== '') {
        expect($row)->toContain('wire:confirm="{{ __(\''.$confirmation.'\') }}"');
    }
})->with([
    ['categories/index', 'confirmDelete(', ''],
    ['invoices/index', 'confirmDelete(', ''],
    ['customers/index', 'deleteCustomer(', 'admin.customers.delete_confirm'],
    ['customers/properties', 'deleteProperty(', 'admin.customer_properties.delete_confirm'],
    ['discounts/index', 'deleteDiscount(', 'admin.discounts.delete_confirm'],
    ['taxes/index', 'deleteRate(', 'admin.taxes.delete_confirm'],
    ['roles/index', 'deleteRole(', 'admin.roles.delete_confirm'],
    ['notifications/index', 'confirmRemove(', ''],
    ['system/backups', 'deleteBackup(', 'admin.backups.delete_confirm'],
    ['orders/index', 'confirmDelete(', ''],
]);

test('API token revoke remains explicitly labelled rather than masquerading as deletion', function (): void {
    $source = file_get_contents(resource_path('views/livewire/admin/system/api-tokens.blade.php'));
    expect($source)->toContain('wire:click="revokeToken(')
        ->toContain("__('admin.api_tokens.revoke')")
        ->not->toContain('wire:click="deleteToken(');
});

test('a sole order header delete action is visible without an overflow menu', function (): void {
    $source = file_get_contents(resource_path('views/livewire/admin/orders/show.blade.php'));
    $start = strpos($source, '<x-slot:actions>');
    $header = substr($source, $start, strpos($source, '</x-slot:actions>', $start) - $start);
    expect($header)->toContain('class="ag-icon-btn ag-icon-btn--header ag-icon-btn--danger"')
        ->toContain('wire:click="confirmDelete"')
        ->not->toContain('class="ag-menu"');
});

test('bulk actions always sit behind a labelled overflow menu, never a bare trash button', function (string $view): void {
    $source = file_get_contents(resource_path('views/livewire/admin/'.$view.'.blade.php'));
    preg_match_all('/<div class="ag-menu ag-bulk-selection__actions[^"]*"/', $source, $menus);
    preg_match_all('/class="ag-bulk-selection__actions/', $source, $bare);

    expect($menus[0])->not->toBeEmpty()
        ->and(count($bare[0]))->toBe(0);
})->with(['orders/index', 'products/index', 'content/pages-index']);

test('customer viewers get a view action rather than an edit pencil or destructive menu', function (): void {
    $viewer = $this->createStaff(permissions: ['customers.view']);
    $customer = Customer::factory()->create(['name' => 'Viewer target']);

    Livewire::actingAs($viewer)->test(CustomersIndex::class)
        ->assertSee('href="'.route('admin.customers.show', ['customer' => $customer, 'panel' => 'profile']).'"', false)
        ->assertSee('title="'.__('common.view').'"', false)
        ->assertSee('aria-label="'.__('common.view').': '.$customer->name.'"', false)
        ->assertDontSee('title="'.__('common.edit').'"', false)
        ->assertDontSee('aria-haspopup="menu"', false)
        ->assertDontSee('wire:click="deleteCustomer(', false);

    expect(file_get_contents(resource_path('views/livewire/admin/customers/index.blade.php')))
        ->toContain("? 'pencil' : 'eye'");
});
