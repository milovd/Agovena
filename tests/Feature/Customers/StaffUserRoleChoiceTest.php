<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Livewire\Admin\Customers\Index as AdminCustomerIndex;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('the new customer account form starts without a preselected role', function () {
    $owner = $this->createStaff();

    Livewire::actingAs($owner)
        ->test(AdminCustomerIndex::class)
        ->call('createUser')
        ->assertSet('showUserForm', true)
        ->assertSet('userRole', '')
        ->assertSeeHtml('<option value="" disabled>'.e(__('admin.customers.choose_role')).'</option>');
});

test('saving a new customer account without choosing a role is refused', function () {
    $owner = $this->createStaff();
    $this->withSession([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $owner->id,
    ]);

    Livewire::actingAs($owner)
        ->test(AdminCustomerIndex::class)
        ->call('createUser')
        ->set('userName', 'QA fix C1 no role')
        ->set('userEmail', 'qa-fix-c1-no-role@example.com')
        ->set('userPassword', 'Qa-fix-C1-no-role-9!')
        ->call('saveUser')
        ->assertHasErrors(['userRole' => 'required']);

    expect(User::query()->where('email', 'qa-fix-c1-no-role@example.com')->exists())->toBeFalse();
});
