<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;
use Illuminate\Support\Facades\DB;

function qaCartProduct(int $n): Product
{
    $product = Product::factory()->active()->create(['name' => 'QA Cart Budget '.$n, 'price_amount' => 1000 + $n]);
    ProductImage::query()->create(['product_id' => $product->id, 'path' => 'qa/cart-'.$n.'.jpg', 'sort' => 0]);
    $option = ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'size',
        'label' => 'Size',
        'type' => 'select',
        'is_required' => true,
        'is_active' => true,
        'sort' => 0,
    ]);
    ProductOptionChoice::query()->create(['product_option_id' => $option->id, 'value' => 's', 'label' => 'Small', 'price_adjustment_amount' => 0, 'sort' => 0, 'is_active' => true]);
    ProductOptionChoice::query()->create(['product_option_id' => $option->id, 'value' => 'l', 'label' => 'Large', 'price_adjustment_amount' => 250, 'sort' => 1, 'is_active' => true]);

    return $product;
}

function qaFillCart(int $lines): void
{
    $cart = app(CartService::class);
    for ($n = 1; $n <= $lines; $n++) {
        $cart->add(qaCartProduct($n)->id, 1, ['size' => $n % 2 === 0 ? 'l' : 's']);
    }
}

function qaPageQueries(Closure $request): int
{
    $request();

    $count = 0;
    DB::listen(function () use (&$count): void {
        $count++;
    });
    $request();

    return $count;
}

test('the cart page reads the cart products in a fixed number of queries however many lines the cart has', function (): void {
    qaFillCart(2);
    $two = qaPageQueries(fn () => $this->get('/cart')->assertOk()->assertSee('QA Cart Budget 2'));

    qaFillCart(6); // eight lines now
    $eight = qaPageQueries(fn () => $this->get('/cart')->assertOk()->assertSee('QA Cart Budget 6'));

    expect($eight)->toBe($two);
});

test('the checkout page reads the cart products in a fixed number of queries however many lines the cart has', function (): void {
    qaFillCart(2);
    $two = qaPageQueries(fn () => $this->get('/checkout')->assertOk()->assertSee('QA Cart Budget 2'));

    qaFillCart(6); // eight lines now
    $eight = qaPageQueries(fn () => $this->get('/checkout')->assertOk()->assertSee('QA Cart Budget 6'));

    expect($eight)->toBe($two);
});

test('cart and checkout with six configured lines stay within the page query budget', function (): void {
    qaFillCart(6);

    expect(qaPageQueries(fn () => $this->get('/cart')->assertOk()))->toBeLessThanOrEqual(50)
        ->and(qaPageQueries(fn () => $this->get('/checkout')->assertOk()))->toBeLessThanOrEqual(50);
});

test('priced cart lines keep the option price and drop the adjustment of a deactivated option choice', function (): void {
    qaFillCart(2);
    $cart = app(CartService::class);

    $lines = $cart->pricedLines();
    expect($lines)->toHaveCount(2)
        ->and($lines[1]->unitPrice->amount)->toBe(1002 + 250)
        ->and($lines[1]->optionLabels[0]['display'])->toBe('Large')
        ->and($cart->subtotal()?->amount)->toBe(1001 + 1002 + 250);

    ProductOptionChoice::query()->where('value', 'l')->update(['is_active' => false]);

    $lines = $cart->pricedLines();
    expect($lines)->toHaveCount(2)
        ->and($lines[1]->unitPrice->amount)->toBe(1002)
        ->and($lines[1]->optionLabels)->toBe([])
        ->and($cart->subtotal()?->amount)->toBe(1001 + 1002);
});

test('a cart line is dropped once its product is no longer purchasable', function (): void {
    qaFillCart(3);
    $cart = app(CartService::class);
    $draft = Product::query()->where('name', 'QA Cart Budget 2')->firstOrFail();
    DB::table('products')->where('id', $draft->id)->update(['status' => 'draft']);

    expect($cart->itemCount())->toBe(2)
        ->and(collect($cart->pricedLines())->pluck('label')->all())->toBe(['QA Cart Budget 1', 'QA Cart Budget 3'])
        ->and(collect($cart->lines())->pluck('productId')->all())->not->toContain($draft->id);
});
