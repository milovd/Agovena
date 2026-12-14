@php
    $priceLabel = static fn (int $amount): string => $amount > 0
        ? '+'.\App\Support\MoneyFormatter::formatDisplay($amount, $product->currency)
        : '';
@endphp
@if (($purchaseOptions ?? collect())->isNotEmpty())
    <div class="store-product__options store-options">
        @foreach ($purchaseOptions as $option)
            @php
                $optionKey = 'optionSelections.'.$option->key;
                $providerChoices = ($dynamicOptionChoices ?? [])[$option->key] ?? null;
                $optionChoices = collect($providerChoices ?? $option->choices->where('is_active', true)->map(static fn ($choice) => [
                    'value' => (string) $choice->value,
                    'label' => (string) $choice->label,
                    'price_adjustment_amount' => (int) $choice->price_adjustment_amount,
                ])->values()->all());
                $groupHasPrice = $optionChoices->contains(static fn (array $choice): bool => (int) $choice['price_adjustment_amount'] > 0);
                $choiceFailed = isset(($optionChoiceErrors ?? [])[$option->key]);
                $optionInvalid = $errors->has($optionKey);
                $optionType = $option->type->value;
                $controlId = 'option-'.$option->id;
                $titleId = $controlId.'-title';
                $isGroup = in_array($optionType, ['radio', 'checkbox', 'toggle'], true);
            @endphp
            <section
                @class(['store-option', 'store-option--invalid' => $optionInvalid])
                wire:key="option-{{ $option->id }}"
                data-option="{{ $option->key }}"
                @if ($isGroup) role="group" aria-labelledby="{{ $titleId }}" @endif
            >
                @if ($optionType === 'slider')
                    @php
                        $sliderStops = $optionChoices->map(static fn (array $choice): array => [
                            'value' => (string) $choice['value'],
                            'label' => (string) $choice['label'],
                            'price' => $priceLabel((int) $choice['price_adjustment_amount']),
                        ]);
                        if (! $option->is_required) {
                            $sliderStops->prepend(['value' => '', 'label' => __('common.none'), 'price' => '']);
                        }
                        $sliderSelected = (string) ($optionSelections[$option->key] ?? '');
                        $sliderFound = $sliderStops->search(static fn (array $stop): bool => $stop['value'] === $sliderSelected);
                        $sliderIndex = $sliderFound === false ? 0 : (int) $sliderFound;
                        $sliderMax = max(0, $sliderStops->count() - 1);
                        $sliderFill = $sliderMax > 0 ? round($sliderIndex / $sliderMax * 100, 4) : 0;
                        $sliderCurrent = $sliderStops->get($sliderIndex);
                        $sliderId = 'option-slider-'.$option->id;
                    @endphp
                    <div class="store-slider__header">
                        <label class="store-option__title" id="{{ $titleId }}" for="{{ $sliderId }}">
                            {{ $option->label }}@if ($option->is_required)<span class="store-option__req" aria-hidden="true">*</span>@endif
                        </label>
                        @if ($sliderCurrent)
                            <output class="store-slider__value" for="{{ $sliderId }}" data-slider-output>{{ $sliderCurrent['label'] }}</output>
                        @endif
                    </div>
                @elseif ($isGroup)
                    <p class="store-option__title" id="{{ $titleId }}">
                        {{ $option->label }}@if ($option->is_required)<span class="store-option__req" aria-hidden="true">*</span>@endif
                    </p>
                @else
                    <label class="store-option__title" id="{{ $titleId }}" for="{{ $controlId }}">
                        {{ $option->label }}@if ($option->is_required)<span class="store-option__req" aria-hidden="true">*</span>@endif
                    </label>
                @endif

                @if (isset(($optionHints ?? [])[$option->key]) && ! $choiceFailed)
                    <p class="store-option__hint">{{ $optionHints[$option->key] }}</p>
                @endif

                @if ($providerChoices !== null && ! $choiceFailed)
                    {{-- The provider answers while a dependent option changes: show placeholders meanwhile. --}}
                    <div class="store-option__loading" wire:loading.grid wire:target="optionSelections" role="status">
                        <span class="store-skeleton store-skeleton--row"></span>
                        <span class="store-skeleton store-skeleton--row"></span>
                        <span class="store-option__loading-note"><x-ag.icon name="loader" :size="14" class="store-spin" /> {{ __('storefront.product.choices_loading') }}</span>
                    </div>
                @endif

                @if ($choiceFailed)
                    <div class="store-option__failed" role="alert">
                        <x-ag.icon name="circle-alert" :size="20" class="store-option__failed-icon" />
                        <div>
                            <strong>{{ __('storefront.product.choices_failed_title', ['option' => $option->label]) }}</strong>
                            <span>{{ __('storefront.product.choices_failed_hint') }}</span>
                        </div>
                        <button type="button" class="store-btn store-btn--outline store-option__retry" wire:click="$refresh">
                            <x-ag.icon name="refresh-cw" :size="16" /> {{ __('storefront.product.try_again') }}
                        </button>
                    </div>
                @elseif ($optionType === 'slider')
                    @if ($sliderStops->isNotEmpty())
                        <div
                            class="store-slider"
                            x-data="storefrontOptionSlider"
                            data-option-key="{{ $option->key }}"
                            data-stops='@json($sliderStops->all())'
                            data-count="{{ $sliderStops->count() }}"
                            @if ($providerChoices !== null) wire:loading.remove wire:target="optionSelections" @endif
                        >
                            <input
                                id="{{ $sliderId }}"
                                class="store-slider__input"
                                type="range"
                                min="0"
                                max="{{ $sliderMax }}"
                                step="1"
                                value="{{ $sliderIndex }}"
                                data-index="{{ $sliderIndex }}"
                                aria-valuetext="{{ $sliderCurrent['label'] }}"
                                style="--fill: {{ $sliderFill }}%"
                                x-ref="input"
                                x-on:input="preview"
                                x-on:change="commit"
                                @disabled($sliderMax === 0)
                            >
                            <div class="store-slider__ticks" aria-hidden="true">
                                @foreach ($sliderStops as $stopIndex => $stop)
                                    <span
                                        @class(['store-slider__tick', 'is-active' => $stopIndex === $sliderIndex])
                                        style="--pos: {{ $sliderMax > 0 ? round($stopIndex / $sliderMax * 100, 4) : 0 }}%"
                                        data-index="{{ $stopIndex }}"
                                        x-on:click="pick"
                                    >
                                        <span class="store-slider__tick-label">{{ $stop['label'] }}</span>
                                        @if ($stop['price'] !== '')
                                            <span class="store-slider__tick-price">{{ $stop['price'] }}</span>
                                        @endif
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @elseif ($optionType === 'select')
                    <select id="{{ $controlId }}" class="store-input store-option__select" wire:model.live="{{ $optionKey }}" @if ($providerChoices !== null) wire:loading.attr="disabled" wire:target="optionSelections" @endif>
                        <option value="">{{ __('storefront.product.choose_option') }}</option>
                        @foreach ($optionChoices as $choice)
                            <option value="{{ $choice['value'] }}">
                                {{ $choice['label'] }}
                                @if ($choice['price_adjustment_amount'] > 0)
                                    ({{ $priceLabel((int) $choice['price_adjustment_amount']) }})
                                @endif
                            </option>
                        @endforeach
                    </select>
                @elseif ($optionType === 'radio')
                    <div class="store-option__choices" @if ($providerChoices !== null) wire:loading.remove wire:target="optionSelections" @endif>
                        @foreach ($optionChoices as $choice)
                            <label class="store-option__tile store-check">
                                <input type="radio" value="{{ $choice['value'] }}" wire:model.live="{{ $optionKey }}">
                                <span class="store-option__tile-body">
                                    <span class="store-option__tile-label">{{ $choice['label'] }}</span>
                                    @if ($choice['price_adjustment_amount'] > 0)
                                        <span class="store-option__tile-price">{{ $priceLabel((int) $choice['price_adjustment_amount']) }}</span>
                                    @elseif ($groupHasPrice)
                                        <span class="store-option__tile-price store-option__tile-price--included">{{ __('storefront.product.included') }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($optionType === 'checkbox')
                    <div class="store-option__choices store-option__choices--rows" @if ($providerChoices !== null) wire:loading.remove wire:target="optionSelections" @endif>
                        @foreach ($optionChoices as $choice)
                            <label class="store-option__tile store-option__tile--row store-check">
                                <input type="checkbox" value="{{ $choice['value'] }}" wire:model.live="{{ $optionKey }}">
                                <span class="store-option__tile-body">
                                    <span class="store-option__tile-label">{{ $choice['label'] }}</span>
                                    @if ($choice['price_adjustment_amount'] > 0)
                                        <span class="store-option__tile-price">{{ $priceLabel((int) $choice['price_adjustment_amount']) }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($optionType === 'toggle')
                    <label class="store-option__tile store-option__tile--row store-check">
                        <input type="checkbox" role="switch" wire:model.live="{{ $optionKey }}">
                        <span class="store-option__tile-body">
                            <span class="store-option__tile-label">{{ __('storefront.product.enable_option') }}</span>
                            @if ($option->price_adjustment_amount > 0)
                                <span class="store-option__tile-price">{{ $priceLabel((int) $option->price_adjustment_amount) }}</span>
                            @endif
                        </span>
                    </label>
                @elseif ($optionType === 'number')
                    <input id="{{ $controlId }}" class="store-input" type="number" wire:model.live="{{ $optionKey }}">
                @elseif ($optionType === 'textarea')
                    <textarea id="{{ $controlId }}" class="store-input" rows="5" maxlength="{{ (int) ($option->constraints['max_length'] ?? 5000) }}" wire:model.live="{{ $optionKey }}"></textarea>
                @else
                    <input id="{{ $controlId }}" class="store-input" type="text" wire:model.live="{{ $optionKey }}">
                @endif

                @error($optionKey)
                    <p class="store-field__error store-option__error" role="alert"><x-ag.icon name="circle-alert" :size="16" /> {{ $message }}</p>
                @enderror
            </section>
        @endforeach
    </div>
@endif
