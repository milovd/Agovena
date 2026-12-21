<?php

declare(strict_types=1);

use App\Enums\ProductOptionType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionChoice;

/**
 * Reads the storefront breadcrumb of a response as its visible steps and their links.
 *
 * @return list<array{label: string, href: ?string}>
 */
function storefrontTrail(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($document);
    $nav = $xpath->query('//nav[contains(@class, "store-breadcrumbs")]')->item(0);
    expect($nav)->not->toBeNull();

    $steps = [];
    foreach ($xpath->query('./a | ./span[not(@aria-hidden)]', $nav) as $node) {
        $steps[] = [
            'label' => trim($node->textContent),
            'href' => $node instanceof DOMElement && $node->hasAttribute('href') ? $node->getAttribute('href') : null,
        ];
    }

    return $steps;
}

function nestedCategoryProduct(): Product
{
    $root = Category::factory()->create(['name' => 'Departments', 'slug' => 'departments']);
    $middle = Category::factory()->create(['name' => 'Computing', 'slug' => 'computing', 'parent_id' => $root->id]);
    $leaf = Category::factory()->create(['name' => 'Servers', 'slug' => 'servers', 'parent_id' => $middle->id]);

    $product = Product::factory()->active()->create([
        'name' => 'Trail server',
        'slug' => 'trail-server',
        'category_id' => $leaf->id,
        'price_amount' => 1000,
        'currency' => 'EUR',
    ]);
    $option = ProductOption::query()->create([
        'product_id' => $product->id,
        'key' => 'location',
        'label' => 'Location',
        'type' => ProductOptionType::Select,
        'is_required' => true,
        'is_active' => true,
        'sort' => 1,
        'price_adjustment_amount' => 0,
        'constraints' => [],
    ]);
    ProductOptionChoice::query()->create([
        'product_option_id' => $option->id,
        'value' => 'ams',
        'label' => 'Amsterdam',
        'price_adjustment_amount' => 0,
        'sort' => 1,
        'is_active' => true,
    ]);

    return $product;
}

test('the product configuration breadcrumb is the full trail with every parent category', function (): void {
    $product = nestedCategoryProduct();

    $trail = storefrontTrail($this->get(route('storefront.product.configure', $product->slug))->assertOk()->getContent());

    expect(array_column($trail, 'label'))->toBe([
        __('storefront.nav.home'),
        'Departments',
        'Computing',
        'Servers',
        'Trail server',
        __('storefront.product.configure_breadcrumb'),
    ])
        ->and(array_column($trail, 'href'))->toBe([
            route('storefront.home'),
            route('storefront.category', 'departments'),
            route('storefront.category', 'departments/computing'),
            route('storefront.category', 'departments/computing/servers'),
            route('storefront.product', 'trail-server'),
            null,
        ]);
});

test('the product page and the configuration page share the same trail up to the product', function (): void {
    $product = nestedCategoryProduct();

    $show = storefrontTrail($this->get(route('storefront.product', $product->slug))->assertOk()->getContent());
    $configure = storefrontTrail($this->get(route('storefront.product.configure', $product->slug))->getContent());

    expect(array_slice($configure, 0, 5))->toHaveCount(5)
        ->and(array_column(array_slice($configure, 0, 4), 'label'))->toBe(array_column(array_slice($show, 0, 4), 'label'))
        ->and(end($show)['label'])->toBe('Trail server')
        ->and(end($show)['href'])->toBeNull();
});

test('a product without a category keeps a short trail and still reaches the configuration step', function (): void {
    $product = nestedCategoryProduct();
    $product->forceFill(['category_id' => null])->save();

    $trail = storefrontTrail($this->get(route('storefront.product.configure', $product->slug))->assertOk()->getContent());

    expect(array_column($trail, 'label'))->toBe([
        __('storefront.nav.home'),
        'Trail server',
        __('storefront.product.configure_breadcrumb'),
    ]);
});

test('the category page lists its parent categories before the category itself', function (): void {
    nestedCategoryProduct();

    $trail = storefrontTrail($this->get(route('storefront.category', 'departments/computing/servers'))->assertOk()->getContent());

    expect(array_column($trail, 'label'))->toBe([__('storefront.nav.home'), 'Departments', 'Computing', 'Servers'])
        ->and(end($trail)['href'])->toBeNull();
});
