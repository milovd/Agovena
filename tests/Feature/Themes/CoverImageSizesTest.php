<?php

declare(strict_types=1);

use App\Agovena\Media\ImageVariants;
use App\Agovena\Theme\ThemeManager;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Default Theme photos fill their box with object-fit: cover. A photo wider than its box is shown at the
 * box height, so `sizes` must grow with the photo's aspect ratio or the browser picks a soft candidate.
 */

beforeEach(function () {
    Storage::fake('public');
});

function coverPhoto(string $path, int $width, int $height): string
{
    Storage::disk('public')->putFileAs(dirname($path), UploadedFile::fake()->image(basename($path), $width, $height), basename($path));
    app(ImageVariants::class)->generate($path);

    return $path;
}

function coverProduct(string $slug, array $photos, ?Category $category = null): Product
{
    $category ??= Category::query()->firstOrCreate(['slug' => 'cover-shelf'], ['name' => 'Cover shelf', 'is_active' => true]);
    $product = Product::factory()->active()->create(['name' => 'Cover '.$slug, 'slug' => $slug, 'image_path' => $photos[0], 'category_id' => $category->id]);
    foreach ($photos as $sort => $path) {
        ProductImage::query()->create(['product_id' => $product->id, 'path' => $path, 'sort' => $sort + 1]);
    }

    return $product;
}

/** @return array<string, string> sizes per class of the first matching img */
function coverSizesByClass(string $html, array $queries): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $found = [];
    foreach ($queries as $label => $query) {
        $node = $xpath->query($query)->item(0);
        $found[$label] = $node instanceof DOMElement ? $node->getAttribute('sizes') : '';
    }

    return $found;
}

test('product cards widen their sizes for a landscape photo in the configured card ratio', function () {
    coverProduct('cover-tee', [coverPhoto('products/cover/tee.jpg', 1400, 1000)]);

    $square = coverSizesByClass($this->get('/categories/cover-shelf')->assertOk()->getContent(), [
        'card' => '//div[contains(@class,"store-product-card__media")]/img',
    ]);
    app(ThemeManager::class)->config()->set('catalog.image_ratio', '3/4');
    app(ThemeManager::class)->config()->set('catalog.products_per_row', '3');
    $portrait = coverSizesByClass($this->get('/categories/cover-shelf')->assertOk()->getContent(), [
        'card' => '//div[contains(@class,"store-product-card__media")]/img',
    ]);

    expect($square['card'])->toBe('(min-width: 76rem) calc(276px * 1.4), (min-width: 960px) calc(calc((100vw - 6rem) / 4) * 1.4), (min-width: 640px) calc(50vw * 1.4), calc(100vw * 1.4)')
        // A 3:4 card box is taller, so the same 7:5 photo is shown even wider; three cards per row are wider too.
        ->and($portrait['card'])->toBe('(min-width: 76rem) calc(374px * 1.867), (min-width: 960px) calc(calc((100vw - 5rem) / 3) * 1.867), (min-width: 640px) calc(50vw * 1.867), calc(100vw * 1.867)');
});

test('a portrait product photo keeps the card width as sizes', function () {
    coverProduct('cover-poster', [coverPhoto('products/cover/poster.jpg', 1000, 1400)]);

    $sizes = coverSizesByClass($this->get('/categories/cover-shelf')->assertOk()->getContent(), [
        'card' => '//div[contains(@class,"store-product-card__media")]/img',
    ]);

    expect($sizes['card'])->toBe('(min-width: 76rem) 276px, (min-width: 960px) calc((100vw - 6rem) / 4), (min-width: 640px) 50vw, 100vw');
});

test('the product gallery gives every photo its own sizes and intrinsic size', function () {
    coverProduct('cover-gallery', [coverPhoto('products/cover/wide.jpg', 1400, 1000), coverPhoto('products/cover/square.jpg', 800, 800)]);

    $html = $this->get('/products/cover-gallery')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $gallery = $xpath->query('//div[contains(@class,"store-product__gallery")]')->item(0);
    $main = $xpath->query('//div[contains(@class,"store-product__media")]/img')->item(0);

    expect($gallery)->toBeInstanceOf(DOMElement::class)
        ->and($main)->toBeInstanceOf(DOMElement::class)
        ->and($main->getAttribute('sizes'))->toBe('(min-width: 1216px) calc(32rem * 1.4), (min-width: 768px) calc(45vw * 1.4), (min-width: 560px) calc(32rem * 1.4), calc(92vw * 1.4)')
        ->and($main->getAttribute(':sizes'))->toBe('currentSizes()')
        ->and($main->getAttribute(':width'))->toBe('currentWidth()')
        ->and($main->getAttribute(':height'))->toBe('currentHeight()')
        ->and($main->getAttribute('width'))->toBe('1400')
        ->and(json_decode($gallery->getAttribute('data-sizes'), true))->toBe([
            '(min-width: 1216px) calc(32rem * 1.4), (min-width: 768px) calc(45vw * 1.4), (min-width: 560px) calc(32rem * 1.4), calc(92vw * 1.4)',
            '(min-width: 1216px) 32rem, (min-width: 768px) 45vw, (min-width: 560px) 32rem, 92vw',
        ])
        ->and(json_decode($gallery->getAttribute('data-dimensions'), true))->toBe([[1400, 1000], [800, 800]]);
});

test('homepage cover photos size for the height of their box', function () {
    $category = Category::query()->create(['name' => 'Cover tea', 'slug' => 'cover-tea', 'is_active' => true, 'image_path' => coverPhoto('categories/tea.jpg', 1200, 800)]);
    coverProduct('cover-mug', [coverPhoto('products/cover/mug.jpg', 1400, 1000)], $category);
    coverPhoto('theme/wide.jpg', 1600, 800);
    app(ThemeManager::class)->config()->set('homepage.sections', [
        ['type' => 'hero', 'cta_href' => '#catalog'],
        ['type' => 'featured_categories'],
        ['type' => 'promo_split', 'title' => 'Promo', 'image' => 'theme/wide.jpg'],
        ['type' => 'highlights', 'title' => 'Why us', 'image' => 'theme/wide.jpg'],
    ]);

    $sizes = coverSizesByClass($this->get('/')->assertOk()->getContent(), [
        'cover' => '//img[contains(@class,"store-hero__cover")]',
        'product' => '//span[contains(@class,"store-hero__product-media")]/img',
        'tile' => '//span[contains(@class,"store-promo-tile__media")]/img',
        'promo' => '//div[contains(@class,"store-promo__media")]/img',
        'highlights' => '//img[contains(@class,"store-highlights__image")]',
    ]);

    // Ratios per sizes entry come from the measured boxes; a ratio above the photo's keeps the length.
    expect($sizes['cover'])->toBe('(min-width: 900px) calc(22rem * 1.579), (min-width: 640px) calc(60vw * 1.305), max(100vw - 3rem, 24rem)')
        ->and($sizes['product'])->toBe('(min-width: 900px) calc(15rem * 1.75), (min-width: 640px) calc(37vw * 1.556), max(50vw - 2.875rem, 12rem)')
        ->and($sizes['tile'])->toBe('(min-width: 960px) calc(10rem * 1.5), calc(25vw * 1.5)')
        ->and($sizes['promo'])->toBe('(min-width: 1216px) calc(37rem * 1.143), (min-width: 768px) calc(48vw * 1.819), calc(92vw * 1.667)')
        ->and($sizes['highlights'])->toBe('(min-width: 1216px) calc(30rem * 1.905), (min-width: 1024px) calc(39vw * 2.223), (min-width: 768px) 96vw, calc(96vw * 2.106)');
});
