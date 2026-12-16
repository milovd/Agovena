{{--
    Preloads the latin body font for a page that shifts when DM Sans swaps in after first paint (a long
    breadcrumb wraps differently in the fallback font). Include it from the page view; the layout prints the
    `ag-font-preload` stack in its head, before the stylesheet. Other pages keep the lighter first paint.
--}}
@push('ag-font-preload')
<link rel="preload" as="font" type="font/woff2" href="{{ \Illuminate\Support\Facades\Vite::asset('themes/default/resources/fonts/dm-sans-normal-latin.woff2') }}" crossorigin>
@endpush
