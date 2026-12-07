<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Product;
use Livewire\Livewire;

function checkoutCountryOptionTexts(string $html, string $selectId): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $texts = [];

    foreach ((new DOMXPath($document))->query('//select[@id="'.$selectId.'"]/option') as $option) {
        $texts[] = trim($option->textContent);
    }

    return $texts;
}

test('a guest checkout does not preselect a country and asks for one', function (string $locale, string $prompt): void {
    app()->setLocale($locale);
    $product = Product::factory()->active()->create(['price_amount' => 800]);
    app(CartService::class)->add($product->id, 1);

    $component = Livewire::test(CheckoutPage::class)
        ->assertSet('billing_country', '')
        ->assertSet('shipping_country', '');

    $options = checkoutCountryOptionTexts($component->html(), 'billing_country');

    expect($options[0])->toBe($prompt)
        ->and(count($options))->toBe(251);
})->with([['en', 'Select a country'], ['nl', 'Kies een land']]);

test('a guest cannot continue from details without choosing a country', function (): void {
    $product = Product::factory()->active()->create(['price_amount' => 800]);
    app(CartService::class)->add($product->id, 1);

    Livewire::test(CheckoutPage::class)
        ->set('customer_name', 'Ada Guest')
        ->set('customer_email', 'ada@example.com')
        ->set('billing_name', 'Ada Guest')
        ->set('billing_line1', 'Keizersgracht 1')
        ->set('billing_city', 'Amsterdam')
        ->set('billing_postal_code', '1015 CJ')
        ->call('continueStep')
        ->assertHasErrors(['billing_country']);
});

test('a customer with a saved address keeps that country in checkout', function (): void {
    $customer = Customer::factory()->create();
    CustomerAddress::factory()->create([
        'customer_id' => $customer->id,
        'country' => 'BE',
        'is_default_billing' => true,
    ]);
    $product = Product::factory()->active()->create(['price_amount' => 800]);
    app(CartService::class)->add($product->id, 1);

    Livewire::actingAs($customer->user)
        ->test(CheckoutPage::class)
        ->assertSet('billing_country', 'BE');
});

test('a saved address with a retired country code selects the current country in checkout', function (): void {
    $customer = Customer::factory()->create();
    CustomerAddress::factory()->create([
        'customer_id' => $customer->id,
        'country' => 'UK',
        'is_default_billing' => true,
    ]);
    $product = Product::factory()->active()->create(['price_amount' => 800]);
    app(CartService::class)->add($product->id, 1);

    Livewire::actingAs($customer->user)
        ->test(CheckoutPage::class)
        ->assertSet('billing_country', 'GB');
});
