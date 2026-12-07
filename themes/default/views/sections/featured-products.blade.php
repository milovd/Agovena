<section id="catalog" class="store-section store-catalog" aria-labelledby="featured-heading">
    <div class="store-section__header">
        <h2 id="featured-heading" class="store-section__title" @previewEdit($sectionIndex ?? null, 'title')>{{ ($section['title'] ?? '') !== '' ? $section['title'] : __('storefront.theme_defaults.featured_products.title') }}</h2>
        @if (! empty($section['lede']))
            <p class="store-section__lede" @previewEdit($sectionIndex ?? null, 'lede')>{{ $section['lede'] }}</p>
        @endif
    </div>

    @if ($products->isEmpty())
        <div class="store-empty" role="status">
            <p class="store-empty__title" @previewKey('storefront.catalog.empty_title')>{{ __('storefront.catalog.empty_title') }}</p>
            <p class="store-empty__text" @previewKey('storefront.catalog.section_empty_text')>{{ __('storefront.catalog.section_empty_text') }}</p>
        </div>
    @else
        @include('theme::partials.product-grid', ['products' => $products, 'showExcerpt' => $showExcerpt])
    @endif
</section>
