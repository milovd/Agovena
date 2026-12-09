{{--
    Responsive public-disk image. Pass `path` (public disk), a prepared `image` (ResponsiveImage) or an
    already rendered `src` URL: a `/storage/...` URL finds its variants, any other URL stays plain.
    Renders nothing when there is no image, so the caller keeps its own placeholder. `sizes` describes
    the rendered width and only matters when WebP variants exist; without them this is the same plain
    `<img src>` as before. Explicit width and height attributes win over the intrinsic size.
    `cover-ratio` is the width / height of the box when the image fills it with `object-fit: cover`
    ("1 / 1", 0.75, or a list with one ratio per `sizes` entry): a photo wider than its box is shown at
    the box height, so `sizes` is widened to match (ResponsiveImage::coverSizes). Without it nothing changes.
    `preload` marks the LCP image (one per page, near the top): it pushes a `<link rel="preload">` with the
    same srcset and sizes onto the `ag-image-preload` stack, which a layout prints in its `<head>`, so the
    browser starts the download before it parses the stylesheet. Without that stack nothing is printed.
--}}
@props([
    'path' => null,
    'image' => null,
    'src' => null,
    'sizes' => '100vw',
    'coverRatio' => null,
    'alt' => '',
    'loading' => 'lazy',
    'decoding' => 'async',
    'preload' => false,
])
@php
    $responsive = match (true) {
        $image instanceof \App\Agovena\Media\ResponsiveImage => $image,
        $path !== null => \App\Agovena\Media\ResponsiveImage::fromPath($path),
        default => \App\Agovena\Media\ResponsiveImage::fromUrl(is_string($src) ? $src : null),
    };
    $responsiveAttributes = [];
    if ($responsive?->srcset !== null) {
        $responsiveAttributes = ['srcset' => $responsive->srcset, 'sizes' => $responsive->coverSizes((string) $sizes, $coverRatio)];
        if (! $attributes->has('width') && ! $attributes->has('height')) {
            $responsiveAttributes += ['width' => $responsive->width, 'height' => $responsive->height];
        }
    }
@endphp
@if ($responsive !== null)
<img src="{{ $responsive->src }}"{!! $responsiveAttributes === [] ? '' : ' '.(new \Illuminate\View\ComponentAttributeBag($responsiveAttributes))->toHtml() !!} alt="{{ $alt }}" loading="{{ $loading }}" decoding="{{ $decoding }}" {{ $attributes }}>
@if ($preload)
@push('ag-image-preload')
<link rel="preload" as="image" href="{{ $responsive->src }}"@if (isset($responsiveAttributes['srcset'])) imagesrcset="{{ $responsiveAttributes['srcset'] }}" imagesizes="{{ $responsiveAttributes['sizes'] }}"@endif fetchpriority="high">
@endpush
@endif
@endif
