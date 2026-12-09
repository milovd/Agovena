@php
    $items = array_key_exists('items', $section) && is_array($section['items'])
        ? $section['items']
        : (is_array(__('storefront.highlights.defaults')) ? __('storefront.highlights.defaults') : []);
    $title = ($section['title'] ?? '') !== '' ? $section['title'] : __('storefront.highlights.title');
    $lede = ($section['lede'] ?? '') !== '' ? $section['lede'] : __('storefront.highlights.lede');
    $image = $section['image'] ?? '';
    $imageUrl = is_string($image) && $image !== ''
        ? (str_starts_with($image, 'http') ? $image : \App\Agovena\Media\PublicMedia::url($image))
        : null;
    $imageUrl ??= is_string($fallbackImage ?? null) ? $fallbackImage : null;
    $icons = [
        'cart' => '<path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
        'service' => '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01"/><path d="M7 16.5h.01"/>',
        'account' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>',
        'delivery' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5"/><path d="M12 12v9"/>',
        'support' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.4A8 8 0 1 1 21 12z"/>',
        'secure' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'returns' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    ];
@endphp
@if ($items !== [])
<section class="store-section store-highlights" aria-labelledby="highlights-heading">
    <div @class(['store-highlights__bento', 'store-highlights__bento--compact' => count($items) <= 2])>
        <figure @class(['store-highlights__feature', 'store-highlights__feature--plain' => ! $imageUrl])>
            @if ($imageUrl)
                {{-- Covers the feature tile: about 30rem x 27rem from 1216px, 39vw x 27rem from 1024px, full width x 20rem from 768px, full width x 19rem below. --}}
                <x-ag.image class="store-highlights__image" :src="$imageUrl" sizes="(min-width: 1216px) 30rem, (min-width: 1024px) 39vw, (min-width: 768px) 96vw, 96vw" :cover-ratio="[1.05, 0.9, 2.2, 0.95]" alt="" />
            @endif
            <figcaption class="store-highlights__caption">
                <h2 id="highlights-heading" class="store-highlights__title" @previewEdit($sectionIndex ?? null, 'title')>{{ $title }}</h2>
                @if ($lede !== '')
                    <p class="store-highlights__lede" @previewEdit($sectionIndex ?? null, 'lede')>{{ $lede }}</p>
                @endif
            </figcaption>
        </figure>

        {{-- A swipeable rail on phones, a 2x2 bento beside the image on wider screens. --}}
        <ul class="store-highlights__list" role="list" tabindex="0" aria-labelledby="highlights-heading">
            @foreach ($items as $itemIndex => $item)
                @php($iconPaths = $icons[$item['icon'] ?? ''] ?? $icons['cart'])
                <li class="store-highlights__item">
                    <span class="store-highlights__icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $iconPaths !!}</svg>
                    </span>
                    <div class="store-highlights__copy">
                        <h3 class="store-highlights__item-title" @previewEdit($sectionIndex ?? null, 'items.'.$itemIndex.'.title')>{{ $item['title'] ?? '' }}</h3>
                        @if (($item['text'] ?? '') !== '')
                            <p class="store-highlights__item-text" @previewEdit($sectionIndex ?? null, 'items.'.$itemIndex.'.text')>{{ $item['text'] }}</p>
                        @endif
                    </div>
                    <svg class="store-highlights__mark" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round">{!! $iconPaths !!}</svg>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
