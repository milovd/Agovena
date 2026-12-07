<?php

declare(strict_types=1);

use Agovena\Modules\DigitalDelivery\DigitalSecretFulfillmentService;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Checkout\CheckoutStep;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Events\OrderPlacing;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Checkout must never fail silently: a refusal from the order placement that is not
 * attached to a visible field still has to reach the customer on the payment step.
 */
function checkoutOnPaymentStep(): Testable
{
    return Livewire::test(CheckoutPage::class)
        ->set('customer_name', 'Ada Guest')
        ->set('customer_email', 'ada@example.com')
        ->set('billing_name', 'Ada Guest')
        ->set('billing_line1', 'Keizersgracht 1')
        ->set('billing_city', 'Amsterdam')
        ->set('billing_postal_code', '1015 CJ')
        ->set('billing_country', 'NL')
        ->call('continueStep')
        ->assertSet('step', CheckoutStep::Payment->value);
}

test('checkout shows an order refusal that is not tied to a visible field', function () {
    $product = Product::factory()->active()->create(['price_amount' => 1500]);
    app(CartService::class)->add($product->id, 1);
    Event::listen(OrderPlacing::class, static function (): void {
        throw ValidationException::withMessages(['product' => 'This product cannot be ordered right now.']);
    });

    $before = Order::query()->count();

    checkoutOnPaymentStep()
        ->call('placeOrder')
        ->assertNoRedirect()
        ->assertSee('This product cannot be ordered right now.')
        ->assertSeeHtml('role="alert"')
        ->assertSet('step', CheckoutStep::Payment->value);

    expect(Order::query()->count())->toBe($before);
});

test('checkout keeps showing refusals attached to a visible field in place', function () {
    $product = Product::factory()->active()->create(['price_amount' => 1500]);
    app(CartService::class)->add($product->id, 1);
    Event::listen(OrderPlacing::class, static function (): void {
        throw ValidationException::withMessages(['cart' => 'Your cart changed, please review it.']);
    });

    checkoutOnPaymentStep()
        ->call('placeOrder')
        ->assertSee('Your cart changed, please review it.')
        ->assertSeeHtml('role="alert"');
});

test('checkout shows an empty digital code pool instead of failing silently', function () {
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);
    $product = Product::factory()->active()->create(['price_amount' => 1500, 'name' => 'Pool License']);
    app(ProductCapabilityManager::class)->enable($product, 'digital_secret', ['source' => 'pool']);
    app(CartService::class)->add($product->id, 1);
    expect(app(DigitalSecretFulfillmentService::class)->availableCount($product->id))->toBe(0);

    $before = Order::query()->count();

    checkoutOnPaymentStep()
        ->call('placeOrder')
        ->assertNoRedirect()
        ->assertSee(__('digital-delivery::errors.pool_exhausted', ['product' => 'Pool License']))
        ->assertSeeHtml('role="alert"');

    expect(Order::query()->count())->toBe($before);
});

test('checkout shows the empty pool message in Dutch as well', function () {
    app()->setLocale('nl');
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);
    $product = Product::factory()->active()->create(['price_amount' => 1500, 'name' => 'Pool License']);
    app(ProductCapabilityManager::class)->enable($product, 'digital_secret', ['source' => 'pool']);
    app(CartService::class)->add($product->id, 1);

    checkoutOnPaymentStep()
        ->call('placeOrder')
        ->assertSee('Er zijn momenteel niet genoeg codes beschikbaar voor Pool License.');
});
