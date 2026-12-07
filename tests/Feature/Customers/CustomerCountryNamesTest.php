<?php

declare(strict_types=1);

use App\Agovena\Checkout\CheckoutCountries;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Livewire\Customer\Account\Addresses;
use App\Livewire\Customer\Account\InvoiceShow;
use App\Livewire\Customer\Account\OrderShow;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerPropertyDefinition;
use App\Models\Invoice;
use App\Models\Order;
use Livewire\Livewire;

function countryNameOrder(Customer $customer): Order
{
    return Order::factory()->create([
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'status' => OrderStatus::Paid,
        'billing_name' => 'Ada Billing',
        'billing_line1' => 'Billing Street 1',
        'billing_city' => 'Gent',
        'billing_postal_code' => '9000',
        'billing_country' => 'BE',
        'shipping_same_as_billing' => true,
        'custom_properties_snapshot' => [
            ['key' => 'country', 'label' => 'Country', 'value' => 'Belgium'],
            ['key' => 'city', 'label' => 'City', 'value' => 'Belgium'],
        ],
    ]);
}

test('the saved addresses name the country in the active locale', function (string $locale, string $expected): void {
    app()->setLocale($locale);
    $customer = Customer::factory()->create();
    CustomerAddress::factory()->create(['customer_id' => $customer->id, 'country' => 'BE']);

    $html = Livewire::actingAs($customer->user)->test(Addresses::class)->html();

    expect($html)->toContain('<p>'.$expected.'</p>')
        ->and($html)->not->toContain('<p>BE</p>');
})->with([['en', 'Belgium'], ['nl', 'België']]);

test('the order billing address and the country snapshot row name the country in Dutch', function (): void {
    app()->setLocale('nl');
    $customer = Customer::factory()->create();
    $order = countryNameOrder($customer);

    $html = Livewire::actingAs($customer->user)->test(OrderShow::class, ['order' => $order])->html();

    expect($html)->toContain('<p>België</p>')
        ->and($html)->toContain('<strong>Country:</strong> België')
        ->and($html)->toContain('<strong>City:</strong> Belgium');
});

test('the invoice billing address and the country snapshot row name the country in Dutch', function (): void {
    app()->setLocale('nl');
    $customer = Customer::factory()->create();
    $invoice = Invoice::query()->create([
        'number' => 'INV-COUNTRY-00001',
        'status' => InvoiceStatus::Paid,
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'customer_email' => $customer->email,
        'issued_at' => now()->toDateString(),
        'subtotal_amount' => 100,
        'tax_amount' => 0,
        'total_amount' => 100,
        'currency' => 'EUR',
        'billing_name' => 'Ada Billing',
        'billing_line1' => 'Billing Street 1',
        'billing_city' => 'Gent',
        'billing_postal_code' => '9000',
        'billing_country' => 'DE',
        'custom_properties_snapshot' => [['key' => 'country', 'label' => 'Country', 'value' => 'Germany']],
    ]);

    $html = Livewire::actingAs($customer->user)->test(InvoiceShow::class, ['invoice' => $invoice])->html();

    expect($html)->toContain('<p>Duitsland</p>')
        ->and($html)->toContain('<strong>Country:</strong> Duitsland')
        ->and($html)->not->toContain('Germany');
});

test('a stored country shows as a name in the profile summary rows', function (): void {
    app()->setLocale('nl');
    $definition = CustomerPropertyDefinition::query()->where('key', 'country')->firstOrFail();

    expect(app(CustomerPropertyService::class)->displayValue($definition, 'BE'))->toBe('België');
});

test('a country written as a name in any shipped language resolves to the active locale', function (): void {
    expect(CheckoutCountries::label('Belgium', 'nl'))->toBe('België')
        ->and(CheckoutCountries::label('België', 'en'))->toBe('Belgium')
        ->and(CheckoutCountries::label('Germany', 'nl'))->toBe('Duitsland')
        ->and(CheckoutCountries::label('Atlantis', 'nl'))->toBe('Atlantis');
});
