<a class="store-product-card__link" href="{{ route('storefront.product', $product->slug) }}">
    <div class="store-product-card__media">
        @php $image = \App\Agovena\Media\ProductMedia::primaryImage($product); @endphp
        @if ($image)
            {{-- $priorityImage marks the first card of a page that opens with the grid: it is the LCP image. --}}
            <x-ag.image
                :image="$image"
                :sizes="$cardSizes ?? '(min-width: 960px) 25vw, (min-width: 640px) 50vw, 100vw'"
                :cover-ratio="$cardRatio ?? app(\App\Agovena\Theme\ThemeManager::class)->config()->string('catalog.image_ratio', '1/1')"
                alt=""
                :loading="($priorityImage ?? false) ? 'eager' : 'lazy'"
                :fetchpriority="($priorityImage ?? false) ? 'high' : 'auto'"
            />
        @else
            <span class="store-product-card__placeholder" aria-hidden="true"></span>
        @endif
    </div>
    <div class="store-product-card__body">
        @if ($product->category)
            <p class="store-product-card__meta">{{ $product->category->localizedName() }}</p>
        @endif
        <h3 class="store-product-card__name" data-ag-content>{{ $product->localizedName() }}</h3>
        @if (($showExcerpt ?? false) && $product->localizedDescription())
            <p class="store-product-card__excerpt">{{ \Illuminate\Support\Str::limit(strip_tags((string) $product->localizedDescription()), 72) }}</p>
        @endif
        <div class="store-product-card__footer">
            @php $formattedPrice = \App\Support\MoneyFormatter::formatProduct($product); @endphp
            @if ($formattedPrice !== null)
                <p class="store-product-card__price">{{ $formattedPrice }}</p>
            @else
                <p class="store-product-card__price store-product-card__price--unavailable">{{ __('storefront.product.not_available_in_currency') }}</p>
            @endif
            <span class="store-product-card__cta" aria-hidden="true" title="{{ __('storefront.product.view_product') }}">
                <svg class="store-product-card__cta-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 12h14"/>
                    <path d="m13 6 6 6-6 6"/>
                </svg>
            </span>
            <span class="visually-hidden">{{ __('storefront.product.view_named', ['name' => $product->localizedName()]) }}</span>
        </div>
    </div>
</a>
