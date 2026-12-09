@if ($categories->isNotEmpty())
@php
    $tileTone = ['tone-a', 'tone-b', 'tone-c', 'tone-d'];
@endphp
<section id="categories" class="store-section store-categories" aria-labelledby="categories-heading">
    <div class="store-section__header store-section__header--row">
        <div>
            <h2 id="categories-heading" class="store-section__title" @previewEdit($sectionIndex ?? null, 'title')>{{ ($section['title'] ?? '') !== '' ? $section['title'] : __('storefront.theme_defaults.featured_categories.title') }}</h2>
            @if (! empty($section['lede']))
                <p class="store-section__lede" @previewEdit($sectionIndex ?? null, 'lede')>{{ $section['lede'] }}</p>
            @endif
        </div>
        <a class="store-section__link" href="{{ route('storefront.categories') }}"><span @previewKey('storefront.nav.all_categories')>{{ __('storefront.nav.all_categories') }}</span></a>
    </div>
    <ul class="store-promo-tiles" role="list">
        @foreach ($categories->take(4) as $index => $category)
            <li>
                <a class="store-promo-tile store-promo-tile--{{ $tileTone[$index % 4] }}" href="{{ route('storefront.category', $category->slug) }}">
                    <span class="store-promo-tile__copy">
                        <span class="store-promo-tile__name">{{ $category->localizedName() }}</span>
                        @php $tileCount = (int) $category->products_count; @endphp
                        <span class="store-promo-tile__meta" @previewKey(\App\Agovena\Theme\EditableTexts::countKey('storefront.home.category_products', $tileCount), ['count' => $tileCount])>{{ \App\Agovena\Theme\EditableTexts::count('storefront.home.category_products', $tileCount) }}</span>
                    </span>
                    <span class="store-promo-tile__media" aria-hidden="true">
                        @php $categoryImageUrl = \App\Agovena\Media\PublicMedia::url($category->image_path); @endphp
                        @if ($categoryImageUrl)
                            <x-ag.image :src="$categoryImageUrl" sizes="(min-width: 960px) 10rem, 25vw" cover-ratio="1 / 1" alt="" />
                        @else
                            <span class="store-promo-tile__fallback">{{ mb_substr($category->localizedName(), 0, 1) }}</span>
                        @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
@endif
