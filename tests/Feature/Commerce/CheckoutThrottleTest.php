<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Checkout\CheckoutStep;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function throttledCheckoutOnPaymentStep(): Testable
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

beforeEach(function (): void {
    $product = Product::factory()->active()->create(['price_amount' => 1500]);
    app(CartService::class)->add($product->id, 1);
});

test('placing orders is limited per session and IP and every attempt counts', function () {
    $checkout = throttledCheckoutOnPaymentStep();

    foreach (range(1, 10) as $attempt) {
        // Incomplete details fail validation, but still count as an attempt.
        $checkout->set('customer_email', '')->call('placeOrder')->assertHasErrors('customer_email');
    }

    $before = Order::query()->count();
    $checkout->set('customer_email', 'ada@example.com')
        ->call('placeOrder')
        ->assertNoRedirect()
        ->assertSee('Too many attempts.');

    expect(Order::query()->count())->toBe($before);
});

test('placing orders is limited per IP across sessions within an hour', function () {
    // Default: 60 attempts per IP per hour, so six sessions of ten attempts each.
    foreach (range(1, 6) as $session) {
        session()->migrate(true);
        $checkout = throttledCheckoutOnPaymentStep();
        foreach (range(1, 10) as $attempt) {
            $checkout->set('customer_email', '')->call('placeOrder')->assertHasErrors('customer_email');
        }
    }

    session()->migrate(true);
    $before = Order::query()->count();
    throttledCheckoutOnPaymentStep()
        ->call('placeOrder')
        ->assertNoRedirect()
        ->assertSee('Too many attempts.');

    expect(Order::query()->count())->toBe($before);
});

test('the per IP checkout limit is configurable', function () {
    config(['agovena.security.checkout_ip_limit_per_hour' => 20]);

    foreach (range(1, 2) as $session) {
        session()->migrate(true);
        $checkout = throttledCheckoutOnPaymentStep();
        foreach (range(1, 10) as $attempt) {
            $checkout->set('customer_email', '')->call('placeOrder')->assertHasErrors('customer_email');
        }
    }

    session()->migrate(true);
    throttledCheckoutOnPaymentStep()
        ->call('placeOrder')
        ->assertNoRedirect()
        ->assertSee('Too many attempts.');
});

test('the default per IP limit still lets a third session order', function () {
    foreach (range(1, 3) as $session) {
        session()->migrate(true);
        $checkout = throttledCheckoutOnPaymentStep();
        foreach (range(1, 10) as $attempt) {
            $checkout->set('customer_email', '')->call('placeOrder');
        }
    }

    session()->migrate(true);
    throttledCheckoutOnPaymentStep()
        ->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect();
});

test('a new session from the same IP can still place an order after one session hits its limit', function () {
    $checkout = throttledCheckoutOnPaymentStep();
    foreach (range(1, 10) as $attempt) {
        $checkout->set('customer_email', '')->call('placeOrder');
    }

    session()->migrate(true);
    throttledCheckoutOnPaymentStep()
        ->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect();
});

test('applying coupons is limited per session and IP', function () {
    DiscountCode::query()->create([
        'code' => 'REAL10',
        'type' => 'percent',
        'value' => 10,
        'is_active' => true,
    ]);
    $checkout = throttledCheckoutOnPaymentStep();

    foreach (range(1, 10) as $attempt) {
        $checkout->set('coupon_code', 'GUESS'.$attempt)->call('applyCoupon')->assertHasErrors('discount_code');
    }

    $checkout->set('coupon_code', 'REAL10')
        ->call('applyCoupon')
        ->assertHasErrors('discount_code')
        ->assertSet('applied_coupon_code', '')
        ->assertSee('Too many attempts.');
});
