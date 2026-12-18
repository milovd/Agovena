<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Http\Livewire\Storefront\DomainSearch;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilitySelection;
use App\Agovena\Catalog\Capabilities\SaveProductCapabilities;
use App\Models\Product;
use App\Models\ProductOption;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * A domain product made in the Admin had no "domain_name" purchase option. Selecting a searched
 * domain then said "Domain selected. Continue with checkout." while the option validator dropped
 * the name, so the line had no quote and the checkout showed an empty cart. From Domains 1.5.0 the
 * Module keeps that option on every domain product.
 */

beforeEach(function (): void {
    skipWhenModuleOlderThan('domains', '1.5.0', 'the domain name option on every domain product');
    installAndEnableModule('domains');
});

function adminDomainProduct(): Product
{
    $product = Product::factory()->active()->create(['name' => 'Domains', 'price_amount' => 1299, 'currency' => 'EUR']);
    $selection = ProductCapabilitySelection::fromProduct($product);
    $selection->enabled = ['domain_registration'];
    $selection->domainRegistrarKey = 'demo-registrar';
    $selection->domainDnsProviderKey = 'demo-dns';
    $selection->domainAllowedTlds = 'test';
    app(SaveProductCapabilities::class)->handle($product, $selection);

    return $product->fresh();
}

it('puts a domain searched on the storefront into the cart of a domain product made in the Admin', function (): void {
    $product = adminDomainProduct();

    $component = Livewire::test(DomainSearch::class)->set('query', 'shop-t1.test')->call('search');
    $component->call('selectDomain', $component->get('result')['requested']['selection_token']);

    $lines = app(CartService::class)->pricedLines();
    expect($lines)->toHaveCount(1)
        ->and($lines[0]->productId)->toBe($product->id)
        ->and($lines[0]->selections['domain_name'] ?? null)->toBe('shop-t1.test')
        ->and($lines[0]->unitPrice->amount)->toBe(1299);
});

it('keeps exactly one active, required domain name option when the capability is saved again', function (): void {
    $product = adminDomainProduct();
    ProductOption::query()->where('product_id', $product->id)->where('key', 'domain_name')->update(['is_active' => false, 'is_required' => false]);

    $selection = ProductCapabilitySelection::fromProduct($product->fresh());
    app(SaveProductCapabilities::class)->handle($product->fresh(), $selection);

    $options = ProductOption::query()->where('product_id', $product->id)->where('key', 'domain_name')->get();
    expect($options)->toHaveCount(1)
        ->and($options[0]->is_active)->toBeTrue()
        ->and($options[0]->is_required)->toBeTrue();
});

it('gives existing domain products the option when the Module migrates', function (): void {
    $product = adminDomainProduct();
    ProductOption::query()->where('product_id', $product->id)->delete();

    $migration = require optionalModuleRoot('domains').'/database/migrations/2026_12_18_120000_add_domain_name_option_to_domain_products.php';
    $migration->up();

    expect(DB::table('product_options')->where('product_id', $product->id)->where('key', 'domain_name')->where('is_active', true)->count())->toBe(1);
});
