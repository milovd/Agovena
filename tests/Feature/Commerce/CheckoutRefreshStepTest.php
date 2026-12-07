<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Checkout\CheckoutStep;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Agovena\Physical\Models\ShippingMethod;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

/**
 * A refresh (full page load) of /checkout?step=payment rebuilds the component without the
 * steps the visitor completed. The page must then agree with its URL: stay on the step when
 * the stored details allow it, otherwise go back to the first step that is still open.
 */
function refreshCustomerWithAddress(): User
{
    $user = User::factory()->create();
    $customer = Customer::query()->where('user_id', $user->id)->firstOrFail();
    CustomerAddress::factory()->create([
        'customer_id' => $customer->id,
        'name' => $customer->name,
        'line1' => 'Keizersgracht 1',
        'city' => 'Amsterdam',
        'postal_code' => '1015 CJ',
        'country' => 'NL',
        'is_default_billing' => true,
    ]);

    return $user;
}

function refreshDigitalCart(): void
{
    $product = Product::factory()->active()->create(['price_amount' => 1200]);
    app(CartService::class)->add($product->id, 1);
}

test('a customer with complete details stays on the payment step after a refresh', function () {
    refreshDigitalCart();

    Livewire::actingAs(refreshCustomerWithAddress())
        ->withQueryParams(['step' => 'payment'])
        ->test(CheckoutPage::class)
        ->assertSet('step', CheckoutStep::Payment->value)
        ->assertSet('completedSteps', [CheckoutStep::Details->value])
        ->assertSee(__('storefront.checkout.hosted_payment_note'));
});

test('a guest refreshing the payment step is sent back to the first step', function () {
    refreshDigitalCart();

    Livewire::withQueryParams(['step' => 'payment'])
        ->test(CheckoutPage::class)
        ->assertRedirect(route('storefront.checkout'));
});

test('a customer without a saved address is sent back to the first step', function () {
    refreshDigitalCart();
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->withQueryParams(['step' => 'payment'])
        ->test(CheckoutPage::class)
        ->assertRedirect(route('storefront.checkout'));
});

test('an unknown step in the URL is replaced by the first step', function () {
    refreshDigitalCart();

    Livewire::withQueryParams(['step' => 'nonsense'])
        ->test(CheckoutPage::class)
        ->assertRedirect(route('storefront.checkout'));
});

test('the finish step in the URL lands on payment when the details are complete', function () {
    refreshDigitalCart();

    Livewire::actingAs(refreshCustomerWithAddress())
        ->withQueryParams(['step' => 'review'])
        ->test(CheckoutPage::class)
        ->assertRedirect(route('storefront.checkout', ['step' => 'payment']));
});

test('the first step needs no correction', function () {
    refreshDigitalCart();

    Livewire::withQueryParams(['step' => 'details'])
        ->test(CheckoutPage::class)
        ->assertNoRedirect()
        ->assertSet('step', CheckoutStep::Details->value);
});

test('a refresh on payment with a physical cart returns to delivery until a shipping method is chosen', function () {
    installAndEnableModule('shipping');
    app(SyncRegisteredPermissions::class)(force: true);
    ShippingMethod::query()->create([
        'name' => 'Standard',
        'code' => 'standard-refresh',
        'type' => ShippingMethodType::Flat,
        'config' => ['amount' => 495],
        'currency' => 'EUR',
        'is_active' => true,
        'sort' => 1,
    ]);
    $product = Product::factory()->active()->create(['price_amount' => 2500]);
    app(ProductCapabilityManager::class)->enable($product, 'physical');
    app(ProductCapabilityManager::class)->enable($product, 'shippable', ['weight_grams' => 400]);
    app(CartService::class)->add($product->id, 1);

    Livewire::actingAs(refreshCustomerWithAddress())
        ->withQueryParams(['step' => 'payment'])
        ->test(CheckoutPage::class)
        ->assertRedirect(route('storefront.checkout', ['step' => 'delivery']));
});
