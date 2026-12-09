<?php

declare(strict_types=1);

use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Livewire\Customer\Account\Addresses;
use App\Livewire\Customer\Auth\Register;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerPropertyDefinition;
use Livewire\Livewire;

/** @return array<string, string> */
function registeredAddressValues(): array
{
    return [
        'phone' => '+32 9 123 45 67',
        'company_name' => 'Analytical Engines NV',
        'country' => 'BE',
        'address' => 'Engine Street 1',
        'address2' => 'Unit 2',
        'city' => 'Gent',
        'state' => 'Oost-Vlaanderen',
        'zip' => '9000',
    ];
}

/** A customer who registered with an address, so profile properties and one saved address exist. */
function customerWithRegisteredAddress(): Customer
{
    $customer = Customer::factory()->create(['name' => 'Ada Lovelace']);
    $definitions = CustomerPropertyDefinition::query()->whereIn('key', array_keys(registeredAddressValues()))->get();
    $properties = app(CustomerPropertyService::class);
    $properties->save($customer, $definitions, registeredAddressValues(), 'customer');
    CustomerAddress::factory()->create([
        'customer_id' => $customer->id,
        'name' => 'Ada Lovelace',
        'company' => 'Analytical Engines NV',
        'line1' => 'Engine Street 1',
        'line2' => 'Unit 2',
        'city' => 'Gent',
        'region' => 'Oost-Vlaanderen',
        'postal_code' => '9000',
        'country' => 'BE',
        'phone' => '+32 9 123 45 67',
        'is_default_billing' => true,
    ]);

    return $customer;
}

test('the address made at registration gets a neutral label', function (string $locale, string $label): void {
    app()->setLocale($locale);

    $component = Livewire::test(Register::class)
        ->set('name', 'Ada Customer')
        ->set('email', 'ada-label-'.$locale.'@example.com')
        ->set('password', 'Agovena-Pass-2026!')
        ->set('password_confirmation', 'Agovena-Pass-2026!');
    foreach (registeredAddressValues() as $key => $value) {
        $component->set('propertyValues.'.$key, $value);
    }
    $component->call('register')->assertHasNoErrors();

    $address = CustomerAddress::query()->latest('id')->firstOrFail();

    expect($address->label)->toBe($label)
        ->and($address->label)->not->toBe('Checkout')
        ->and($address->label)->not->toBe('Afrekenen');
})->with([['en', 'Default address'], ['nl', 'Standaardadres']]);

test('the add address form starts empty even when the customer has an address on file', function (): void {
    $customer = customerWithRegisteredAddress();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class);

    foreach (['phone', 'company_name', 'address', 'address2', 'city', 'state', 'zip', 'country'] as $key) {
        expect($component->get('propertyValues.'.$key))->toBe('');
    }
});

test('the add address form is empty again after saving an address', function (): void {
    $customer = customerWithRegisteredAddress();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class);
    foreach (['phone' => '+32 9 999 99 99', 'company_name' => '', 'country' => 'NL', 'address' => 'Dijk 5', 'address2' => '', 'city' => 'Utrecht', 'state' => 'Utrecht', 'zip' => '3511 AA'] as $key => $value) {
        $component->set('propertyValues.'.$key, $value);
    }
    $component->call('save')->assertHasNoErrors();

    foreach (['phone', 'address', 'city', 'state', 'zip', 'country'] as $key) {
        expect($component->get('propertyValues.'.$key))->toBe('');
    }
    expect(CustomerAddress::query()->where('customer_id', $customer->id)->count())->toBe(2);
});

test('submitting the untouched add address form saves nothing and asks for the required fields', function (): void {
    $customer = customerWithRegisteredAddress();

    Livewire::actingAs($customer->user)
        ->test(Addresses::class)
        ->call('save')
        ->assertHasErrors(['propertyValues.address', 'propertyValues.city', 'propertyValues.country']);

    expect(CustomerAddress::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

test('typing an address that is already saved does not add a duplicate and says so', function (): void {
    $customer = customerWithRegisteredAddress();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class);
    foreach (registeredAddressValues() as $key => $value) {
        $component->set('propertyValues.'.$key, $value);
    }
    $component->call('save')
        ->assertHasErrors(['form'])
        ->assertSee(__('customer.addresses.duplicate'));

    expect(CustomerAddress::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

test('saving a new address confirms it on the page', function (string $locale): void {
    app()->setLocale($locale);
    $customer = customerWithRegisteredAddress();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class);
    foreach (['phone' => '+31 6 12345678', 'company_name' => '', 'country' => 'NL', 'address' => 'Dijk 5', 'address2' => '', 'city' => 'Utrecht', 'state' => 'Utrecht', 'zip' => '3511 AA'] as $key => $value) {
        $component->set('propertyValues.'.$key, $value);
    }

    $component->call('save')
        ->assertHasNoErrors()
        ->assertSeeHtml('role="status"')
        ->assertSee(__('customer.addresses.saved'));
})->with(['en', 'nl']);

test('editing a saved address still loads its values', function (): void {
    $customer = customerWithRegisteredAddress();
    $address = $customer->addresses()->firstOrFail();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class)->call('edit', $address->id);

    expect($component->get('propertyValues.address'))->toBe('Engine Street 1')
        ->and($component->get('propertyValues.country'))->toBe('BE');
});

test('editing an address that holds a retired country code selects the current country', function (): void {
    $customer = customerWithRegisteredAddress();
    $address = $customer->addresses()->firstOrFail();
    $address->forceFill(['country' => 'UK'])->save();

    $component = Livewire::actingAs($customer->user)->test(Addresses::class)->call('edit', $address->id);

    expect($component->get('propertyValues.country'))->toBe('GB');
});
