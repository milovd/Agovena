{{-- Needs no Livewire script: no wire: directives and no $wire from JS. Remove this line when that changes (see docs: Livewire on demand). --}}
@withoutLivewireScripts
<article class="store-page">
    <nav class="store-breadcrumbs" aria-label="{{ __('storefront.breadcrumb_aria') }}">
        <a href="{{ route('storefront.home') }}">{{ __('storefront.nav.home') }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $page->title }}</span>
    </nav>
    <h1 class="store-title">{{ $page->title }}</h1>
    <div class="store-page__body">
        @if ($page->body_format === 'html')
            {!! app(\App\Agovena\Content\PageBodySanitizer::class)->sanitize((string) $page->body) !!}
        @else
            {!! nl2br(e($page->body ?? '')) !!}
        @endif
    </div>
</article>
