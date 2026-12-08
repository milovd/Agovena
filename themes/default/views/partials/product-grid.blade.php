@php
    // Card width for srcset: the grid caps at --theme-max (76rem) with the configured cards per row.
    $perRow = max(2, min(4, (int) (app(\App\Agovena\Theme\ThemeManager::class)->config()->string('catalog.products_per_row', '4'))));
    $cardSizes = '(min-width: 76rem) '.(int) ceil(1216 / $perRow).'px, (min-width: 960px) '.(int) floor(100 / $perRow).'vw, (min-width: 640px) 50vw, 100vw';
@endphp
<ul class="store-product-grid" role="list">
    @foreach ($products as $product)
        <li class="store-product-card">
            @include('theme::components.product-card', [
                'product' => $product,
                'showExcerpt' => $showExcerpt ?? true,
                'priorityImage' => ($priorityFirst ?? false) && $loop->first,
                'cardSizes' => $cardSizes,
            ])
        </li>
    @endforeach
</ul>
