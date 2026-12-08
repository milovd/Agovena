<?php

declare(strict_types=1);

use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Models\Customer;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Anonymization and deletion requests are stored on the customer's user account, not on
 * the customers table. SQLite reads an unknown double quoted column as a string, so a
 * filter on customers.anonymized_at silently matched the wrong rows there and failed with
 * an unknown column on MariaDB and MySQL.
 */
it('filters the customer list by the account status of each customer', function (string $status, array $visible, array $hidden): void {
    Customer::factory()->create(['name' => 'Status Active Customer']);
    $deleting = Customer::factory()->create(['name' => 'Status Deleting Customer']);
    $deleting->user->forceFill(['deletion_requested_at' => now()])->save();
    $anonymized = Customer::factory()->create(['name' => 'Status Anonymized Customer']);
    $anonymized->user->forceFill(['deletion_requested_at' => now(), 'anonymized_at' => now()])->save();

    $page = Livewire::actingAs($this->createStaff())->test(CustomersIndex::class)
        ->set('status', $status)
        ->assertOk();

    foreach ($visible as $name) {
        $page->assertSee("Status {$name} Customer");
    }
    foreach ($hidden as $name) {
        $page->assertDontSee("Status {$name} Customer");
    }
})->with([
    'all' => ['', ['Active', 'Deleting', 'Anonymized'], []],
    'active' => ['active', ['Active'], ['Deleting', 'Anonymized']],
    'deletion requested' => ['deletion', ['Deleting'], ['Active', 'Anonymized']],
    'anonymized' => ['anonymized', ['Anonymized'], ['Active', 'Deleting']],
]);
