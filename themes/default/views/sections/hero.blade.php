@php
    $products = collect($spotlightProducts ?? []);

    // Every active category (roots and their children) is a candidate; nothing is tied to one store setup.
    $allCategories = collect($categories ?? [])
        ->flatMap(static fn ($category) => collect([$category])->merge(
            $category->relationLoaded('children') ? $category->children : []
        ))
        ->values();
    $categoryImage = static fn ($category): ?string => \App\Agovena\Media\PublicMedia::url($category->image_path);
    $productCount = static fn ($category): int => (int) ($category->products_count ?? 0)
        + ($category->relationLoaded('children') ? (int) $category->children->sum('products_count') : 0);

    // Spotlight tile: the category with an image and the most active products.
    $spotlightCategory = $allCategories
        ->filter(static fn ($category): bool => $categoryImage($category) !== null)
        ->sort(static fn ($a, $b): int => [$productCount($b), (string) $a->name] <=> [$productCount($a), (string) $b->name])
        ->first();

    $withImage = $products
        ->map(static fn ($product): array => [
            'product' => $product,
            'image' => \App\Agovena\Media\ProductMedia::primaryUrl($product),
        ])
        ->filter(static fn (array $item): bool => is_string($item['image']) && $item['image'] !== '')
        ->values();

    // Featured tile: the first product with an image, preferably outside the spotlight category.
    $featured = $withImage->first(
        static fn (array $item): bool => $spotlightCategory === null
            || (int) $item['product']->category_id !== (int) $spotlightCategory->id
    ) ?? $withImage->first();

    $spotlight = null;
    if ($spotlightCategory !== null) {
        $spotlight = [
            'title' => $spotlightCategory->localizedName(),
            'category' => $spotlightCategory->id,
            'image' => $categoryImage($spotlightCategory),
            'href' => route('storefront.category', $spotlightCategory->slug),
        ];
    } else {
        $fallbackItem = $withImage->first(static fn (array $item): bool => $item['image'] !== ($featured['image'] ?? null));
        if ($fallbackItem !== null) {
            $spotlight = [
                'title' => __('storefront.hero.spotlight_fallback'),
                'image' => $fallbackItem['image'],
                'href' => ($section['cta_href'] ?? '') !== '' ? $section['cta_href'] : '#catalog',
            ];
        }
    }

    // Catalog tile thumbnails: other category images first, then product images.
    $usedImages = array_values(array_filter([$spotlight['image'] ?? null, $featured['image'] ?? null]));
    $thumbs = $allCategories
        ->map($categoryImage)
        ->merge($withImage->pluck('image'))
        ->filter(static fn (?string $url): bool => is_string($url) && $url !== '' && ! in_array($url, $usedImages, true))
        ->unique()
        ->take(2)
        ->values();

    $categoryTotal = $allCategories->count();

    $promises = array_key_exists('promises', $section ?? [])
        ? $section['promises']
        : app(\App\Agovena\Theme\ThemeManager::class)->config()->defaultItems('promises');

    $accountLinks = auth()->check() ? [
        ['key' => 'storefront.hero.orders', 'href' => route('customer.orders.index')],
        ['key' => 'storefront.hero.support', 'href' => route('customer.tickets.index')],
        ['key' => 'storefront.hero.account_settings', 'href' => route('customer.profile')],
    ] : [
        ['key' => 'storefront.nav.login', 'href' => route('login')],
        ['key' => 'storefront.nav.register', 'href' => route('register')],
    ];

    $promiseIcons = [
        'returns' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'delivery' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5"/><path d="M12 12v9"/>',
        'support' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.4A8 8 0 1 1 21 12z"/>',
        'secure' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'quality' => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'time' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    ];
    $tileArrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>';
    $rowArrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>';
    $title = ($section['title'] ?? '') !== '' ? $section['title'] : ($siteName ?? '');
@endphp

<section
    class="store-hero{{ $featured === null ? ' store-hero--no-product' : '' }}"
    aria-labelledby="hero-heading"
