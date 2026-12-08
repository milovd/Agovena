<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Agovena\Media\ImageVariants;
use App\Agovena\Media\PublicMedia;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Product photo gallery shared by the Admin product editor and the management API.
 * The primary photo is the product's image_path; gallery order is the sort column.
 */
final class ProductGallery
{
    public const ALLOWED_MIMES = 'jpeg,jpg,png,webp,gif';

    public const MAX_KILOBYTES = 4096;

    public function __construct(private readonly ImageVariants $variants) {}

    /**
     * @param  iterable<UploadedFile>  $files
     */
    public function add(Product $product, iterable $files): void
    {
        $sort = (int) $product->images()->max('sort');

        foreach ($files as $file) {
            $path = $file->store('products/'.$product->id, 'public');
            if (! is_string($path)) {
                continue;
            }
            $sort++;
            ProductImage::query()->create([
                'product_id' => $product->id,
                'path' => $path,
                'sort' => $sort,
            ]);
            $this->variants->queue($path);

            if (blank($product->image_path)) {
                $product->forceFill(['image_path' => $path])->save();
            }
        }
    }

    public function setPrimary(Product $product, ProductImage $image): void
    {
        $product->forceFill(['image_path' => $image->path])->save();
    }

    /** Swaps the image with its neighbour; "up" moves it towards the front of the gallery. */
    public function move(Product $product, ProductImage $image, string $direction): void
    {
        $swap = ProductImage::query()
            ->where('product_id', $product->id)
            ->when(
                $direction === 'up',
                fn ($q) => $q->where('sort', '<', $image->sort)->orderByDesc('sort'),
                fn ($q) => $q->where('sort', '>', $image->sort)->orderBy('sort'),
            )
            ->first();

        if ($swap === null) {
            return;
        }

        DB::transaction(function () use ($image, $swap): void {
            $current = $image->sort;
            $image->forceFill(['sort' => $swap->sort])->save();
            $swap->forceFill(['sort' => $current])->save();
        });
    }

    public function remove(Product $product, ProductImage $image): void
    {
        PublicMedia::delete($image->path);
        $wasPrimary = $product->image_path === $image->path;
        $image->delete();

        if ($wasPrimary) {
            $next = $product->images()->orderBy('sort')->first();
            $product->forceFill(['image_path' => $next?->path])->save();
        }
    }

    public function find(Product $product, int $imageId): ProductImage
    {
        return ProductImage::query()
            ->where('product_id', $product->id)
            ->whereKey($imageId)
            ->firstOrFail();
    }
}
