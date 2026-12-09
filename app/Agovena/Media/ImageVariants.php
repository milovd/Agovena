<?php

declare(strict_types=1);

namespace App\Agovena\Media;

use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Smaller WebP copies of raster images on the public disk, for responsive `srcset` markup.
 *
 * Variants live under image-variants/ next to a JSON manifest per original. The original
 * always stays the fallback: without GD, without WebP support or for an image this class
 * skips, no manifest exists and callers keep using the original URL.
 */
final class ImageVariants
{
    /**
     * Width steps in pixels. An original up to the widest step also gets a variant at its own width, so the
     * original file is only a `srcset` candidate above the widest step (a cover photo at DPR 2 or 3 asks for
     * more than 1600 px, and without the 2400 step the browser would pick the original JPEG there).
     *
     * @var list<int>
     */
    public const WIDTHS = [320, 640, 1024, 1600, 2400];

    /**
     * The steps of manifests written before they recorded their own `widths`. A manifest is out of date when
     * its steps give the original other widths than the current steps would (see isCurrent()).
     *
     * @var list<int>
     */
    private const PREVIOUS_WIDTHS = [320, 640, 1024, 1600];

    public const DIRECTORY = 'image-variants';

    /**
     * Originals in these public-disk directories (the store logo and favicon) also get a small PNG icon, so the
     * `<link rel="icon">` does not download the full upload on every first visit. PNG works as a favicon everywhere.
     *
     * @var list<string>
     */
    public const ICON_DIRECTORIES = ['branding'];

    /** The longest side of the PNG icon in pixels: sharp in a browser tab at DPR 2 and up. */
    public const ICON_SIZE = 64;

    public const QUALITY = 80;

    /** Files above this size are not decoded. Uploads are capped far lower; this guards backfills. */
    public const MAX_SOURCE_BYTES = 20 * 1024 * 1024;

    /** Images whose header claims more pixels than this are not decoded (decompression bombs). */
    public const MAX_SOURCE_PIXELS = 40_000_000;

