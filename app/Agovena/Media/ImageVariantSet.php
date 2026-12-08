<?php

declare(strict_types=1);

namespace App\Agovena\Media;

/**
 * The smaller WebP copies of one public-disk image, read from its manifest.
 */
final readonly class ImageVariantSet
{
    /**
     * @param  list<array{width: int, height: int, path: string}>  $variants  Ordered by width, smallest first.
     */
    public function __construct(
        public int $sourceWidth,
        public int $sourceHeight,
        public int $sourceBytes,
        public array $variants,
    ) {}
}
