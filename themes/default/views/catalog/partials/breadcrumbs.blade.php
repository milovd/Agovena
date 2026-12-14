{{--
    The full storefront trail: Home / parent categories / category / product / step.
    Product, category and configure pages all use it, so the trail never shrinks to the product alone.

    Parameters:
      category   deepest Category of the trail (optional); its parents are walked up to the root
      trail      items after the categories: list of ['label' => ..., 'url' => string|null]; the last one is the current page
      compact    smaller type for product pages (default true)
      categoryIsCurrent   the category itself is the current page (category listing)
--}}
@php
    $chain = [];
    $seen = [];
    for ($node = $category ?? null; $node !== null && ! in_array($node->id, $seen, true) && count($chain) < 12; $node = $node->parent) {
        array_unshift($chain, $node);
        $seen[] = $node->id;
    }

    $items = [['label' => __('storefront.nav.home'), 'url' => route('storefront.home')]];
    foreach ($chain as $index => $node) {
        $isCurrent = ($categoryIsCurrent ?? false) && $index === array_key_last($chain);
        $items[] = [
            'label' => $node->localizedName(),
            'url' => $isCurrent ? null : route('storefront.category', $node->slug),
        ];
    }
    foreach ($trail ?? [] as $item) {
        $items[] = $item;
    }
@endphp

<nav class="store-breadcrumbs{{ ($compact ?? true) ? ' store-breadcrumbs--compact' : '' }}" aria-label="{{ __('storefront.breadcrumb_aria') }}">
    @foreach ($items as $item)
        @if (! $loop->first)
            <span aria-hidden="true">/</span>
        @endif
        @if ($loop->last || empty($item['url']))
            <span @if ($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
        @else
            <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
        @endif
    @endforeach
</nav>
