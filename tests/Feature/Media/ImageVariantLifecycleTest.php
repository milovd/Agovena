<?php

declare(strict_types=1);

use App\Agovena\Catalog\DeleteCategory;
use App\Agovena\Catalog\DeleteProduct;
use App\Agovena\Catalog\ProductGallery;
use App\Agovena\Media\GenerateImageVariants;
use App\Agovena\Media\ImageVariants;
use App\Livewire\Admin\Categories\Index;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    Storage::fake('public');
});

function variantFilesFor(string $path): array
{
    return array_values(array_filter(
        Storage::disk('public')->allFiles(ImageVariants::DIRECTORY),
        static fn (string $file): bool => str_starts_with($file, ImageVariants::DIRECTORY.'/'.$path.'.'),
    ));
}

test('a product gallery upload gets its variants and removing the photo removes them', function () {
    $product = Product::factory()->create(['image_path' => null]);
    $gallery = app(ProductGallery::class);

    $gallery->add($product, [UploadedFile::fake()->image('tee.jpg', 1100, 900)]);
    $image = $product->images()->firstOrFail();

    // 320, 640, 1024 and 1100 wide, plus the manifest.
    expect(variantFilesFor($image->path))->toHaveCount(5)
        ->and(app(ImageVariants::class)->find($image->path))->not->toBeNull();

    $gallery->remove($product->refresh(), $image);

    expect(variantFilesFor($image->path))->toBe([]);
    Storage::disk('public')->assertMissing($image->path);
});

test('deleting a product or category removes the variants of its photos', function () {
    $product = Product::factory()->create(['image_path' => null]);
    app(ProductGallery::class)->add($product, [UploadedFile::fake()->image('a.jpg', 800, 800), UploadedFile::fake()->image('b.png', 700, 500)]);
    $paths = $product->images()->pluck('path')->all();

    $upload = UploadedFile::fake()->image('phones.jpg', 900, 600);
    Storage::disk('public')->putFileAs('categories', $upload, 'phones.jpg');
    app(ImageVariants::class)->generate('categories/phones.jpg');
    $category = Category::query()->create(['name' => 'Phones', 'slug' => 'phones', 'image_path' => 'categories/phones.jpg', 'is_active' => true]);

    expect(variantFilesFor($paths[0]))->not->toBe([])
        ->and(variantFilesFor('categories/phones.jpg'))->not->toBe([]);

    app(DeleteProduct::class)->handle($product->refresh());
    app(DeleteCategory::class)->handle($category);

    expect(variantFilesFor($paths[0]))->toBe([])
        ->and(variantFilesFor($paths[1]))->toBe([])
        ->and(variantFilesFor('categories/phones.jpg'))->toBe([]);
});

test('an upload still succeeds when the queue cannot take the variant job', function () {
    Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));
    Log::spy();
    $product = Product::factory()->create(['image_path' => null]);

    app(ProductGallery::class)->add($product, [UploadedFile::fake()->image('tee.jpg', 900, 900)]);

    expect($product->images()->count())->toBe(1)
        ->and($product->refresh()->image_path)->not->toBeNull();
    Log::shouldHaveReceived('warning')->once();
});

test('a failing variant job logs and does not throw', function () {
    Log::spy();
    // A directory where a file is expected makes the generator fail on its metadata read.
    Storage::disk('public')->makeDirectory('products/odd.jpg');
    Storage::disk('public')->put('products/odd.jpg/inner.txt', 'x');

    GenerateImageVariants::dispatchSync('products/odd.jpg');

    Log::shouldHaveReceived('warning')->once();
    expect(Storage::disk('public')->allFiles(ImageVariants::DIRECTORY))->toBe([]);
});

test('a category image upload gets variants and replacing it removes the old ones', function () {
    $staff = $this->createStaff([], ['categories.view', 'categories.create', 'categories.update']);
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);

    Livewire\Livewire::actingAs($staff)->test(Index::class)
        ->call('edit', $category->id)
        ->set('image', UploadedFile::fake()->image('tea.jpg', 1000, 700))
        ->call('save')
        ->assertHasNoErrors();
    $first = (string) $category->refresh()->image_path;
    expect(variantFilesFor($first))->not->toBe([]);

    Livewire\Livewire::actingAs($staff)->test(Index::class)
        ->call('edit', $category->id)
        ->set('image', UploadedFile::fake()->image('tea-2.jpg', 900, 600))
        ->call('save')
        ->assertHasNoErrors();
    $second = (string) $category->refresh()->image_path;

    expect($second)->not->toBe($first)
        ->and(variantFilesFor($first))->toBe([])
        ->and(variantFilesFor($second))->not->toBe([]);
});
