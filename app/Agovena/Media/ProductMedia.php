<?php

declare(strict_types=1);

namespace App\Agovena\Media;

use App\Models\Product;

/**
 * Storefront-authoritative product image. Never returns a URL that 404s.
 */
final class ProductMedia
{
    public static function primaryUrl(?Product $product): ?string
    {
        return PublicMedia::url(self::primaryPath($product));
    }

    /** The primary photo with its responsive variants, for `<x-ag.image :image>`. */
    public static function primaryImage(?Product $product): ?ResponsiveImage
    {
        return ResponsiveImage::fromPath(self::primaryPath($product));
    }

    /** Public-disk path of the primary photo: the first gallery image, else image_path. */
    public static function primaryPath(?Product $product): ?string
    {
        if ($product === null) {
            return null;
        }

        $galleryPath = $product->relationLoaded('images')
            ? $product->images->first()?->path
            : $product->images()->orderBy('sort')->value('path');

        return is_string($galleryPath) && $galleryPath !== '' ? $galleryPath : $product->image_path;
    }
}
