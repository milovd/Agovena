@php
    use Illuminate\Support\Facades\Lang;

    $translate = static fn (?string $value): ?string => $value === null ? null : (Lang::has($value) ? __($value) : $value);
@endphp

<div class="admin-page theme-customizer">
    <x-ag.page-header
        :heading="__('admin.appearance.customize.heading', ['theme' => $theme->name])"
        :lede="__('admin.appearance.customize.lede')"
    >
        <x-slot:back>
            <x-ag.back :href="route('admin.appearance.themes')" :label="__('admin.appearance.themes.title')" />
        </x-slot:back>
        <x-slot:actions>
            <a class="ag-btn ag-btn--secondary" href="{{ route('admin.appearance.themes') }}">
                <x-ag.icon name="palette" :size="16" />
                {{ __('admin.appearance.customize.all_themes') }}
            </a>
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    <div class="theme-customizer__tabs">
        @include('livewire.admin.partials.tabs', [
            'active' => $tab,
            'tabs' => $tabs,
            'ariaLabel' => __('admin.appearance.customize.navigation_aria'),
        ])
    </div>

    <form class="theme-customizer__workspace" wire:submit="save">
        @if ($tab !== 'homepage')
            @php
                $groupKeys = match ($tab) {
                    'header' => ['header'],
                    'storefront' => ['footer', 'catalog'],
                    default => ['appearance', 'branding'],
                };
            @endphp

            <section class="theme-customizer__panel" aria-labelledby="customizer-{{ $tab }}-heading">
                <header class="theme-customizer__panel-heading">
                    <x-ag.icon :name="match ($tab) { 'header' => 'menu', 'storefront' => 'store', default => 'palette' }" :size="22" class="theme-customizer__heading-icon" />
                    <div>
                        <p class="theme-customizer__eyebrow">{{ $tabs[$tab] }}</p>
                        <h2 id="customizer-{{ $tab }}-heading">{{ __('admin.appearance.customize.tab_heading_'.$tab) }}</h2>
                        <p>{{ __('admin.appearance.customize.tab_help_'.$tab) }}</p>
                    </div>
                </header>

                <div class="theme-customizer__settings-grid">
                    @foreach ($groupKeys as $groupKey)
                        @if (isset($groups[$groupKey]))
                            @php $groupLabelKey = 'admin.appearance.customize.groups.'.$groupKey; @endphp
                            <fieldset class="theme-customizer__card theme-customizer__card--{{ $groupKey }}" wire:key="group-{{ $groupKey }}">
                                <legend class="theme-customizer__card-title">
                                    <x-ag.icon :name="match ($groupKey) { 'appearance' => 'sun', 'branding' => 'palette', 'header' => 'menu', 'footer' => 'layout-template', default => 'shopping-bag' }" :size="17" class="theme-customizer__card-icon" />
                                    <span>{{ Lang::has($groupLabelKey) ? __($groupLabelKey) : ucfirst(str_replace('_', ' ', $groupKey)) }}</span>
                                </legend>
                                <div class="theme-customizer__fields">
                                    @foreach ($groups[$groupKey] as $field)
                                        @if (! in_array($field->type, ['sections', 'usp_items'], true))
                                            @php $fieldId = 'tf-'.md5($field->key); @endphp
                                            <div class="ag-field" wire:key="field-{{ $field->key }}">
                                                @if ($field->type === 'boolean')
                                                    <x-ag.switch
                                                        :id="$fieldId"
                                                        wire:model="values.{{ $field->key }}"
                                                        value="1"
                                                        :label="$translate($field->label)"
                                                    />
                                                @elseif ($field->type === 'select')
                                                    <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                                                    <select id="{{ $fieldId }}" class="ag-select" wire:model="values.{{ $field->key }}">
                                                        @foreach ($field->options ?? [] as $option)
                                                            @php $optionLabelKey = 'admin.appearance.theme_options.'.$field->key.'.'.$option; @endphp
                                                            <option value="{{ $option }}">
                                                                @if ($field->key === 'appearance.default_color_mode')
                                                                    {{ __('admin.appearance.customize.color_modes.'.$option) }}
                                                                @else
                                                                    {{ Lang::has($optionLabelKey) ? __($optionLabelKey) : $option }}
                                                                @endif
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @elseif ($field->type === 'color')
                                                    <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                                                    <div class="theme-customizer__color-field">
                                                        <input id="{{ $fieldId }}" class="theme-customizer__color" type="color" wire:model="values.{{ $field->key }}">
                                                        <code>{{ data_get($values, $field->key) }}</code>
                                                    </div>
                                                @else
                                                    <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                                                    <input id="{{ $fieldId }}" class="ag-input" type="text" wire:model="values.{{ $field->key }}">
                                                @endif
                                                @if ($field->help)
                                                    <p class="ag-field__help">{{ $translate($field->help) }}</p>
                                                @endif
                                                @error('values.'.$field->key)
                                                    <p class="ag-field__error" role="alert">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                    @endforeach
                </div>
                @if ($tab === 'header')
                    <div class="theme-customizer__subpanel">
                        <div class="theme-customizer__subpanel-heading">
                            <x-ag.icon name="shield" :size="20" class="theme-customizer__heading-icon" />
                            <div>
                                <p class="theme-customizer__eyebrow">{{ __('admin.appearance.customize.usp.legend') }}</p>
                                <h3>{{ __('admin.appearance.customize.usp.heading') }}</h3>
                                <p>{{ __('admin.appearance.customize.usp.help') }}</p>
                            </div>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addUspItem">
                                <x-ag.icon name="plus" :size="16" />
                                {{ __('admin.appearance.customize.usp.add') }}
                            </button>
                        </div>

                        <div class="theme-customizer__repeaters">
                            @forelse ($uspItems as $index => $usp)
                                <article class="theme-customizer__repeater" wire:key="usp-{{ $index }}">
                                    <header class="theme-customizer__repeater-heading">
                                        <div class="theme-customizer__repeater-number">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</div>
                                        <div>
                                            <h3>{{ __('admin.appearance.customize.usp.item', ['number' => $index + 1]) }}</h3>
                                            <p>{{ $usp['text'] ?: __('admin.appearance.customize.usp.empty_item') }}</p>
                                        </div>
                                        <div class="theme-customizer__repeater-actions">
                                            <button type="button" class="ag-icon-btn" wire:click="moveUspItem({{ $index }}, 'up')" title="{{ __('common.up') }}" aria-label="{{ __('common.up') }}"><x-ag.icon name="chevron-up" :size="16" /></button>
                                            <button type="button" class="ag-icon-btn" wire:click="moveUspItem({{ $index }}, 'down')" title="{{ __('common.down') }}" aria-label="{{ __('common.down') }}"><x-ag.icon name="chevron-down" :size="16" /></button>
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeUspItem({{ $index }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="16" /></button>
                                        </div>
                                    </header>
                                    <div class="theme-customizer__repeater-fields">
                                        <div class="ag-field"><label class="ag-field__label" for="usp-text-{{ $index }}">{{ __('admin.appearance.customize.usp.text') }}</label><input id="usp-text-{{ $index }}" class="ag-input" type="text" wire:model="uspItems.{{ $index }}.text"></div>
                                        <div class="ag-field"><label class="ag-field__label" for="usp-short-{{ $index }}">{{ __('admin.appearance.customize.usp.short') }}</label><input id="usp-short-{{ $index }}" class="ag-input" type="text" wire:model="uspItems.{{ $index }}.short" placeholder="{{ __('admin.appearance.customize.usp.short_placeholder') }}"></div>
                                        <div class="ag-field"><label class="ag-field__label" for="usp-emphasis-{{ $index }}">{{ __('admin.appearance.customize.usp.emphasis') }}</label><input id="usp-emphasis-{{ $index }}" class="ag-input" type="text" wire:model="uspItems.{{ $index }}.emphasis" placeholder="{{ __('admin.appearance.customize.usp.emphasis_placeholder') }}"></div>
                                        <div class="ag-field"><label class="ag-field__label" for="usp-link-{{ $index }}">{{ __('admin.appearance.customize.usp.link') }}</label><input id="usp-link-{{ $index }}" class="ag-input" type="text" wire:model="uspItems.{{ $index }}.href" placeholder="/shipping"></div>
                                    </div>
                                    <x-ag.switch id="usp-highlight-{{ $index }}" wire:model="uspItems.{{ $index }}.highlight" value="1" :label="__('admin.appearance.customize.usp.highlight')" />
                                </article>
                            @empty
                                <div class="theme-customizer__empty">{{ __('admin.appearance.customize.usp.empty') }}</div>
                            @endforelse
                        </div>
                    </div>
                @endif
            </section>
        @endif

        @if ($tab === 'homepage')
            <section class="theme-customizer__panel" aria-labelledby="customizer-homepage-heading">
                <header class="theme-customizer__panel-heading">
                    <x-ag.icon name="layout-template" :size="22" class="theme-customizer__heading-icon" />
                    <div>
                        <p class="theme-customizer__eyebrow">{{ __('admin.appearance.customize.tabs.homepage') }}</p>
                        <h2 id="customizer-homepage-heading">{{ __('admin.appearance.customize.sections.heading') }}</h2>
                        <p>{{ __('admin.appearance.customize.sections.help') }}</p>
                    </div>
                </header>

                <div class="theme-customizer__home-layout">
                    <aside class="theme-customizer__section-rail" aria-label="{{ __('admin.appearance.customize.sections.add_aria') }}">
                        <h3>{{ __('admin.appearance.customize.sections.add_aria') }}</h3>
                        <div class="theme-customizer__add-menu" role="group" aria-label="{{ __('admin.appearance.customize.sections.add_aria') }}">
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('hero')"><x-ag.icon name="image" :size="16" />{{ __('admin.appearance.customize.sections.add_hero') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('featured_products')"><x-ag.icon name="package" :size="16" />{{ __('admin.appearance.customize.sections.add_products') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('featured_categories')"><x-ag.icon name="folders" :size="16" />{{ __('admin.appearance.customize.sections.add_categories') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('promo_split')"><x-ag.icon name="gift" :size="16" />{{ __('admin.appearance.customize.sections.add_promo') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('rich_text')"><x-ag.icon name="file-text" :size="16" />{{ __('admin.appearance.customize.sections.add_rich_text') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('highlights')"><x-ag.icon name="star" :size="16" />{{ __('admin.appearance.customize.sections.add_highlights') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('faq')"><x-ag.icon name="circle-alert" :size="16" />{{ __('admin.appearance.customize.sections.add_faq') }}<x-ag.icon name="plus" :size="16" /></button>
                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSection('trust_strip')"><x-ag.icon name="shield" :size="16" />{{ __('admin.appearance.customize.sections.add_trust_strip') }}<x-ag.icon name="plus" :size="16" /></button>
                        </div>
                    </aside>

                    <div class="theme-customizer__section-editor">
                        <div class="theme-customizer__subpanel">
                            <div class="theme-customizer__subpanel-heading">
                                <x-ag.icon name="layout-template" :size="20" class="theme-customizer__heading-icon" />
                                <div>
                                    <p class="theme-customizer__eyebrow">{{ __('admin.appearance.customize.sections.legend') }}</p>
                                    <h3>{{ __('admin.appearance.customize.sections.heading') }}</h3>
                                </div>
                            </div>
                            <div class="theme-customizer__repeaters">
                                @forelse ($sections as $index => $section)
                                    @php
                                        $sectionType = $section['type'] ?? null;
                                        $sectionTypeKey = $sectionType ? 'admin.appearance.customize.sections.types.'.$sectionType : null;
                                        $sectionLabel = $sectionTypeKey && Lang::has($sectionTypeKey) ? __($sectionTypeKey) : ($sectionType ?? __('admin.appearance.customize.sections.fallback'));
                                    @endphp
                                    <article class="theme-customizer__repeater" wire:key="section-{{ $index }}">
                                        <header class="theme-customizer__repeater-heading">
                                            <div class="theme-customizer__repeater-number">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</div>
                                            <div>
                                                <h3>{{ $sectionLabel }}</h3>
                                                <p>{{ __('admin.appearance.customize.sections.item', ['number' => $index + 1]) }}</p>
                                            </div>
                                            <div class="theme-customizer__repeater-actions">
                                                <button type="button" class="ag-icon-btn" wire:click="moveSection({{ $index }}, 'up')" title="{{ __('common.up') }}" aria-label="{{ __('common.up') }}"><x-ag.icon name="chevron-up" :size="16" /></button>
                                                <button type="button" class="ag-icon-btn" wire:click="moveSection({{ $index }}, 'down')" title="{{ __('common.down') }}" aria-label="{{ __('common.down') }}"><x-ag.icon name="chevron-down" :size="16" /></button>
                                                <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeSection({{ $index }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="16" /></button>
                                            </div>
                                        </header>
                                        <div class="theme-customizer__repeater-fields">
                                            @if ($sectionType === 'hero')
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-lede">{{ __('admin.appearance.customize.sections.lede') }}</label><input id="section-{{ $index }}-lede" class="ag-input" type="text" wire:model="sections.{{ $index }}.lede"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-cta">{{ __('admin.appearance.customize.sections.cta_label') }}</label><input id="section-{{ $index }}-cta" class="ag-input" type="text" wire:model="sections.{{ $index }}.cta_label"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-cta-href">{{ __('admin.appearance.customize.sections.cta_href') }}</label><input id="section-{{ $index }}-cta-href" class="ag-input" type="text" wire:model="sections.{{ $index }}.cta_href"></div>
                                                @php $heroPromises = is_array($section['promises'] ?? null) ? $section['promises'] : []; @endphp
                                                @if (! array_key_exists('promises', $section))
                                                    <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.hero_promises_default') }}</p>
                                                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="customizeHeroPromises({{ $index }})">{{ __('admin.appearance.customize.sections.customize_hero_promises') }}</button>
                                                @else
                                                @foreach ($heroPromises as $promiseIndex => $promise)
                                                    <fieldset class="theme-customizer__trust-item" wire:key="promise-{{ $index }}-{{ $promiseIndex }}">
                                                        <legend class="theme-customizer__card-title">{{ __('admin.appearance.customize.sections.hero_promise', ['number' => $promiseIndex + 1]) }}</legend>
                                                        <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-promise-{{ $promiseIndex }}-icon">{{ __('admin.appearance.customize.sections.hero_promise_icon') }}</label>
                                                            <select id="section-{{ $index }}-promise-{{ $promiseIndex }}-icon" class="ag-input" wire:model="sections.{{ $index }}.promises.{{ $promiseIndex }}.icon">
                                                                @foreach (\App\Agovena\Theme\ThemeConfig::HERO_PROMISE_ICONS as $promiseIcon)
                                                                    <option value="{{ $promiseIcon }}">{{ __('admin.appearance.customize.sections.hero_promise_icons.'.$promiseIcon) }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-promise-{{ $promiseIndex }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-promise-{{ $promiseIndex }}-title" class="ag-input" type="text" maxlength="60" wire:model="sections.{{ $index }}.promises.{{ $promiseIndex }}.title"></div>
                                                        <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-promise-{{ $promiseIndex }}-text">{{ __('admin.appearance.customize.sections.trust_text') }}</label><input id="section-{{ $index }}-promise-{{ $promiseIndex }}-text" class="ag-input" type="text" maxlength="80" wire:model="sections.{{ $index }}.promises.{{ $promiseIndex }}.text"></div>
                                                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="removeHeroPromise({{ $index }}, {{ $promiseIndex }})">{{ __('common.remove') }}</button>
                                                    </fieldset>
                                                @endforeach
                                                @if (count($heroPromises) < 3)
                                                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="addHeroPromise({{ $index }})">{{ __('admin.appearance.customize.sections.add_hero_promise') }}</button>
                                                @endif
                                                @endif
                                            @elseif ($sectionType === 'featured_products')
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-lede">{{ __('admin.appearance.customize.sections.lede') }}</label><input id="section-{{ $index }}-lede" class="ag-input" type="text" wire:model="sections.{{ $index }}.lede"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-limit">{{ __('admin.appearance.customize.sections.limit') }}</label><input id="section-{{ $index }}-limit" class="ag-input" type="number" min="1" max="24" wire:model="sections.{{ $index }}.limit"></div>
                                            @elseif ($sectionType === 'featured_categories')
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-lede">{{ __('admin.appearance.customize.sections.lede') }}</label><input id="section-{{ $index }}-lede" class="ag-input" type="text" wire:model="sections.{{ $index }}.lede"></div>
                                            @elseif ($sectionType === 'promo_split')
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-body">{{ __('admin.appearance.customize.sections.body') }}</label><textarea id="section-{{ $index }}-body" class="ag-input" rows="3" wire:model="sections.{{ $index }}.body"></textarea></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-cta">{{ __('admin.appearance.customize.sections.cta_label') }}</label><input id="section-{{ $index }}-cta" class="ag-input" type="text" wire:model="sections.{{ $index }}.cta_label"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-cta-href">{{ __('admin.appearance.customize.sections.cta_href') }}</label><input id="section-{{ $index }}-cta-href" class="ag-input" type="text" wire:model="sections.{{ $index }}.cta_href"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-image">{{ __('admin.appearance.customize.sections.image') }}</label><input id="section-{{ $index }}-image" class="ag-input" type="text" wire:model="sections.{{ $index }}.image"></div>
                                            @elseif ($sectionType === 'rich_text')
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-body">{{ __('admin.appearance.customize.sections.body') }}</label><textarea id="section-{{ $index }}-body" class="ag-input" rows="3" wire:model="sections.{{ $index }}.body"></textarea></div>
                                            @elseif ($sectionType === 'highlights' || $sectionType === 'faq')
                                                @php
                                                    $isFaq = $sectionType === 'faq';
                                                    $itemLimit = \App\Agovena\Theme\ThemeConfig::SECTION_ITEM_LIMITS[$sectionType];
                                                    $sectionItems = is_array($section['items'] ?? null) ? $section['items'] : [];
                                                @endphp
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title" placeholder="{{ $isFaq ? __('storefront.faq.title') : __('storefront.highlights.title') }}"></div>
                                                @unless ($isFaq)
                                                    <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-lede">{{ __('admin.appearance.customize.sections.lede') }}</label><input id="section-{{ $index }}-lede" class="ag-input" type="text" wire:model="sections.{{ $index }}.lede"></div>
                                                    <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-image">{{ __('admin.appearance.customize.sections.image') }}</label><input id="section-{{ $index }}-image" class="ag-input" type="text" wire:model="sections.{{ $index }}.image"><p class="ag-field__hint">{{ __('admin.appearance.customize.sections.highlights_image_hint') }}</p></div>
                                                @endunless
                                                @if (! array_key_exists('items', $section))
                                                    <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.items_default') }}</p>
                                                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="customizeSectionItems({{ $index }})">{{ __('admin.appearance.customize.sections.customize_items') }}</button>
                                                @else
                                                    @foreach ($sectionItems as $itemIndex => $item)
                                                        <fieldset class="theme-customizer__trust-item" wire:key="items-{{ $index }}-{{ $itemIndex }}">
                                                            <legend class="theme-customizer__card-title">{{ __($isFaq ? 'admin.appearance.customize.sections.faq_item' : 'admin.appearance.customize.sections.highlight_item', ['number' => $itemIndex + 1]) }}</legend>
                                                            @if ($isFaq)
                                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-question">{{ __('admin.appearance.customize.sections.faq_question') }}</label><input id="section-{{ $index }}-item-{{ $itemIndex }}-question" class="ag-input" type="text" maxlength="200" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.question"></div>
                                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-answer">{{ __('admin.appearance.customize.sections.faq_answer') }}</label><textarea id="section-{{ $index }}-item-{{ $itemIndex }}-answer" class="ag-input" rows="3" maxlength="1500" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.answer"></textarea></div>
                                                            @else
                                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-icon">{{ __('admin.appearance.customize.sections.hero_promise_icon') }}</label>
                                                                    <select id="section-{{ $index }}-item-{{ $itemIndex }}-icon" class="ag-input" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.icon">
                                                                        @foreach (\App\Agovena\Theme\ThemeConfig::HIGHLIGHT_ICONS as $highlightIcon)
                                                                            <option value="{{ $highlightIcon }}">{{ __('admin.appearance.customize.sections.highlight_icons.'.$highlightIcon) }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-item-{{ $itemIndex }}-title" class="ag-input" type="text" maxlength="60" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.title"></div>
                                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-text">{{ __('admin.appearance.customize.sections.trust_text') }}</label><input id="section-{{ $index }}-item-{{ $itemIndex }}-text" class="ag-input" type="text" maxlength="140" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.text"></div>
                                                            @endif
                                                            <button type="button" class="ag-btn ag-btn--secondary" wire:click="removeSectionItem({{ $index }}, {{ $itemIndex }})">{{ __('common.remove') }}</button>
                                                        </fieldset>
                                                    @endforeach
                                                    @if (count($sectionItems) < $itemLimit)
                                                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="addSectionItem({{ $index }})">{{ __($isFaq ? 'admin.appearance.customize.sections.add_faq_item' : 'admin.appearance.customize.sections.add_highlight_item') }}</button>
                                                    @endif
                                                @endif
                                            @elseif ($sectionType === 'trust_strip')
                                                @php $trustItems = is_array($section['items'] ?? null) ? $section['items'] : []; @endphp
                                                @foreach ($trustItems as $itemIndex => $item)
                                                    <fieldset class="theme-customizer__trust-item" wire:key="trust-{{ $index }}-{{ $itemIndex }}">
                                                        <legend class="theme-customizer__card-title">{{ __('admin.appearance.customize.sections.trust_item', ['number' => $itemIndex + 1]) }}</legend>
                                                        <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-item-{{ $itemIndex }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.title"></div>
                                                        <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-item-{{ $itemIndex }}-text">{{ __('admin.appearance.customize.sections.trust_text') }}</label><input id="section-{{ $index }}-item-{{ $itemIndex }}-text" class="ag-input" type="text" wire:model="sections.{{ $index }}.items.{{ $itemIndex }}.text"></div>
                                                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="removeTrustItem({{ $index }}, {{ $itemIndex }})">{{ __('common.remove') }}</button>
                                                    </fieldset>
                                                @endforeach
                                                @if (count($trustItems) < 6)
                                                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="addTrustItem({{ $index }})">{{ __('admin.appearance.customize.sections.add_trust_item') }}</button>
                                                @endif
                                            @else
                                                <div class="ag-field"><label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label><input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model="sections.{{ $index }}.title"></div>
                                            @endif
                                        </div>
                                    </article>
                                @empty
                                    <div class="theme-customizer__empty">{{ __('admin.appearance.customize.sections.empty') }}</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        <div class="theme-customizer__save-bar">
            <div>
                <strong>{{ __('admin.appearance.customize.save_heading') }}</strong>
                <span>{{ __('admin.appearance.customize.save_help') }}</span>
            </div>
            <button type="submit" class="ag-btn ag-btn--primary">
                <x-ag.icon name="check" :size="16" />
                {{ __('admin.appearance.customize.save') }}
            </button>
        </div>
    </form>
</div>
