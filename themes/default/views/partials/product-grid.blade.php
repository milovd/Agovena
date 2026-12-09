@php
    // Card width for srcset: the grid is 72rem wide at most (--theme-max minus the 1.5rem page padding on both
    // sides) with 1rem gaps between the configured cards per row.
    $perRow = max(2, min(4, (int) (app(\App\Agovena\Theme\ThemeManager::class)->config()->string('catalog.products_per_row', '4'))));
    $cardSizes = '(min-width: 76rem) '.(int) ceil((1152 - ($perRow - 1) * 16) / $perRow).'px, (min-width: 960px) calc((100vw - '.(2 + $perRow).'rem) / '.$perRow.'), (min-width: 640px) 50vw, 100vw';
    // The card photo covers a box with the configured image ratio (--theme-card-ratio).
    $cardRatio = app(\App\Agovena\Theme\ThemeManager::class)->config()->string('catalog.image_ratio', '1/1');
@endphp
<ul class="store-product-grid" role="list">
    @foreach ($products as $product)
        <li class="store-product-card">
            @include('theme::components.product-card', [
                'product' => $product,
                'showExcerpt' => $showExcerpt ?? true,
                'priorityImage' => ($priorityFirst ?? false) && $loop->first,
                'cardSizes' => $cardSizes,
                'cardRatio' => $cardRatio,
            ])
        </li>
    @endforeach
</ul>
