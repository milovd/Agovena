{{-- Product image gallery with thumbnail rail (Alpine: storefrontProductGallery). Expects $galleryUrls; $galleryImages (ResponsiveImage) adds srcset. --}}
@php
    $galleryImages = collect($galleryImages ?? collect($galleryUrls)->map(fn ($url) => \App\Agovena\Media\ResponsiveImage::fromUrl($url)))->values();
    $gallerySrcsets = $galleryImages->map(fn ($image) => $image?->srcset ?? '')->all();
    $mainImage = $galleryImages->first();
    // The main photo covers a square box (32rem at most), so sizes follow each photo's own aspect ratio.
    $mainSizes = '(min-width: 1216px) 32rem, (min-width: 768px) 45vw, (min-width: 560px) 32rem, 92vw';
    $gallerySizes = $galleryImages->map(fn ($image) => $image?->coverSizes($mainSizes, 1) ?? $mainSizes)->all();
    // Intrinsic size per photo, so the switch keeps width and height in step with the photo (null when unknown).
    $galleryDimensions = $galleryImages->map(fn ($image) => $image?->width ? [$image->width, $image->height] : null)->all();
@endphp
<div
    class="store-product__gallery"
    @if (count($galleryUrls) > 0)
        x-data="storefrontProductGallery"
        data-images="{{ json_encode($galleryUrls) }}"
        data-srcsets="{{ json_encode($gallerySrcsets) }}"
        data-sizes="{{ json_encode($gallerySizes) }}"
        data-dimensions="{{ json_encode($galleryDimensions) }}"
    @endif
>
    <div class="store-product__media">
        @if (count($galleryUrls) > 0)
            <img
                :src="currentImage()"
                src="{{ $galleryUrls[0] }}"
                @if (array_filter($gallerySrcsets) !== [])
                    :srcset="currentSrcset()"
                    srcset="{{ $gallerySrcsets[0] }}"
                    :sizes="currentSizes()"
                    sizes="{{ $gallerySizes[0] }}"
                @endif
                :width="currentWidth()"
                :height="currentHeight()"
                @if ($mainImage?->width)
                    width="{{ $mainImage->width }}"
                    height="{{ $mainImage->height }}"
                @endif
                alt="{{ $product->localizedName() }}"
                loading="eager"
                decoding="async"
                fetchpriority="high"
            >
        @else
            <span class="store-product-card__placeholder store-product-card__placeholder--lg"></span>
        @endif
    </div>

    @if (count($galleryUrls) > 1)
        <div class="store-product__thumbs-wrap">
            <button
                type="button"
                class="store-product__thumbs-arrow store-product__thumbs-arrow--prev"
                x-show="thumbsOverflow"
                x-cloak
                :class="arrowClass(canScrollLeft)"
                :disabled="arrowDisabled(canScrollLeft)"
                :aria-hidden="arrowAriaHidden(canScrollLeft)"
                @click="scrollThumbs(-1)"
                aria-label="{{ __('storefront.product.gallery_prev') }}"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
            </button>

            <ul class="store-product__thumbs" role="list" x-ref="track">
                @foreach ($galleryUrls as $i => $url)
                    <li>
                        <button
                            type="button"
                            class="store-product__thumb{{ $i === 0 ? ' is-active' : '' }}"
                            data-index="{{ $i }}"
                            :class="thumbClass({{ $i }})"
                            @click="select({{ $i }})"
                            :aria-current="thumbAriaCurrent({{ $i }})"
                            aria-label="{{ __('storefront.product.show_image', ['number' => $i + 1]) }}"
                        >
                            <x-ag.image :image="$galleryImages[$i] ?? null" :src="$url" sizes="5rem" cover-ratio="1 / 1" alt="" fetchpriority="low" />
                        </button>
                    </li>
                @endforeach
            </ul>

            <button
                type="button"
                class="store-product__thumbs-arrow store-product__thumbs-arrow--next"
                x-show="thumbsOverflow"
                x-cloak
                :class="arrowClass(canScrollRight)"
                :disabled="arrowDisabled(canScrollRight)"
                :aria-hidden="arrowAriaHidden(canScrollRight)"
                @click="scrollThumbs(1)"
                aria-label="{{ __('storefront.product.gallery_next') }}"
            >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            </button>
        </div>
    @endif
</div>
