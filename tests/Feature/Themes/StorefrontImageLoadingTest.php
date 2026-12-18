<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Livewire\Storefront\CartPage;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Parse the <img> tags of a rendered page into attribute maps.
 *
 * @return list<array<string, string>>
 */
function renderedImages(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

    $images = [];
    foreach ($document->getElementsByTagName('img') as $img) {
        $attributes = [];
        foreach ($img->attributes ?? [] as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        $images[] = $attributes;
    }

    return $images;
}

/**
 * @return list<array<string, string>>
 */
function imagesInside(string $html, string $class): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    $images = [];
    foreach ($xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]//img") ?: [] as $img) {
        $attributes = [];
        foreach ($img->attributes ?? [] as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        $images[] = $attributes;
    }

    return $images;
}

function storefrontFixtureWithImages(): void
{
    Storage::fake('public');
    foreach (['categories/hats.jpg', 'products/one.jpg', 'products/two.jpg', 'products/three.jpg'] as $path) {
        Storage::disk('public')->put($path, 'img-bytes');
    }

    $category = Category::factory()->create(['name' => 'Hats', 'image_path' => 'categories/hats.jpg']);
    foreach (['one', 'two', 'three'] as $slug) {
        Product::factory()->active()->create([
            'name' => 'Product '.$slug,
            'category_id' => $category->id,
            'image_path' => 'products/'.$slug.'.jpg',
        ]);
    }
}

test('category menu thumbnails in the header load lazily and reserve their size', function (): void {
    storefrontFixtureWithImages();

    $html = $this->get('/login')->assertOk()->getContent();
    $thumbs = imagesInside($html, 'store-cats__thumb');

    // Desktop mega menu and mobile drawer each render the category image.
    expect($thumbs)->toHaveCount(2);
    foreach ($thumbs as $thumb) {
        expect($thumb)->toMatchArray([
            'loading' => 'lazy',
            'decoding' => 'async',
            'width' => '36',
            'height' => '36',
        ]);
    }
});

test('the only eager image on a page without a hero is the brand logo', function (): void {
    storefrontFixtureWithImages();

    $html = $this->get('/login')->assertOk()->getContent();

    $eager = array_values(array_filter(
        renderedImages($html),
        fn (array $img): bool => ($img['loading'] ?? 'eager') !== 'lazy',
    ));

    // The sign-in panel photo is in view at once, so it is not lazy, but it waits for the form:
    // low fetch priority and no preload. Everything else that loads eagerly is the logo.
    [$panel, $other] = collect($eager)->partition(
        fn (array $img): bool => str_contains($img['class'] ?? '', 'store-auth-panel__img'),
    );

    expect($other->values()->all())->toHaveCount(1)
        ->and($other->first()['class'] ?? '')->toContain('store-brand__logo')
        ->and($panel)->toHaveCount(1)
        ->and($panel->first()['fetchpriority'] ?? '')->toBe('low')
        ->and($html)->not->toContain('rel="preload" as="image"');
});

test('footer logo loads lazily and reserves its size', function (): void {
    $html = $this->get('/login')->assertOk()->getContent();
    $footer = imagesInside($html, 'store-footer');

    expect($footer)->not->toBeEmpty();
    foreach ($footer as $img) {
        expect($img)->toMatchArray(['loading' => 'lazy', 'decoding' => 'async', 'width' => '40', 'height' => '40']);
    }
});

test('product cards on the home page load lazily with async decoding', function (): void {
    storefrontFixtureWithImages();

    $html = $this->get('/')->assertOk()->getContent();
    $cards = imagesInside($html, 'store-product-card__media');

    expect($cards)->not->toBeEmpty();
    foreach ($cards as $img) {
        expect($img)->toMatchArray(['loading' => 'lazy', 'decoding' => 'async']);
    }
});

test('the first product photo of a category page is the priority image and the rest stay lazy', function (): void {
    storefrontFixtureWithImages();
    $category = Category::query()->firstOrFail();

    $html = $this->get(route('storefront.category', $category->slug))->assertOk()->getContent();
    $cards = imagesInside($html, 'store-product-card__media');

    expect($cards)->toHaveCount(3)
        ->and($cards[0])->toMatchArray(['loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async'])
        ->and($cards[1]['loading'])->toBe('lazy')
        ->and($cards[2]['loading'])->toBe('lazy')
        ->and($cards[1]['fetchpriority'])->toBe('auto');
});

test('cart line photos load lazily', function (): void {
    storefrontFixtureWithImages();
    app(CartService::class)->add(Product::query()->firstOrFail()->id, 1);

    $html = Livewire::test(CartPage::class)->html();
    $lines = imagesInside($html, 'store-cart-line__media');

    expect($lines)->not->toBeEmpty();
    foreach ($lines as $img) {
        expect($img)->toMatchArray(['loading' => 'lazy', 'decoding' => 'async']);
    }
});

test('the product page keeps its main photo eager with high priority', function (): void {
    storefrontFixtureWithImages();
    $product = Product::query()->firstOrFail();

    $html = $this->get(route('storefront.product', $product->slug))->assertOk()->getContent();
    $main = imagesInside($html, 'store-product__media');

    expect($main)->toHaveCount(1)
        ->and($main[0])->toMatchArray(['loading' => 'eager', 'fetchpriority' => 'high']);
});
