<?php

declare(strict_types=1);

namespace App\Agovena\Media;

/**
 * What an `<img>` needs to show a public-disk image responsively: the original URL as `src`,
 * plus `srcset` and intrinsic dimensions when WebP variants exist.
 */
final readonly class ResponsiveImage
{
    /**
     * Images shipped in `public/` with a WebP variant made like ImageVariants does, keyed by URL.
     * The bundled logo is 83 KB as PNG; a store without its own logo shows it in header and footer.
     *
     * @var array<string, array{width: int, height: int, variants: array<int, string>}>
     */
    private const BUNDLED = [
        '/vendor/agovena/logo.png' => ['width' => 512, 'height' => 512, 'variants' => [320 => '/vendor/agovena/logo-320w.webp']],
    ];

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
     * public-disk file behind it, a bundled image its shipped variant, any other URL (or a missing
     * file) stays a plain `src`.
     */
    public static function fromUrl(?string $url): ?self
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (isset(self::BUNDLED[$url])) {
            $bundled = self::BUNDLED[$url];

            $candidates = $bundled['variants'] + [$bundled['width'] => $url];
            ksort($candidates);

            return new self($url, $candidates, $bundled['width'], $bundled['height']);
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

    /**
     * `sizes` for an image that fills its box with `object-fit: cover`. A photo that is wider than its box
     * is scaled to the box height, so it is shown wider than the box and `sizes` (which describes the box
     * width) would pick a candidate that is too small. Each length is multiplied by imageRatio / boxRatio,
     * rounded up and never below 1, so a photo narrower than its box keeps the box width.
     *
     * `$boxRatio` is the box width / height (`1`, `0.75`, `"4 / 3"`), or a list with one ratio per `sizes`
     * entry where the last one repeats. Without known dimensions or with an unusable ratio the sizes stay
     * exactly as given.
     *
     * @param  float|int|string|array<int, float|int|string>|null  $boxRatio
     */
    public function coverSizes(string $sizes, float|int|string|array|null $boxRatio): string
    {
        if ($boxRatio === null || $this->width === null || $this->height === null || $this->width < 1 || $this->height < 1) {
            return $sizes;
        }

        $ratios = array_map(self::ratio(...), is_array($boxRatio) ? array_values($boxRatio) : [$boxRatio]);
        if ($ratios === []) {
            return $sizes;
        }

        $imageRatio = $this->width / $this->height;
        $entries = self::splitSizes($sizes);
        foreach ($entries as $index => $entry) {
            $ratio = $ratios[min($index, count($ratios) - 1)];
            $factor = $ratio === null ? 1.0 : ceil($imageRatio / $ratio * 1000) / 1000;
            $entries[$index] = $factor > 1.0 ? self::scaleEntry($entry, $factor) : $entry;
        }

        return implode(', ', $entries);
    }

    /** A positive box ratio from `1`, `0.75`, `"3/4"` or `"4 / 3"`; null for anything else. */
    private static function ratio(float|int|string $value): ?float
    {
        if (is_string($value)) {
            if (preg_match('~^\s*(\d+(?:\.\d+)?)\s*(?:/\s*(\d+(?:\.\d+)?)\s*)?$~', $value, $match) !== 1) {
                return null;
            }
            $value = isset($match[2]) ? ((float) $match[2] > 0 ? (float) $match[1] / (float) $match[2] : 0.0) : (float) $match[1];
        }

        return $value > 0 ? (float) $value : null;
    }

    /**
     * The entries of a `sizes` list, split on commas outside parentheses.
     *
     * @return list<string>
     */
    private static function splitSizes(string $sizes): array
    {
        $entries = [];
        $depth = 0;
        $current = '';
        foreach (str_split((string) preg_replace('~\s+~', ' ', $sizes)) as $char) {
            $depth += match ($char) {
                '(' => 1,
                ')' => $depth > 0 ? -1 : 0,
                default => 0,
            };
            if ($char === ',' && $depth === 0) {
                $entries[] = trim($current);
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $entries[] = trim($current);

        return $entries;
    }

    /** One `[media condition] length` entry with its length wrapped in `calc(length * factor)`. */
    private static function scaleEntry(string $entry, float $factor): string
    {
        if (str_ends_with($entry, ')')) {
            // A function length (`calc()`, `min()`, ...): find its opening parenthesis and its name.
            $depth = 0;
            $start = null;
            for ($i = strlen($entry) - 1; $i >= 0; $i--) {
                $depth += match ($entry[$i]) {
                    ')' => 1,
                    '(' => -1,
                    default => 0,
                };
                if ($depth === 0) {
                    $start = $i;
                    break;
                }
            }
            while ($start !== null && $start > 0 && preg_match('~[a-zA-Z-]~', $entry[$start - 1]) === 1) {
                $start--;
            }
            // A bare parenthesis is a media condition without a length: leave the entry alone.
            if ($start === null || $entry[$start] === '(') {
                return $entry;
            }
        } else {
            $space = strrpos($entry, ' ');
            $start = $space === false ? 0 : $space + 1;
        }

        $length = substr($entry, $start);
        // Keywords (`auto`) and a unitless zero are not lengths calc() can scale.
        if (preg_match('~^(?:[a-zA-Z-]+\(.*\)|-?\d*\.?\d+[a-zA-Z]+)$~', $length) !== 1) {
            return $entry;
        }

        $scale = rtrim(rtrim(number_format($factor, 3, '.', ''), '0'), '.');

        return substr($entry, 0, $start).'calc('.$length.' * '.$scale.')';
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
