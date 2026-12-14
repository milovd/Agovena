<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\ListStorefrontCategories;
use App\Agovena\Catalog\SuggestStorefrontProducts;
use App\Agovena\Operations\SchedulerHealth;
use App\Livewire\Admin\Products\Edit;
use App\Livewire\Admin\Products\Index;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * A product whose encrypted capability config cannot be read, for example after an APP_KEY change.
 */
function productWithUnreadableConfig(string $name, ?Category $category = null): Product
{
    $product = Product::factory()->active()->create([
        'name' => $name,
        'category_id' => $category?->id,
    ]);
    $capability = $product->capabilities()->create(['capability' => 'physical', 'config' => ['weight' => 1]]);
    DB::table('product_capabilities')->where('id', $capability->id)->update(['config_encrypted' => 'invalid-ciphertext']);

    return $product;
}

test('a product with unreadable capability config is not listed on home, category or search', function () {
    $category = Category::factory()->create(['is_active' => true]);
    Product::factory()->active()->create(['name' => 'Readable Widget', 'category_id' => $category->id]);
    $broken = productWithUnreadableConfig('Broken Widget', $category);

    $this->get(route('storefront.product', $broken->slug))->assertNotFound();

    foreach ([
        route('storefront.home'),
        route('storefront.category', $category->slug),
        route('storefront.home', ['q' => 'Widget']),
    ] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('Readable Widget')
            ->assertDontSee('Broken Widget')
            ->assertDontSee('/products/'.$broken->slug);
    }
});

test('instant search and the public api skip a product with unreadable capability config', function () {
    Product::factory()->active()->create(['name' => 'Readable Widget']);
    productWithUnreadableConfig('Broken Widget');

    expect(app(SuggestStorefrontProducts::class)->handle('Widget')->pluck('name')->all())->toBe(['Readable Widget']);

    $names = collect($this->getJson('/api/v1/products')->assertOk()->json('data'))->pluck('name')->all();
    expect($names)->toContain('Readable Widget')->not->toContain('Broken Widget');
});

test('category product counts ignore a product with unreadable capability config', function () {
    $category = Category::factory()->create(['is_active' => true]);
    productWithUnreadableConfig('Broken Widget', $category);

    $listed = app(ListStorefrontCategories::class)->handle(onlyWithProducts: true);

    expect($listed->pluck('id')->all())->not->toContain($category->id);
});

test('related products do not link to a product with unreadable capability config', function () {
    $category = Category::factory()->create(['is_active' => true]);
    $shown = Product::factory()->active()->create(['name' => 'Main Widget', 'category_id' => $category->id]);
    $broken = productWithUnreadableConfig('Broken Widget', $category);

    $this->get(route('storefront.product', $shown->slug))->assertOk()
        ->assertDontSee('/products/'.$broken->slug);
});

test('the storefront lists products without one query per product', function () {
    $category = Category::factory()->create(['is_active' => true]);
    foreach (range(1, 3) as $i) {
        productWithUnreadableConfig('Broken '.$i, $category);
    }
    $count = function () use ($category): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('storefront.category', $category->slug))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $count();
    $few = $count();
    foreach (range(4, 12) as $i) {
        productWithUnreadableConfig('Broken '.$i, $category);
    }

    $count();

    expect($count())->toBe($few);
});

test('a cart line for a product that became unreadable is removed with a message instead of an error', function () {
    $product = Product::factory()->active()->create(['name' => 'Soon Broken']);
    $capability = $product->capabilities()->create(['capability' => 'physical', 'config' => ['weight' => 1]]);
    app(CartService::class)->add($product->id, 1, []);
    DB::table('product_capabilities')->where('id', $capability->id)->update(['config_encrypted' => 'invalid-ciphertext']);

    $this->get(route('storefront.cart'))->assertOk()
        ->assertDontSee('Soon Broken')
        ->assertSee(__('storefront.flash.unavailable_removed'));
});

test('admin product list flags a product with unreadable capability config', function () {
    productWithUnreadableConfig('Broken Widget');
    Product::factory()->active()->create(['name' => 'Readable Widget']);

    Livewire::actingAs($this->createStaff())
        ->test(Index::class)
        ->assertSee(__('admin.products.unreadable_config.badge'))
        ->assertSeeText('Broken Widget');
});

