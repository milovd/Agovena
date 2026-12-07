<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\ProductCurrencyPrice;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api uploads, orders, promotes and removes product images like the Admin gallery', function () {
    Storage::fake('public');
    $staff = $this->createStaff([], ['products.update']);
    $product = Product::factory()->active()->create();
    $token = $staff->createToken('Media', ['products.update'])->plainTextToken;

    $this->asToken($token)->post('/api/v1/admin/products/'.$product->id.'/images', [
        'images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['images.0']);

    $gallery = $this->asToken($token)->post('/api/v1/admin/products/'.$product->id.'/images', [
        'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('side.png')],
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonCount(2, 'data.gallery')
        ->assertJsonPath('data.gallery.0.is_primary', true)
        ->assertJsonPath('data.gallery.1.is_primary', false)
        ->json('data.gallery');

    foreach ($gallery as $image) {
        Storage::disk('public')->assertExists(ProductImage::query()->findOrFail($image['id'])->path);
    }

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/images/'.$gallery[1]['id'], ['primary' => true, 'move' => 'up'])
        ->assertOk()
        ->assertJsonPath('data.gallery.0.id', $gallery[1]['id'])
        ->assertJsonPath('data.gallery.0.is_primary', true);

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/images/'.$gallery[1]['id'], ['move' => 'sideways'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['move']);

    $path = ProductImage::query()->findOrFail($gallery[1]['id'])->path;
    $this->asToken($token)->deleteJson('/api/v1/admin/products/'.$product->id.'/images/'.$gallery[1]['id'])
        ->assertOk()
        ->assertJsonCount(1, 'data.gallery')
        ->assertJsonPath('data.gallery.0.is_primary', true);
    Storage::disk('public')->assertMissing($path);

    $other = Product::factory()->active()->create();
    $this->asToken($token)->deleteJson('/api/v1/admin/products/'.$other->id.'/images/'.$gallery[0]['id'])->assertNotFound();
});

test('management api replaces per-currency prices through SyncProductCurrencyPrices', function () {
    $staff = $this->createStaff([], ['products.update']);
    $product = Product::factory()->active()->create(['currency' => 'EUR', 'price_amount' => 2500]);
    $token = $staff->createToken('Prices', ['products.update'])->plainTextToken;

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/prices', ['currency_prices' => ['USD' => -5]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency_prices.USD']);

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/prices', ['currency_prices' => ['usd' => 2900, 'GBP' => 2200]])
        ->assertOk()
        ->assertJsonCount(2, 'data.currency_prices');

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/prices', ['currency_prices' => ['GBP' => 2100]])
        ->assertOk()
        ->assertJsonCount(1, 'data.currency_prices')
        ->assertJsonPath('data.currency_prices.0.currency', 'GBP')
        ->assertJsonPath('data.currency_prices.0.amount', 2100);
    expect(ProductCurrencyPrice::query()->where('product_id', $product->id)->pluck('currency')->all())->toBe(['GBP']);
});
