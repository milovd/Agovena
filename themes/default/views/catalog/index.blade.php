{{-- Needs no Livewire script: no wire: directives and no $wire from JS. Remove this line when that changes (see docs: Livewire on demand). --}}
@withoutLivewireScripts
@php
    $showExcerpt = ($themeConfig?->bool('catalog.show_excerpt', false) ?? false);
    $catalogImages = collect($products->all())
        ->map(static fn ($product): ?string => \App\Agovena\Media\ProductMedia::primaryUrl($product))
        ->merge(collect($categories->all())->map(static fn ($category): ?string => \App\Agovena\Media\PublicMedia::url($category->image_path)))
        ->filter()
        ->unique()
        ->values();
    $fallbackPromoImage = $catalogImages->first();
    // Highlights prefer a different picture than the promo so the two blocks never repeat one image.
    $fallbackHighlightImage = $catalogImages->get(1) ?? $catalogImages->first();
@endphp

<div class="store-home">
    @if ($isSearch)
        <section id="catalog" class="store-catalog" aria-labelledby="catalog-heading">
            <div class="store-section__header">
                <h1 id="catalog-heading" class="store-section__title">{{ __('storefront.search.heading') }}</h1>
                <p class="store-section__lede">{{ __('storefront.search.results_for', ['query' => $searchQuery]) }}</p>
            </div>

            @if ($products->isEmpty())
                <div class="store-empty" role="status">
                    <p class="store-empty__title">{{ __('storefront.search.no_products') }}</p>
                    <p class="store-empty__text">{!! __('storefront.search.try_different', ['url' => route('storefront.home')]) !!}</p>
                </div>
            @else
                @include('theme::partials.product-grid', ['products' => $products, 'showExcerpt' => $showExcerpt, 'priorityFirst' => true])
            @endif
        </section>
    @else
        @php $isPreview = app(\App\Agovena\Theme\ThemePreview::class)->isActive(); @endphp
        @foreach ($sections as $section)
            @php
                $type = $section['type'] ?? '';
                $sectionIndex = $loop->index;
            @endphp
            {{-- The customizer preview outlines and selects sections through this box-less wrapper. --}}
            @if ($isPreview)<div class="ag-preview-section" data-ag-section="{{ $sectionIndex }}" data-ag-section-label="{{ __('admin.appearance.customize.sections.types.'.$type) }}">@endif
            @if ($type === 'hero')
                @include('theme::sections.hero', [
                    'section' => $section,
                    'siteName' => $siteName,
                    'spotlightProducts' => $products,
                    'categories' => $categories,
                ])
            @elseif ($type === 'featured_categories')
                @include('theme::sections.featured-categories', ['section' => $section, 'categories' => $categories])
            @elseif ($type === 'featured_products')
                @php
                    $limit = (int) ($section['limit'] ?? 8);
                    $featured = $products->take($limit > 0 ? $limit : 8);
                @endphp
                @include('theme::sections.featured-products', [
                    'section' => $section,
                    'products' => $featured,
                    'showExcerpt' => $showExcerpt,
                ])
            @elseif ($type === 'promo_split')
                @include('theme::sections.promo-split', [
                    'section' => $section,
                    'fallbackImage' => $fallbackPromoImage,
                ])
            @elseif ($type === 'highlights')
                @include('theme::sections.highlights', ['section' => $section, 'fallbackImage' => $fallbackHighlightImage])
            @elseif ($type === 'faq')
                @include('theme::sections.faq', ['section' => $section])
            @elseif ($type === 'rich_text')
                @include('theme::sections.rich-text', ['section' => $section])
            @endif
            @if ($isPreview)</div>@endif
        @endforeach

        @if ($products->isEmpty() && collect($sections)->where('type', 'featured_products')->isEmpty())
            <section id="catalog" class="store-catalog" aria-labelledby="catalog-heading">
                <div class="store-empty" role="status">
                    <p class="store-empty__title">{{ __('storefront.catalog.empty_title') }}</p>
                    <p class="store-empty__text">{!! __('storefront.catalog.empty_text') !!}</p>
                </div>
            </section>
        @endif
    @endif
</div>
