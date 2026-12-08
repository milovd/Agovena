<?php

declare(strict_types=1);

use App\Agovena\Media\GenerateImageVariants;
use App\Agovena\Media\ImageVariants;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function backfillImage(string $path, int $width = 900, int $height = 600): string
{
    $upload = UploadedFile::fake()->image(basename($path), $width, $height);
    Storage::disk('public')->putFileAs(dirname($path), $upload, basename($path));

    return $path;
}

function backfillCatalog(): void
{
    $product = Product::factory()->create(['image_path' => backfillImage('products/1/main.jpg')]);
    ProductImage::query()->create(['product_id' => $product->id, 'path' => backfillImage('products/1/side.png'), 'sort' => 1]);
    ProductImage::query()->create(['product_id' => $product->id, 'path' => 'products/1/gone.jpg', 'sort' => 2]);
    Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true, 'image_path' => backfillImage('categories/tea.jpg')]);
    // Not referenced by the catalog: only --all picks it up.
    backfillImage('branding/hero.jpg', 1200, 500);
}

test('the backfill generates variants for catalog images and is a no-op on a second run', function () {
    backfillCatalog();
    $variants = app(ImageVariants::class);

    $this->artisan('agovena:image-variants')
        ->expectsOutputToContain('Generated variants for 3 images, 0 already current, 1 skipped.')
        ->assertSuccessful();

    expect($variants->find('products/1/main.jpg'))->not->toBeNull()
        ->and($variants->find('products/1/side.png'))->not->toBeNull()
        ->and($variants->find('categories/tea.jpg'))->not->toBeNull()
        ->and($variants->find('branding/hero.jpg'))->toBeNull();

    $this->artisan('agovena:image-variants')
        ->expectsOutputToContain('Generated variants for 0 images, 3 already current, 1 skipped.')
        ->assertSuccessful();
});

test('the backfill can scan the whole public disk and regenerate on request', function () {
    backfillCatalog();

    $this->artisan('agovena:image-variants', ['--all' => true])
        ->expectsOutputToContain('Generated variants for 4 images, 0 already current, 0 skipped.')
        ->assertSuccessful();

    $this->artisan('agovena:image-variants', ['--all' => true, '--force' => true])
        ->expectsOutputToContain('Generated variants for 4 images, 0 already current, 0 skipped.')
        ->assertSuccessful();

    expect(app(ImageVariants::class)->find('branding/hero.jpg'))->not->toBeNull();
});

test('the backfill queues one job per image when asked', function () {
    backfillCatalog();
    Bus::fake([GenerateImageVariants::class]);

    $this->artisan('agovena:image-variants', ['--queue' => true])
        ->expectsOutputToContain('Queued variants for 3 images, 0 already current, 1 skipped.')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(GenerateImageVariants::class, 3);
    expect(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
});

test('pruning removes variant sets whose original is gone', function () {
    $variants = app(ImageVariants::class);
    $variants->generate(backfillImage('products/2/kept.jpg'));
    $variants->generate(backfillImage('products/2/deleted.jpg'));
    Storage::disk('public')->delete('products/2/deleted.jpg');

    $this->artisan('agovena:image-variants', ['--prune' => true])
        ->expectsOutputToContain('Removed the variants of 1 deleted image.')
        ->assertSuccessful();

    expect(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY.'/products/2'))
        ->each->toStartWith(ImageVariants::DIRECTORY.'/products/2/kept.jpg.');
});

test('without webp support the backfill explains why and changes nothing', function () {
    backfillCatalog();
    app()->instance(ImageVariants::class, new ImageVariants(webpSupported: false));

    $this->artisan('agovena:image-variants')
        ->expectsOutputToContain('GD with WebP support is not available')
        ->assertSuccessful();

    expect(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
});

test('agovena:upgrade queues the variants that are missing after the schema is current', function () {
    backfillCatalog();
    Bus::fake([GenerateImageVariants::class]);

    $this->artisan('agovena:upgrade', ['--without-package-updates' => true])
        ->expectsOutputToContain('Queued variants for 3 images')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(GenerateImageVariants::class, 3);
});

test('the backfill also covers the store logo', function () {
    app(SettingsRepository::class)->set('branding', 'logo_path', backfillImage('branding/logo.png', 512, 512));

    $this->artisan('agovena:image-variants')
        ->expectsOutputToContain('Generated variants for 1 image, 0 already current, 0 skipped.')
        ->assertSuccessful();
});
