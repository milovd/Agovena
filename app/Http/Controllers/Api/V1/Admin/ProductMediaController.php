<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Catalog\ProductGallery;
use App\Agovena\Catalog\SyncProductCurrencyPrices;
use App\Http\Resources\Api\V1\Admin\AdminProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Product photos and per-currency prices, using the same gallery and price sync
 * as the Admin product editor.
 */
final class ProductMediaController
{
    private const MAX_FILES = 10;

    public function storeImages(Request $request, Product $product, ProductGallery $gallery, AuditLogger $audit): JsonResponse
    {
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'images.*' => ['required', 'file', 'image', 'mimes:'.ProductGallery::ALLOWED_MIMES, 'max:'.ProductGallery::MAX_KILOBYTES],
        ]);

        $files = array_values(array_filter(
            (array) $request->file('images', []),
            static fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
        $gallery->add($product, $files);
        $audit->log('product.images_added', $product, ['count' => count($files), 'source' => 'api']);

        return (new AdminProductResource($product->refresh()))->response()->setStatusCode(201);
    }

    public function updateImage(Request $request, Product $product, int $image, ProductGallery $gallery): AdminProductResource
    {
        $data = $request->validate([
            'primary' => ['sometimes', 'accepted'],
            'move' => ['sometimes', 'string', 'in:up,down'],
        ]);
        $productImage = $gallery->find($product, $image);

        if (isset($data['move'])) {
            $gallery->move($product, $productImage, (string) $data['move']);
        }
        if (isset($data['primary'])) {
            $gallery->setPrimary($product, $productImage->refresh());
        }

        return new AdminProductResource($product->refresh());
    }

    public function destroyImage(Product $product, int $image, ProductGallery $gallery, AuditLogger $audit): AdminProductResource
    {
        $gallery->remove($product, $gallery->find($product, $image));
        $audit->log('product.image_removed', $product, ['image_id' => $image, 'source' => 'api']);

        return new AdminProductResource($product->refresh());
    }

    public function updatePrices(Request $request, Product $product, SyncProductCurrencyPrices $sync, AuditLogger $audit): AdminProductResource
    {
        $data = $request->validate([
            'currency_prices' => ['present', 'array', 'max:50'],
            'currency_prices.*' => ['integer', 'min:0', 'max:4294967295'],
        ]);

        $before = $product->currencyPrices()->pluck('price_amount', 'currency')->all();
        $prices = [];
        foreach ((array) $data['currency_prices'] as $code => $amount) {
            $prices[strtoupper((string) $code)] = (int) $amount;
        }
        $sync->handle($product, $prices);
        $audit->logChange(
            'product.currency_prices_updated',
            $product,
            ['currency_prices' => $before],
            ['currency_prices' => $product->currencyPrices()->pluck('price_amount', 'currency')->all()],
            ['source' => 'api'],
        );

        return new AdminProductResource($product->refresh());
    }
}
