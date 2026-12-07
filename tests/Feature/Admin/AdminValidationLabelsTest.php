<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Admin\Referrals\Index as ReferralsIndex;
use App\Livewire\Admin\Taxes\Index as TaxesIndex;
use App\Models\Customer;
use App\Models\CustomerPropertyDefinition;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function expectNoCamelOrSnakeField(string $message): void
{
    foreach (['rate bps', 'customer id', 'new code', 'user name', 'user email', 'user password', 'user role'] as $raw) {
        expect(mb_strtolower($message))->not->toContain($raw);
    }
}

test('tax form names the rate field with the label shown on the form', function () {
    $message = Livewire::actingAs($this->createStaff())
        ->test(TaxesIndex::class)
        ->call('create')
        ->set('rate_bps', 100001)
        ->call('save')
        ->assertHasErrors(['rate_bps'])
        ->errors()->first('rate_bps');

    expect($message)->toContain(__('admin.taxes.rate_bps'));
    expectNoCamelOrSnakeField($message);
});

test('tax form names the rate field in Dutch', function () {
    App::setLocale('nl');

    $message = Livewire::actingAs($this->createStaff())
        ->test(TaxesIndex::class)
        ->call('create')
        ->set('rate_bps', 100001)
        ->call('save')
        ->errors()->first('rate_bps');

    expect($message)->toContain(trans('admin.taxes.rate_bps', [], 'nl'));
});

test('referral code form names the customer and the code with form labels', function () {
    $errors = Livewire::actingAs($this->createStaff())
        ->test(ReferralsIndex::class)
        ->call('createCode')
        ->set('newCode', '')
        ->call('saveCode')
        ->errors();

    expect($errors->first('customerId'))->toContain(__('admin.referrals.customer'))
        ->and($errors->first('newCode'))->toContain(__('admin.referrals.code'));
    expectNoCamelOrSnakeField($errors->first('customerId'));
    expectNoCamelOrSnakeField($errors->first('newCode'));
});

test('new customer account form names name, email and password with form labels', function () {
    $owner = $this->createStaff();
    $this->withSession([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $owner->id,
    ]);

    $errors = Livewire::actingAs($owner)
        ->test(CustomersIndex::class)
        ->call('createUser')
        ->call('saveUser')
        ->errors();

    expect($errors->first('userName'))->toContain(__('common.name'))
        ->and($errors->first('userEmail'))->toContain(__('common.email'))
        ->and($errors->first('userPassword'))->toContain(__('common.password'))
        ->and($errors->first('userRole'))->toContain(__('admin.customers.roles'));
    foreach (['userName', 'userEmail', 'userPassword', 'userRole'] as $field) {
        expectNoCamelOrSnakeField($errors->first($field));
    }
});

test('customer detail names the property label when staff saves a required property empty', function () {
    $label = CustomerPropertyDefinition::query()->where('key', 'phone')->firstOrFail()->label;
    $customer = Customer::factory()->create();

    $message = Livewire::actingAs($this->createStaff())
        ->test(CustomerShow::class, ['customer' => $customer])
        ->set('propertyValues.phone', '')
        ->call('saveProperties')
        ->errors()->first('propertyValues.phone');

    expect($message)->toContain($label)->not->toContain('property values');
});
