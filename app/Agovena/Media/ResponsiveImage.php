<?php

declare(strict_types=1);

namespace App\Agovena\Media;

/**
 * What an `<img>` needs to show a public-disk image responsively: the original URL as `src`,
 * plus `srcset` and intrinsic dimensions when WebP variants exist.
 */
final readonly class ResponsiveImage
{
    public ?string $srcset;

    /**
     * @param  array<int, string>  $candidates  URL per width in pixels, narrowest first. Empty without variants.
     */
    public function __construct(
        public string $src,
        public array $candidates = [],
        public ?int $width = null,
        public ?int $height = null,
    ) {
        $srcset = [];
        foreach ($candidates as $candidateWidth => $url) {
            $srcset[] = $url.' '.$candidateWidth.'w';
        }
        $this->srcset = $srcset === [] ? null : implode(', ', $srcset);
    }

    /**
     * For a URL that is already rendered: a same-origin `/storage/...` URL gets the variants of the
     * public-disk file behind it, any other URL (or a missing file) stays a plain `src`.
     */
    public static function fromUrl(?string $url): ?self
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (str_starts_with($url, '/storage/') && ! str_contains($url, '?') && ! str_contains($url, '#')) {
            $image = self::fromPath(rawurldecode(substr($url, strlen('/storage/'))));
            if ($image !== null) {
                return $image;
            }
        }

        return new self($url);
    }

    /** Null when the file is not on the public disk, so the caller can show its placeholder. */
    public static function fromPath(?string $path): ?self
    {
        $src = PublicMedia::url($path);
        if ($src === null || ! is_string($path)) {
            return null;
        }

        $set = app(ImageVariants::class)->find(ltrim(str_replace('\\', '/', $path), '/'));
        if ($set === null || $set->variants === []) {
            return new self($src);
        }

        $candidates = [];
        foreach ($set->variants as $variant) {
            $url = PublicMedia::url($variant['path']);
            if ($url === null) {
                return new self($src);
            }
            $candidates[$variant['width']] = $url;
        }

        // The original stays the sharpest candidate when it is wider than every variant.
        $candidates[$set->sourceWidth] ??= $src;
        ksort($candidates);

        return new self($src, $candidates, $set->sourceWidth, $set->sourceHeight);
    }

    /** The narrowest URL, for thumbnails outside `<img srcset>` (JSON, Alpine). The original without variants. */
    public function smallest(): string
    {
        foreach ($this->candidates as $url) {
            return $url;
        }

        return $this->src;
    }
}