test('admin product page explains unreadable capability config and what to do', function () {
    $product = productWithUnreadableConfig('Broken Widget');

    Livewire::actingAs($this->createStaff())
        ->test(Edit::class, ['product' => $product])
        ->assertSee(__('admin.products.unreadable_config.title'))
        ->assertSee(__('admin.products.unreadable_config.body'));
});

test('admin product page shows no warning for a readable product', function () {
    $product = Product::factory()->active()->create();
    $product->capabilities()->create(['capability' => 'physical', 'config' => ['weight' => 1]]);

    Livewire::actingAs($this->createStaff())
        ->test(Edit::class, ['product' => $product])
        ->assertDontSee(__('admin.products.unreadable_config.title'));
});

test('doctor warns with the number of products whose capability config is unreadable', function () {
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));
    productWithUnreadableConfig('Broken One');
    productWithUnreadableConfig('Broken Two');

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__('installer.checks.unreadable_product_config'))
        ->expectsOutputToContain('2 product(s)')
        ->assertSuccessful();
});

/**
 * Number of queries in $callback that read the stored capability config of every product.
 */
function unreadableConfigScans(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    return count(array_filter(
        $queries,
        static fn (array $entry): bool => str_contains($entry['query'], 'config_encrypted')
            && preg_match('/from [`"]product_capabilities[`"]/', $entry['query']) === 1
            && ! str_contains($entry['query'], 'exists'),
    ));
}

test('several listing queries in one request read the capability config once', function () {
    Product::factory()->active()->create(['name' => 'Readable Widget']);
    productWithUnreadableConfig('Broken Widget');
    $registry = app(ProductCapabilityRegistry::class);

    $scans = unreadableConfigScans(function () use ($registry): void {
        foreach (range(1, 5) as $_) {
            $registry->constrainToAvailable(Product::query()->active())->get();
        }
        $registry->unreadableProductIds();
    });

    expect($scans)->toBe(1);
});

test('a full storefront page reads the capability config once', function () {
    Product::factory()->active()->create(['name' => 'Readable Widget']);
    productWithUnreadableConfig('Broken Widget');

    $scans = unreadableConfigScans(fn () => $this->get(route('storefront.home'))->assertOk());

    expect($scans)->toBeLessThanOrEqual(1);
});

test('a product that breaks or is repaired between two requests appears and disappears correctly', function () {
    $product = Product::factory()->active()->create(['name' => 'Flaky Widget']);
    $capability = $product->capabilities()->create(['capability' => 'physical', 'config' => ['weight' => 1]]);
    $names = fn (): array => app(ProductCapabilityRegistry::class)
        ->constrainToAvailable(Product::query()->active())->pluck('name')->all();

    expect($names())->toBe(['Flaky Widget']);

    // A new request: the scoped memo is dropped, as the container does between requests and jobs.
    DB::table('product_capabilities')->where('id', $capability->id)->update(['config_encrypted' => 'invalid-ciphertext']);
    app()->forgetScopedInstances();
    expect($names())->toBe([]);

    $capability->refresh()->update(['config' => ['weight' => 2]]);
    app()->forgetScopedInstances();
    expect($names())->toBe(['Flaky Widget']);
});

test('saving or deleting a capability inside a request drops the memoized result', function () {
    $product = Product::factory()->active()->create(['name' => 'Flaky Widget']);
    $capability = $product->capabilities()->create(['capability' => 'physical', 'config' => ['weight' => 1]]);
    $registry = app(ProductCapabilityRegistry::class);

    expect($registry->unreadableProductIds())->toBe([]);

    DB::table('product_capabilities')->where('id', $capability->id)->update(['config_encrypted' => 'invalid-ciphertext']);
    $capability->refresh()->touch();
    // touch() does not fire saved without changes; force the write path the Admin uses.
    $capability->forceFill(['capability' => 'physical'])->save();
    app()->forgetScopedInstances();
    expect($registry->unreadableProductIds())->toBe([$product->id]);

    $capability->delete();
    expect($registry->unreadableProductIds())->toBe([]);
});