>
    <div class="store-hero__copy">
        <div class="store-hero__intro">
            {{-- A short title (the store name by default) is shown as a wordmark. --}}
            <h1 id="hero-heading" @class(['store-hero__title', 'store-hero__title--wordmark' => mb_strlen($title) <= 18]) @previewEdit($sectionIndex ?? null, 'title')>{{ $title }}</h1>

            @if (! empty($section['lede']))
                <p class="store-hero__lede" @previewEdit($sectionIndex ?? null, 'lede')>{{ $section['lede'] }}</p>
            @endif

            <div class="store-hero__actions">
                @if (! empty($section['cta_label']))
                    <a class="store-btn store-btn--primary store-btn--hero" href="{{ ($section['cta_href'] ?? '') !== '' ? $section['cta_href'] : '#catalog' }}">
                        <span @previewEdit($sectionIndex ?? null, 'cta_label')>{{ $section['cta_label'] }}</span>
                        {!! $rowArrow !!}
                    </a>
                @endif
                {{-- Secondary action as a quiet text link, so the primary button leads. --}}
                <a class="store-hero__link" href="{{ route('storefront.categories') }}">
                    <span @previewKey('storefront.nav.browse_categories')>{{ __('storefront.nav.browse_categories') }}</span>
                    {!! $rowArrow !!}
                </a>
            </div>
        </div>

        @if ($promises !== [])
            <ul class="store-hero__promises" role="list">
                @foreach ($promises as $promiseIndex => $promise)
                    <li class="store-hero__promise">
                        <span class="store-hero__promise-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $promiseIcons[$promise['icon']] ?? $promiseIcons['returns'] !!}</svg>
                        </span>
                        <span class="store-hero__promise-text">
                            <strong @previewEdit($sectionIndex ?? null, 'promises.'.$promiseIndex.'.title')>{{ $promise['title'] }}</strong>
                            @if ($promise['text'] !== '')
                                <span @previewEdit($sectionIndex ?? null, 'promises.'.$promiseIndex.'.text')>{{ $promise['text'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="store-hero__bento">
        @if ($spotlight !== null)
            <a class="store-hero__tile store-hero__tile--spotlight" href="{{ $spotlight['href'] }}">
                {{-- The cover fills the tile (object-fit: cover). Box ratios per sizes entry are the narrowest measured: at most 22rem x 23rem from 900px, 60vw x 20.25rem from 640px.
                     Below 640px the box is 100vw - 3rem wide and 16rem high, so a 3:2 box of max(100vw - 3rem, 24rem) covers it.
                     As the first section this cover is the LCP image, so its download starts from the <head>. --}}
                <x-ag.image class="store-hero__cover" :src="$spotlight['image']" sizes="(min-width: 900px) 22rem, (min-width: 640px) 60vw, max(100vw - 3rem, 24rem)" :cover-ratio="[0.95, 1.15, 1.5]" alt="" loading="eager" fetchpriority="high" :preload="($sectionIndex ?? null) === 0" />
                <span class="store-hero__tile-foot">
                    @if (isset($spotlight['category']))
                        <span class="store-hero__tile-title">{{ $spotlight['title'] }}</span>
                    @else
                        <span class="store-hero__tile-title" @previewKey('storefront.hero.spotlight_fallback')>{{ $spotlight['title'] }}</span>
                    @endif
                    <span class="store-hero__tile-link store-hero__tile-link--light">{!! $tileArrow !!}</span>
                </span>
            </a>
        @else
            <a class="store-hero__tile store-hero__tile--spotlight store-hero__tile--plain" href="{{ ($section['cta_href'] ?? '') !== '' ? $section['cta_href'] : '#catalog' }}">
                <span class="store-hero__tile-foot">
                    <span class="store-hero__tile-title" @previewKey('storefront.hero.spotlight_fallback')>{{ __('storefront.hero.spotlight_fallback') }}</span>
                    <span class="store-hero__tile-link store-hero__tile-link--light">{!! $tileArrow !!}</span>
                </span>
            </a>
        @endif

        @if ($featured !== null)
            @php
                $featuredProduct = $featured['product'];
                $featuredPrice = \App\Support\MoneyFormatter::formatProduct($featuredProduct);
            @endphp
            <a class="store-hero__tile store-hero__tile--product" href="{{ route('storefront.product', $featuredProduct->slug) }}">
                <span class="store-hero__product-media">
                    {{-- Covers its box: at most 15rem x 18.25rem from 900px, 37vw x 15.5rem from 640px. Below 640px the box is
                         50vw - 2.875rem wide and at least 8rem high, so a 3:2 box of max(50vw - 2.875rem, 12rem) covers it. --}}
                    <x-ag.image :src="$featured['image']" sizes="(min-width: 900px) 15rem, (min-width: 640px) 37vw, max(50vw - 2.875rem, 12rem)" :cover-ratio="[0.8, 0.9, 1.5]" alt="" loading="eager" />
                </span>
                <span class="store-hero__tile-foot store-hero__tile-foot--product">
                    <span class="store-hero__product-meta">
                        <span class="store-hero__product-name" data-ag-content>{{ $featuredProduct->localizedName() }}</span>
                        @if ($featuredPrice !== null)
                            <span class="store-hero__product-price">{{ $featuredPrice }}</span>
                        @endif
                    </span>
                    <span class="store-hero__tile-link store-hero__tile-link--contrast">{!! $tileArrow !!}</span>
                </span>
            </a>
        @endif

        <nav class="store-hero__tile store-hero__tile--account" aria-labelledby="hero-account-heading">
            <h2 id="hero-account-heading" class="store-hero__account-title" @previewKey('storefront.hero.account_heading')>{{ __('storefront.hero.account_heading') }}</h2>
            <ul class="store-hero__account-list" role="list">
                @foreach ($accountLinks as $link)
                    <li><a href="{{ $link['href'] }}"><span @previewKey($link['key'])>{{ __($link['key']) }}</span>{!! $rowArrow !!}</a></li>
                @endforeach
            </ul>
        </nav>

        <a class="store-hero__tile store-hero__tile--catalog" href="{{ route('storefront.categories') }}">
            @if ($categoryTotal > 0)
                <span class="store-hero__catalog-count" @previewKey(\App\Agovena\Theme\EditableTexts::countKey('storefront.hero.categories', $categoryTotal), ['count' => $categoryTotal])>{{ \App\Agovena\Theme\EditableTexts::count('storefront.hero.categories', $categoryTotal) }}</span>
            @endif
            @if ($thumbs->isNotEmpty())
                <span class="store-hero__thumbs" aria-hidden="true">
                    @foreach ($thumbs as $thumb)
                        <x-ag.image :src="$thumb" sizes="6rem" cover-ratio="1 / 1" alt="" />
                    @endforeach
                </span>
            @endif
            <span class="store-hero__tile-foot">
                <span class="store-hero__tile-title" @previewKey('storefront.hero.browse_catalog')>{{ __('storefront.hero.browse_catalog') }}</span>
                <span class="store-hero__tile-link store-hero__tile-link--invert">{!! $tileArrow !!}</span>
            </span>
        </a>
    </div>
</section>
