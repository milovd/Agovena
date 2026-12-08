@php
    $image = $section['image'] ?? null;
    $imageUrl = null;
    if (is_string($image) && $image !== '') {
        $imageUrl = str_starts_with($image, 'http')
            ? $image
            : \App\Agovena\Media\PublicMedia::url($image);
    }
    $imageUrl ??= is_string($fallbackImage ?? null) ? $fallbackImage : null;
@endphp

<section class="store-section store-promo" aria-labelledby="promo-heading">
    <div @class(['store-promo__layout', 'store-promo__layout--text' => ! $imageUrl])>
        <div class="store-promo__copy">
            @if (! empty($section['title']))
                <h2 id="promo-heading" class="store-promo__title" @previewEdit($sectionIndex ?? null, 'title')>{{ $section['title'] }}</h2>
            @endif
            @if (! empty($section['body']))
                <p class="store-promo__body" @previewEdit($sectionIndex ?? null, 'body')>{{ $section['body'] }}</p>
            @endif
            @if (! empty($section['cta_label']))
                <a class="store-promo__cta" href="{{ $section['cta_href'] ?? '#catalog' }}">
                    <span @previewEdit($sectionIndex ?? null, 'cta_label')>{{ $section['cta_label'] }}</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
                </a>
            @endif
        </div>
        @if ($imageUrl)
            <div class="store-promo__media" aria-hidden="true">
                <x-ag.image :src="$imageUrl" sizes="(min-width: 960px) 40vw, (min-width: 640px) 50vw, 85vw" alt="" />
            </div>
        @endif
    </div>
</section>
