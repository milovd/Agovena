<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Models\Product;

test('checkout page load limit remains ten per minute by default', function (): void {
    $product = Product::factory()->active()->create();
    app(CartService::class)->add($product->id, 1);

    foreach (range(1, 10) as $request) {
        $this->get('/checkout')->assertOk();
    }

    $this->get('/checkout')->assertTooManyRequests();
});

test('checkout page load limit can be raised for a shared IP', function (): void {
    config(['agovena.security.checkout_page_limit_per_minute' => 12]);

    $product = Product::factory()->active()->create();
    app(CartService::class)->add($product->id, 1);

    foreach (range(1, 12) as $request) {
        $this->get('/checkout')->assertOk();
    }

    $this->get('/checkout')->assertTooManyRequests();
});
