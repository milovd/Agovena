@php
    $imagePath = $product->image_path ?: $product->images->first()?->path;
    $imageUrl = $imagePath ? \App\Agovena\Media\PublicMedia::url($imagePath) : null;
    $units = max(1, min(99, (int) $quantity));
    $total = $configuredPrice === null ? null : \App\Agovena\Money\Money::of($configuredPrice->amount * $units, $configuredPrice->currency);
    $selectionErrors = collect($errors->keys())->filter(static fn (string $key): bool => str_starts_with($key, 'optionSelections.'))->values();
    $lineAmount = static fn (int $amount): string => $amount > 0 ? '+'.\App\Support\MoneyFormatter::format($amount, $configuredPrice->currency) : __('storefront.product.included');
@endphp

@include('theme::partials.font-preload')

<article class="store-configure">
    @include('theme::catalog.partials.breadcrumbs', [
        'category' => $product->category,
        'trail' => [
            ['label' => $product->localizedName(), 'url' => route('storefront.product', $product->slug)],
            ['label' => __('storefront.product.configure_breadcrumb')],
        ],
    ])

    <header class="store-configure__head">
        <p class="store-configure__eyebrow">{{ __('storefront.product.configure_eyebrow') }}</p>
        <h1 id="product-configuration-heading" class="store-configure__title">{{ __('storefront.product.configure_title', ['product' => $product->name]) }}</h1>
        <p class="store-configure__lede">{{ __('storefront.product.configure_lede') }}</p>
    </header>

    <form wire:submit="continueConfiguration" class="store-product__form store-configure__layout" aria-labelledby="product-configuration-heading">
        <div class="store-configure__main">
            @if ($selectionErrors->isNotEmpty())
                <div class="store-configure__alert" role="alert">
                    <x-ag.icon name="circle-alert" :size="20" class="store-configure__alert-icon" />
                    <div>
                        <strong>{{ __('storefront.product.configure_check_options') }}</strong>
                        <span>{{ $errors->first($selectionErrors->first()) }}</span>
                    </div>
                </div>
            @endif

            @include('theme::partials.product-options')

            @error('quantity') <p class="store-field__error" role="alert">{{ $message }}</p> @enderror
            @error('product') <p class="store-field__error" role="alert">{{ $message }}</p> @enderror
        </div>

        <aside class="store-configure-summary" aria-labelledby="configuration-summary-heading">
            <div class="store-configure-summary__head">
                <div class="store-configure-summary__thumb">
                    @if ($imageUrl)
                        <x-ag.image :src="$imageUrl" sizes="3.5rem" cover-ratio="1 / 1" :alt="''" loading="eager" />
                    @else
                        <span class="store-product-card__placeholder"></span>
                    @endif
                </div>
                <div class="store-configure-summary__title">
                    <p class="store-configure-summary__eyebrow">{{ __('storefront.product.configure_summary') }}</p>
                    <h2 id="configuration-summary-heading">{{ $product->localizedName() }}</h2>
                </div>
            </div>

            <div class="store-configure-summary__lines">
                @if ($priceBreakdown !== null)
                    <dl>
                        <div class="store-configure-summary__line">
                            <dt>{{ __('storefront.product.base_price') }}</dt>
                            <dd>{{ \App\Support\MoneyFormatter::format($priceBreakdown['base']) }}</dd>
                        </div>
                        @foreach ($priceBreakdown['lines'] as $line)
                            <div class="store-configure-summary__line" wire:key="summary-{{ $line['key'] }}">
                                <dt>{{ $line['display'] !== '' ? $line['label'].', '.$line['display'] : $line['label'] }}</dt>
                                <dd>{{ $lineAmount($line['amount']) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="store-configure-summary__unknown">{{ __('storefront.product.select_options_for_price') }}</p>
                @endif
            </div>

            <div class="store-configure-summary__qty">
                <label for="configuration-quantity">{{ __('storefront.product.quantity') }}</label>
                <div
                    class="store-qty"
                    role="group"
                    aria-label="{{ __('storefront.product.quantity') }}"
                    x-data="storefrontQuantity"
                    data-min="1"
                    data-max="99"
                >
                    <button type="button" class="store-qty__btn" @click="decrement()" aria-label="{{ __('storefront.product.decrease') }}">−</button>
                    <input id="configuration-quantity" class="store-qty__input" type="number" min="1" max="99" value="{{ $quantity }}" wire:model.live.debounce.300ms="quantity" x-ref="input" @change="normalize()">
                    <button type="button" class="store-qty__btn" @click="increment()" aria-label="{{ __('storefront.product.increase') }}">+</button>
                </div>
            </div>

            <div class="store-configure-summary__bar">
                <div class="store-configure-summary__total" aria-live="polite">
                    @if ($total)
                        <span class="store-configure-summary__total-label">{{ __('storefront.product.total') }}</span>
                        <strong class="store-configure-summary__total-amount">{{ \App\Support\MoneyFormatter::format($total) }}</strong>
                    @else
                        <span class="store-configure-summary__total-unknown">{{ __('storefront.product.select_options_for_price') }}</span>
                    @endif
                </div>
                <button type="submit" @class(['store-btn', 'store-configure-summary__submit', 'is-unavailable' => $total === null]) @disabled($total === null) wire:loading.attr="disabled" wire:target="continueConfiguration">
                    <span wire:loading.remove wire:target="continueConfiguration">{{ __('storefront.checkout.continue') }} <x-ag.icon name="arrow-right" :size="18" /></span>
                    <span class="store-configure-summary__busy" wire:loading.flex wire:target="continueConfiguration"><x-ag.icon name="loader" :size="18" class="store-spin" /> {{ __('storefront.product.working') }}</span>
                </button>
            </div>
        </aside>
    </form>
</article>
