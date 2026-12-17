<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Per-request budget for the reads every page repeats: settings, package state and the cache
 * store. Each page is requested as a fresh request scope (as in PHP-FPM, a queue job or an
 * Octane request), so nothing remembered by an earlier request hides a lookup.
 * SQL is matched for both identifier quotings: SQLite uses "name", MariaDB `name`.
 */

/**
 * @return array{total: int, settings: int, cache: int, settings_cache: int, modules: int, extensions: int}
 */
function requestReads(Closure $request): array
{
    app()->forgetScopedInstances();

    $reads = ['total' => 0, 'settings' => 0, 'cache' => 0, 'settings_cache' => 0, 'modules' => 0, 'extensions' => 0];
    $patterns = [
        'settings' => '/from ["`]settings["`]/',
        'cache' => '/from ["`]cache["`]/',
        'modules' => '/from ["`]agovena_modules["`]/',
        // Enabled-state reads only; install-state questions (isInstalled) are not memoized.
        'extensions' => '/from ["`]agovena_extensions["`].*["`]enabled["`]/',
    ];
    DB::listen(function ($query) use (&$reads, $patterns): void {
        $reads['total']++;
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $query->sql) === 1) {
                $reads[$name]++;
            }
        }
    });

    // Settings and the maintenance state no longer go through the cache store at all.
    Event::listen([CacheHit::class, CacheMissed::class], function (object $event) use (&$reads): void {
        if (str_starts_with($event->key, 'agovena.settings.') || $event->key === 'agovena.maintenance.state') {
            $reads['settings_cache']++;
        }
    });

    /** @var TestResponse $response */
    $response = $request();
    $response->assertOk();

    return $reads;
}

/**
 * @param  array{total: int, settings: int, cache: int, settings_cache: int, modules: int, extensions: int}  $reads
 */
function expectWithinRequestBudget(array $reads, int $total, int $cache, string $page): void
{
    expect($reads['settings'])->toBeLessThanOrEqual(1, $page.': settings queries')
        ->and($reads['settings_cache'])->toBe(0, $page.': settings read from the cache store')
        ->and($reads['cache'])->toBeLessThanOrEqual($cache, $page.': cache store lookups')
        ->and($reads['modules'])->toBeLessThanOrEqual(1, $page.': agovena_modules queries')
        ->and($reads['extensions'])->toBeLessThanOrEqual(1, $page.': agovena_extensions enabled-state queries')
        ->and($reads['total'])->toBeLessThanOrEqual($total, $page.': all queries');
}

beforeEach(function (): void {
    config(['cache.default' => 'database']);
    installAndEnableModules(['digital-delivery', 'downloads', 'events']);
});

test('storefront pages read settings and package state once per request within the query budget', function (string $page, int $budget, int $cache): void {
    $category = Category::factory()->create(['slug' => 'qa-budget-category']);
    $product = Product::factory()->active()->create(['slug' => 'qa-budget-product', 'category_id' => $category->id, 'price_amount' => 1500]);

    $uri = match ($page) {
        'home' => '/',
        'product' => '/products/'.$product->slug,
        'category' => '/categories/'.$category->slug,
        'cart' => '/cart',
        'checkout' => '/checkout',
    };
    if ($page === 'checkout') {
        app(CartService::class)->add($product->id, 1);
    }

    expectWithinRequestBudget(requestReads(fn () => $this->get($uri)), $budget, $cache, $page);
})->with([
    // [page, all queries, cache store lookups]; measured 19/1, 20/1, 20/1, 10/0, 45/2. Before PERF1 each page also did 55 to 57 settings lookups.
    ['home', 24, 1],
    ['product', 25, 1],
    ['category', 25, 1],
    ['cart', 14, 1],
    ['checkout', 55, 3],
]);

test('admin pages read settings and package state once per request within the query budget', function (string $page, int $budget, int $cache): void {
    $this->actingAs($this->createStaff());

    expectWithinRequestBudget(requestReads(fn () => $this->get($page)), $budget, $cache, $page);
})->with([
    // measured 39/2 and 18/1.
    ['/admin', 48, 3],
    ['/admin/orders', 24, 3],
]);
