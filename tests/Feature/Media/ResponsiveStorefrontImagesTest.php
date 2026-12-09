<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Media\ImageVariants;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Settings\Hub;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    Storage::fake('public');
});

function responsiveStoreProduct(string $slug, bool $withVariants = true): Product
{
    $upload = UploadedFile::fake()->image($slug.'.jpg', 1400, 1000);
    $path = Storage::disk('public')->putFileAs('products/qa', $upload, $slug.'.jpg');
    if ($withVariants) {
        app(ImageVariants::class)->generate($path);
    }
    $category = Category::query()->firstOrCreate(['slug' => 'qa-shelf'], ['name' => 'QA shelf', 'is_active' => true]);
    $product = Product::factory()->active()->create(['name' => 'QA '.$slug, 'slug' => $slug, 'image_path' => $path, 'category_id' => $category->id]);
    ProductImage::query()->create(['product_id' => $product->id, 'path' => $path, 'sort' => 1]);

    return $product;
}

function responsiveSrcsetFor(string $slug): string
{
    return '/storage/image-variants/products/qa/'.$slug.'.jpg.320w.webp 320w';
}

test('storefront product cards, the product page and the cart use the webp variants', function () {
    $product = responsiveStoreProduct('qa-tee');

    $this->get('/categories/qa-shelf')->assertOk()
        ->assertSee(responsiveSrcsetFor('qa-tee'), false)
        ->assertSee('width="1400"', false);

    $this->get('/products/qa-tee')->assertOk()
        ->assertSee(responsiveSrcsetFor('qa-tee'), false);

    app(CartService::class)->add($product->id, 1);
    $this->get('/cart')->assertOk()
        ->assertSee(responsiveSrcsetFor('qa-tee'), false);
});

test('without variants the storefront shows the original exactly as before', function () {
    responsiveStoreProduct('qa-plain', withVariants: false);

    $this->get('/categories/qa-shelf')->assertOk()
        ->assertSee('src="/storage/products/qa/qa-plain.jpg"', false)
        ->assertDontSee('srcset="/storage/products/qa/qa-plain.jpg', false)
        ->assertDontSee('image-variants', false);
});

test('category tiles use the variants of the category image', function () {
    $upload = UploadedFile::fake()->image('tea.jpg', 1200, 800);
    $path = Storage::disk('public')->putFileAs('categories', $upload, 'tea.jpg');
    app(ImageVariants::class)->generate($path);
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true, 'image_path' => $path]);
    Product::factory()->active()->create(['category_id' => $category->id]);

    $this->get('/categories')->assertOk()
        ->assertSee('/storage/image-variants/categories/tea.jpg.320w.webp 320w', false);
});

test('the admin product list thumbnails use the smallest variants', function () {
    responsiveStoreProduct('qa-admin');
    $staff = $this->createStaff([], ['products.view']);

    $this->actingAs($staff)->get('/admin/products')->assertOk()
        ->assertSee(responsiveSrcsetFor('qa-admin'), false);
});

test('search suggestions send the smallest variant instead of the full photo', function () {
    responsiveStoreProduct('qa-search');
    responsiveStoreProduct('qa-search-plain', withVariants: false);

    $items = collect($this->getJson('/search/suggest?q=qa-search')->assertOk()->json('items'))->keyBy('slug');

    expect($items['qa-search']['image'])->toBe('/storage/image-variants/products/qa/qa-search.jpg.320w.webp')
        ->and($items['qa-search-plain']['image'])->toBe('/storage/products/qa/qa-search-plain.jpg');
});

test('an uploaded logo gets variants, the header serves the small one and the favicon is the small icon', function () {
    $staff = $this->createStaff();

    Livewire\Livewire::actingAs($staff)->test(Hub::class)
        ->set('tab', 'branding')
        ->set('uploads.logo_path', UploadedFile::fake()->image('logo.png', 512, 512))
        ->call('save')
        ->assertHasNoErrors();
    $logo = (string) app(SettingsRepository::class)->get('branding', 'logo_path');

    expect(app(ImageVariants::class)->find($logo))->not->toBeNull();
    $this->get('/')->assertOk()
        ->assertSee('/storage/image-variants/'.$logo.'.320w.webp 320w', false)
        ->assertSee('sizes="40px"', false)
        // The preload must fetch the same candidate as the <img>, or the logo is downloaded twice.
        ->assertSee('imagesrcset="/storage/image-variants/'.$logo.'.320w.webp 320w', false)
        ->assertSee('imagesizes="40px"', false)
        // The logo doubles as favicon: a 64 px PNG instead of the full upload.
        ->assertSee('<link rel="icon" href="/storage/image-variants/'.$logo.'.icon.png">', false)
        ->assertDontSee('<link rel="icon" href="/storage/'.$logo.'">', false);
});

test('a favicon upload is served as its small icon and falls back to the original without one', function () {
    $favicon = Storage::disk('public')->putFileAs('branding', UploadedFile::fake()->image('favicon.png', 256, 256), 'favicon.png');
    app(SettingsRepository::class)->set('branding', 'favicon_path', $favicon);

    $this->get('/cart')->assertOk()->assertSee('<link rel="icon" href="/storage/branding/favicon.png">', false);

    app(ImageVariants::class)->generate($favicon);

    $this->get('/cart')->assertOk()->assertSee('<link rel="icon" href="/storage/image-variants/branding/favicon.png.icon.png">', false);
});