    private const SUPPORTED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];

    private readonly bool $webpSupported;

    public function __construct(
        ?bool $webpSupported = null,
        private readonly int $maxSourceBytes = self::MAX_SOURCE_BYTES,
        private readonly int $maxSourcePixels = self::MAX_SOURCE_PIXELS,
    ) {
        $this->webpSupported = $webpSupported ?? (
            function_exists('imagewebp')
            && function_exists('imagecreatefromstring')
            && (imagetypes() & IMG_WEBP) !== 0
        );
    }

    /** GD with WebP encoding is available. Without it originals are served as they are. */
    public function supported(): bool
    {
        return $this->webpSupported;
    }

    /**
     * Queues variant generation for a freshly stored original. Never throws: a queue that cannot
     * take the job only means the original is served until a backfill runs.
     */
    public function queue(string $path): void
    {
        if (! $this->webpSupported) {
            return;
        }

        try {
            Bus::dispatch(new GenerateImageVariants($path));
        } catch (Throwable $exception) {
            Log::warning('Image variants could not be queued; the original image is used instead.', [
                'path' => $path,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Writes the variants of one original and returns them, or null when the original is skipped:
     * no WebP support, missing, too large, not a JPEG/PNG/GIF/WebP raster, animated or undecodable.
     */
    public function generate(string $path): ?ImageVariantSet
    {
        if (! $this->webpSupported) {
            return null;
        }

        $disk = $this->disk();
        if (! $disk->exists($path) || $disk->size($path) > $this->maxSourceBytes) {
            return null;
        }

        $bytes = $disk->get($path);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], self::SUPPORTED_TYPES, true)) {
            return null;
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        if ($width < 1 || $height < 1 || $width * $height > $this->maxSourcePixels || ! $this->fitsInMemory($width, $height)) {
            return null;
        }

        if ($this->isAnimated($bytes, $info[2])) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            return null;
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $source = $this->orient($source, $this->exifOrientation($bytes));
            [$width, $height] = [imagesx($source), imagesy($source)];
        }

        $variants = [];
        $this->forget($path);
        foreach ($this->targetWidths($width) as $targetWidth) {
            $targetHeight = max(1, (int) round($height * $targetWidth / $width));
            $encoded = $this->encode($source, $targetWidth, $targetHeight);
            if (strlen($encoded) >= strlen($bytes)) {
                continue;
            }
            $variantPath = self::DIRECTORY.'/'.$path.'.'.$targetWidth.'w.webp';
            $disk->put($variantPath, $encoded);
            $variants[] = ['width' => $targetWidth, 'height' => $targetHeight, 'path' => $variantPath];
        }

        $icon = null;
        if (self::wantsIcon($path)) {
            $icon = self::DIRECTORY.'/'.$path.'.icon.png';
            $disk->put($icon, $this->encodeIcon($source));
        }

        $set = new ImageVariantSet($width, $height, strlen($bytes), $variants, self::WIDTHS, $icon);
        $disk->put($this->manifestPath($path), (string) json_encode(array_filter([
            'version' => 1,
            'source' => ['width' => $width, 'height' => $height, 'bytes' => strlen($bytes)],
            'widths' => self::WIDTHS,
            'variants' => $variants,
            'icon' => $icon,
        ], static fn (mixed $value): bool => $value !== null), JSON_UNESCAPED_SLASHES));

        return $set;
    }

    /**
     * The current variant set of an original, or null when there is none or the original changed since.
     */
    public function find(string $path): ?ImageVariantSet
    {
        $disk = $this->disk();
        $manifest = $this->manifestPath($path);
        if (! $disk->exists($manifest) || ! $disk->exists($path)) {
            return null;
        }

        $data = json_decode((string) $disk->get($manifest), true);
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_array($data['source'] ?? null) || ! is_array($data['variants'] ?? null)) {
            return null;
        }

        $source = $data['source'];
        if ((int) ($source['bytes'] ?? -1) !== $disk->size($path)) {
            return null;
        }

        $variants = [];
        foreach ($data['variants'] as $variant) {
            if (! is_array($variant) || ! is_string($variant['path'] ?? null)) {
                return null;
            }
            $variants[] = ['width' => (int) ($variant['width'] ?? 0), 'height' => (int) ($variant['height'] ?? 0), 'path' => $variant['path']];
        }

        $steps = self::PREVIOUS_WIDTHS;
        if (is_array($data['widths'] ?? null)) {
            $steps = array_values(array_map(intval(...), $data['widths']));
        }

        $icon = $data['icon'] ?? null;
        $icon = is_string($icon) && str_starts_with($icon, self::DIRECTORY.'/'.$path.'.') ? $icon : null;

        return new ImageVariantSet((int) ($source['width'] ?? 0), (int) ($source['height'] ?? 0), (int) $source['bytes'], $variants, $steps, $icon);
    }

    /** Whether originals at this path get a PNG icon next to their WebP variants (see ICON_DIRECTORIES). */
    public static function wantsIcon(string $path): bool
    {
        foreach (self::ICON_DIRECTORIES as $directory) {
            if (str_starts_with($path, $directory.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a set was made with steps that give its original the same widths as the current steps, and has
     * the icon its path asks for. Older sets keep working as they are; the backfill (and so agovena:upgrade)
     * regenerates them.
     */
    public function isCurrent(ImageVariantSet $set, ?string $path = null): bool
    {
        if ($set->sourceWidth < 1) {
            return false;
        }

        if ($path !== null && $set->icon === null && self::wantsIcon($path)) {
            return false;
        }

        return $this->targetWidths($set->sourceWidth, $set->steps) === $this->targetWidths($set->sourceWidth);
    }

    /**
     * Deletes the variants and manifest of an original. Call it whenever the original is deleted or replaced.
     */
    public function forget(string $path): void
    {
        $disk = $this->disk();
        $manifest = $this->manifestPath($path);
        if (! $disk->exists($manifest)) {
            return;
        }

        $data = json_decode((string) $disk->get($manifest), true);
        $prefix = self::DIRECTORY.'/'.$path.'.';
        $files = [$manifest];
        $listed = (is_array($data) && is_array($data['variants'] ?? null)) ? $data['variants'] : [];
        if (is_array($data) && is_string($data['icon'] ?? null)) {
            $listed[] = ['path' => $data['icon']];
        }
        foreach ($listed as $variant) {
            $file = is_array($variant) ? ($variant['path'] ?? null) : null;
            // Only files that belong to this original, whatever the manifest claims.
            if (is_string($file) && str_starts_with($file, $prefix) && ! str_contains($file, '..')) {
                $files[] = $file;
            }
        }

        $disk->delete($files);
    }

    private function manifestPath(string $path): string
    {
        return self::DIRECTORY.'/'.$path.'.json';
    }

    /** Animated GIF, PNG (APNG) and WebP would lose their animation, so they keep the original. */
    private function isAnimated(string $bytes, int $type): bool
    {
        return match ($type) {
            IMAGETYPE_GIF => $this->gifFrameCount($bytes) > 1,
            // An acTL chunk before the image data marks an animated PNG.
            IMAGETYPE_PNG => ($actl = strpos($bytes, 'acTL')) !== false && $actl < (int) strpos($bytes, 'IDAT'),
            // The VP8X header carries an animation flag.
            IMAGETYPE_WEBP => substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20] ?? "\0") & 0x02) !== 0,
            default => false,
        };
    }

    /** Walks the GIF blocks and counts image descriptors, stopping at the second one. */
    private function gifFrameCount(string $bytes): int
    {
        $length = strlen($bytes);
        $packed = ord($bytes[10] ?? "\0");
        $offset = 13 + (($packed & 0x80) !== 0 ? 3 * (2 ** (($packed & 0x07) + 1)) : 0);
        $frames = 0;

        while ($offset < $length && $frames < 2) {
            $block = ord($bytes[$offset]);
            if ($block === 0x3B) {
                break;
            }

            if ($block === 0x21) {
                $offset += 2;
            } elseif ($block === 0x2C) {
                $frames++;
                $local = ord($bytes[$offset + 9] ?? "\0");
                $offset += 10 + (($local & 0x80) !== 0 ? 3 * (2 ** (($local & 0x07) + 1)) : 0) + 1;
            } else {
                break;
            }

            // Skip the data sub-blocks up to their zero terminator.
            while ($offset < $length && ($size = ord($bytes[$offset])) !== 0) {
                $offset += $size + 1;
            }
            $offset++;
        }

        return $frames;
    }

    /**
     * Reads the EXIF orientation tag (1 to 8) of a JPEG without ext-exif. Returns 1 when absent or unreadable.
     */
    private function exifOrientation(string $jpeg): int
    {
        $offset = 2;
        $length = strlen($jpeg);
        while ($offset + 4 <= $length && $jpeg[$offset] === "\xFF") {
            $marker = ord($jpeg[$offset + 1]);
            $size = (int) (unpack('n', substr($jpeg, $offset + 2, 2))[1] ?? 0);
            if ($marker === 0xDA || $size < 2) {
                break;
            }

            if ($marker === 0xE1 && substr($jpeg, $offset + 4, 6) === "Exif\x00\x00") {
                return $this->tiffOrientation(substr($jpeg, $offset + 10, $size - 8));
            }
            $offset += 2 + $size;
        }

        return 1;
    }

    private function tiffOrientation(string $tiff): int
    {
        $order = substr($tiff, 0, 2);
        if ($order !== 'MM' && $order !== 'II') {
            return 1;
        }

        $short = static fn (int $at): int => (int) (unpack($order === 'MM' ? 'n' : 'v', substr($tiff, $at, 2))[1] ?? 0);
        $long = static fn (int $at): int => (int) (unpack($order === 'MM' ? 'N' : 'V', substr($tiff, $at, 4))[1] ?? 0);
        if (strlen($tiff) < 8) {
            return 1;
        }

        $ifd = $long(4);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }

        $entries = $short($ifd);
        for ($i = 0; $i < $entries; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 6, 7 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (! $rotated instanceof GdImage) {
            return $image;
        }

        match ($orientation) {
            2, 5 => imageflip($rotated, IMG_FLIP_HORIZONTAL),
            4, 7 => imageflip($rotated, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $rotated;
    }

    /** The decoded source plus the largest variant must fit in the PHP memory limit. */
    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }

        $largest = min($width, max(self::WIDTHS));
        $needed = (int) (($width * $height + $largest * ($height * $largest / $width)) * 5);

        return memory_get_usage() + $needed < $limit;
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * @param  int<1, max>  $sourceWidth
     * @param  list<int>  $steps
     * @return list<int<1, max>>
     */
    private function targetWidths(int $sourceWidth, array $steps = self::WIDTHS): array
    {
        $widths = array_values(array_filter($steps, static fn (int $w): bool => $w > 0 && $w < $sourceWidth));
        if ($steps === [] || $sourceWidth <= max($steps)) {
            $widths[] = $sourceWidth;
        }

        return $widths;
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function encode(GdImage $source, int $width, int $height): string
    {
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagewebp($target, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** A PNG with transparency whose longest side is ICON_SIZE (never upscaled). */
    private function encodeIcon(GdImage $source): string
    {
        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::ICON_SIZE / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

        ob_start();
        imagepng($target, null, 9);

        return (string) ob_get_clean();
    }

    private function disk(): Filesystem
    {
        return Storage::disk('public');
    }
}
