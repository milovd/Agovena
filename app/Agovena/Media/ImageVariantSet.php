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
     * @param  list<int>  $steps  The width steps the set was made with (ImageVariants::WIDTHS at that time).
     * @param  string|null  $icon  Public-disk path of the small PNG icon (originals under ImageVariants::ICON_DIRECTORIES).
     */
    public function __construct(
        public int $sourceWidth,
        public int $sourceHeight,
        public int $sourceBytes,
        public array $variants,
        public array $steps = ImageVariants::WIDTHS,
        public ?string $icon = null,
    ) {}
}
