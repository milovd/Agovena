@php
    // Placeholder for a list item: its theme default in the edited language, or the field label.
    $itemDefault = static function (string $list, mixed $item, string $field) use ($config, $locale): string {
        $preset = is_array($item) ? ($item['preset'] ?? null) : null;
        $text = is_int($preset) ? ($config->defaultItems($list, $locale)[$preset][$field] ?? '') : '';

        return is_string($text) && $text !== '' ? $text : __(match ($field) {
            'question' => 'admin.appearance.customize.sections.faq_question',
            'answer' => 'admin.appearance.customize.sections.faq_answer',
            'text' => 'admin.appearance.customize.sections.trust_text',
            default => 'common.title',
        });
    };
@endphp
<div class="theme-customizer__home-layout">
    {{-- Section list: shown until a section is opened. --}}
    <div class="theme-customizer__section-editor">
        <div class="theme-editor__list" @if ($selectedSection !== null) hidden @endif>
            <div class="theme-editor__list-head">
                <h2 class="theme-editor__panel-title">{{ __('admin.appearance.customize.sections.heading') }}</h2>
                <p class="theme-editor__panel-help">{{ __('admin.appearance.customize.sections.help_short') }}</p>
            </div>
            @if ($sections === [])
                <div class="theme-customizer__empty">{{ __('admin.appearance.customize.sections.empty') }}</div>
            @else
                <ol class="theme-editor__rows" role="list">
                    @foreach ($sections as $index => $section)
                        @php
                            $type = $section['type'] ?? null;
                            $summary = $config->resolveText($section['title'] ?? [], $config->defaultText((string) $type, 'title', $locale), $locale);
                        @endphp
                        <li wire:key="row-{{ $index }}-{{ $type }}">
                            <button type="button" class="theme-editor__row" wire:click="selectSection({{ $index }})">
                                <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$sectionIcons[$type] ?? 'layout-template'" :size="16" /></span>
                                <span class="theme-editor__row-text">
                                    <span class="theme-editor__row-title">{{ $sectionLabel($type) }}</span>
                                    @if ($summary !== '')
                                        <span class="theme-editor__row-meta">{{ \Illuminate\Support\Str::limit($summary, 46) }}</span>
                                    @endif
                                </span>
                                <x-ag.icon name="chevron-right" :size="16" class="theme-editor__row-chevron" />
                            </button>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        {{-- One editor per section; only the opened one is visible. --}}
        @foreach ($sections as $index => $section)
            @php
                $sectionType = $section['type'] ?? null;
                $hidden = $selectedSection !== $index;
            @endphp
            <article class="theme-editor__detail" wire:key="section-{{ $index }}" @if ($hidden) hidden @endif aria-labelledby="section-{{ $index }}-heading">
                <header class="theme-editor__detail-head">
                    <button type="button" class="theme-editor__back" wire:click="closeSection">
                        <x-ag.icon name="arrow-left" :size="15" />
                        <span>{{ __('admin.appearance.customize.sections.all') }}</span>
                    </button>
                    <div class="theme-editor__detail-title">
                        <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$sectionIcons[$sectionType] ?? 'layout-template'" :size="16" /></span>
                        <h2 id="section-{{ $index }}-heading">{{ $sectionLabel($sectionType) }}</h2>
                        <div class="theme-editor__detail-actions">
                            <button type="button" class="ag-icon-btn" wire:click="moveSection({{ $index }}, 'up')" title="{{ __('common.up') }}" aria-label="{{ __('common.up') }}" @disabled($index === 0)><x-ag.icon name="chevron-up" :size="16" /></button>
                            <button type="button" class="ag-icon-btn" wire:click="moveSection({{ $index }}, 'down')" title="{{ __('common.down') }}" aria-label="{{ __('common.down') }}" @disabled($index === count($sections) - 1)><x-ag.icon name="chevron-down" :size="16" /></button>
                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeSection({{ $index }})" wire:confirm="{{ __('admin.appearance.customize.sections.remove_confirm') }}" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="16" /></button>
                        </div>
                    </div>
                </header>

                <div class="theme-editor__fields">
                    @if (in_array($sectionType, ['hero', 'featured_products', 'featured_categories', 'promo_split', 'rich_text', 'highlights', 'faq'], true))
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-title">{{ __('common.title') }}</label>
                            <input id="section-{{ $index }}-title" class="ag-input" type="text" wire:model.live.debounce.600ms="sections.{{ $index }}.title.{{ $locale }}" data-preview="sections.{{ $index }}.title.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, 'title', $locale) }}">
                        </div>
                    @endif

                    @if (in_array($sectionType, ['hero', 'featured_products', 'featured_categories', 'highlights'], true))
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-lede">{{ __('admin.appearance.customize.sections.lede') }}</label>
                            <textarea id="section-{{ $index }}-lede" class="ag-input" rows="2" wire:model.live.debounce.600ms="sections.{{ $index }}.lede.{{ $locale }}" data-preview="sections.{{ $index }}.lede.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, 'lede', $locale) }}"></textarea>
                        </div>
                    @endif

                    @if (in_array($sectionType, ['promo_split', 'rich_text'], true))
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-body">{{ __('admin.appearance.customize.sections.body') }}</label>
                            <textarea id="section-{{ $index }}-body" class="ag-input" rows="4" wire:model.live.debounce.600ms="sections.{{ $index }}.body.{{ $locale }}" data-preview="sections.{{ $index }}.body.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, 'body', $locale) }}"></textarea>
                        </div>
                    @endif

                    @if (in_array($sectionType, ['hero', 'promo_split'], true))
                        <div class="theme-editor__pair">
                            <div class="ag-field">
                                <label class="ag-field__label" for="section-{{ $index }}-cta">{{ __('admin.appearance.customize.sections.cta_label') }}</label>
                                <input id="section-{{ $index }}-cta" class="ag-input" type="text" wire:model.live.debounce.600ms="sections.{{ $index }}.cta_label.{{ $locale }}" data-preview="sections.{{ $index }}.cta_label.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, 'cta_label', $locale) }}">
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="section-{{ $index }}-cta-href">{{ __('admin.appearance.customize.sections.cta_href') }}</label>
                                <input id="section-{{ $index }}-cta-href" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.cta_href" placeholder="#catalog">
                            </div>
                        </div>
                    @endif

                    @if (in_array($sectionType, ['promo_split', 'highlights'], true))
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-image">{{ __('admin.appearance.customize.sections.image') }}</label>
                            <input id="section-{{ $index }}-image" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.image" placeholder="theme/banner.jpg">
                            <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.highlights_image_hint') }}</p>
                        </div>
                    @endif

                    @if ($sectionType === 'featured_products')
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-limit">{{ __('admin.appearance.customize.sections.limit') }}</label>
                            <input id="section-{{ $index }}-limit" class="ag-input theme-editor__number" type="number" min="1" max="24" wire:model.live.debounce.500ms="sections.{{ $index }}.limit">
                        </div>
                    @endif

                    @if ($sectionType === 'hero')
                        @php $heroPromises = is_array($section['promises'] ?? null) ? $section['promises'] : []; @endphp
                        <div class="theme-editor__group">
                            <div class="theme-editor__group-head">
                                <h3>{{ __('admin.appearance.customize.sections.hero_promises') }}</h3>
                            </div>
                            @if (! array_key_exists('promises', $section))
                                <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.hero_promises_default') }}</p>
                                <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="customizeHeroPromises({{ $index }})">{{ __('admin.appearance.customize.sections.customize_hero_promises') }}</button>
                            @else
                                @foreach ($heroPromises as $promiseIndex => $promise)
                                    <fieldset class="theme-editor__item" wire:key="promise-{{ $index }}-{{ $promiseIndex }}">
                                        <legend class="visually-hidden">{{ __('admin.appearance.customize.sections.hero_promise', ['number' => $promiseIndex + 1]) }}</legend>
                                        <div class="theme-editor__item-head">
                                            <select id="section-{{ $index }}-promise-{{ $promiseIndex }}-icon" class="ag-select ag-select--sm" wire:model.live="sections.{{ $index }}.promises.{{ $promiseIndex }}.icon" aria-label="{{ __('admin.appearance.customize.sections.hero_promise_icon') }}">
                                                @foreach (\App\Agovena\Theme\ThemeConfig::HERO_PROMISE_ICONS as $promiseIcon)
                                                    <option value="{{ $promiseIcon }}">{{ __('admin.appearance.customize.sections.hero_promise_icons.'.$promiseIcon) }}</option>
                                                @endforeach
                                            </select>
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeHeroPromise({{ $index }}, {{ $promiseIndex }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="15" /></button>
                                        </div>
                                        <input id="section-{{ $index }}-promise-{{ $promiseIndex }}-title" class="ag-input" type="text" maxlength="60" wire:model.live.debounce.600ms="sections.{{ $index }}.promises.{{ $promiseIndex }}.title.{{ $locale }}" data-preview="sections.{{ $index }}.promises.{{ $promiseIndex }}.title.{{ $locale }}" aria-label="{{ __('common.title') }}" placeholder="{{ $itemDefault('promises', $promise, 'title') }}">
                                        <input id="section-{{ $index }}-promise-{{ $promiseIndex }}-text" class="ag-input" type="text" maxlength="80" wire:model.live.debounce.600ms="sections.{{ $index }}.promises.{{ $promiseIndex }}.text.{{ $locale }}" data-preview="sections.{{ $index }}.promises.{{ $promiseIndex }}.text.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.trust_text') }}" placeholder="{{ $itemDefault('promises', $promise, 'text') }}">
                                    </fieldset>
                                @endforeach
                                @if (count($heroPromises) < 3)
                                    <button type="button" class="theme-editor__add-item" wire:click="addHeroPromise({{ $index }})"><x-ag.icon name="plus" :size="15" />{{ __('admin.appearance.customize.sections.add_hero_promise') }}</button>
                                @endif
                            @endif
                        </div>
                    @endif

                    @if ($sectionType === 'highlights' || $sectionType === 'faq')
                        @php
                            $isFaq = $sectionType === 'faq';
                            $itemLimit = \App\Agovena\Theme\ThemeConfig::SECTION_ITEM_LIMITS[$sectionType];
                            $sectionItems = is_array($section['items'] ?? null) ? $section['items'] : [];
                        @endphp
                        <div class="theme-editor__group">
                            <div class="theme-editor__group-head">
                                <h3>{{ $isFaq ? __('admin.appearance.customize.sections.faq_items') : __('admin.appearance.customize.sections.highlight_items') }}</h3>
                            </div>
                            @if (! array_key_exists('items', $section))
                                <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.items_default') }}</p>
                                <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="customizeSectionItems({{ $index }})">{{ __('admin.appearance.customize.sections.customize_items') }}</button>
                            @else
                                @foreach ($sectionItems as $itemIndex => $item)
                                    <fieldset class="theme-editor__item" wire:key="items-{{ $index }}-{{ $itemIndex }}">
                                        <legend class="visually-hidden">{{ __($isFaq ? 'admin.appearance.customize.sections.faq_item' : 'admin.appearance.customize.sections.highlight_item', ['number' => $itemIndex + 1]) }}</legend>
                                        <div class="theme-editor__item-head">
                                            @if ($isFaq)
                                                <span class="theme-editor__item-label">{{ __('admin.appearance.customize.sections.faq_item', ['number' => $itemIndex + 1]) }}</span>
                                            @else
                                                <select id="section-{{ $index }}-item-{{ $itemIndex }}-icon" class="ag-select ag-select--sm" wire:model.live="sections.{{ $index }}.items.{{ $itemIndex }}.icon" aria-label="{{ __('admin.appearance.customize.sections.hero_promise_icon') }}">
                                                    @foreach (\App\Agovena\Theme\ThemeConfig::HIGHLIGHT_ICONS as $highlightIcon)
                                                        <option value="{{ $highlightIcon }}">{{ __('admin.appearance.customize.sections.highlight_icons.'.$highlightIcon) }}</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeSectionItem({{ $index }}, {{ $itemIndex }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="15" /></button>
                                        </div>
                                        @if ($isFaq)
                                            <input id="section-{{ $index }}-item-{{ $itemIndex }}-question" class="ag-input" type="text" maxlength="200" wire:model.live.debounce.600ms="sections.{{ $index }}.items.{{ $itemIndex }}.question.{{ $locale }}" data-preview="sections.{{ $index }}.items.{{ $itemIndex }}.question.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.faq_question') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'question') }}">
                                            <textarea id="section-{{ $index }}-item-{{ $itemIndex }}-answer" class="ag-input" rows="3" maxlength="1500" wire:model.live.debounce.600ms="sections.{{ $index }}.items.{{ $itemIndex }}.answer.{{ $locale }}" data-preview="sections.{{ $index }}.items.{{ $itemIndex }}.answer.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.faq_answer') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'answer') }}"></textarea>
                                        @else
                                            <input id="section-{{ $index }}-item-{{ $itemIndex }}-title" class="ag-input" type="text" maxlength="60" wire:model.live.debounce.600ms="sections.{{ $index }}.items.{{ $itemIndex }}.title.{{ $locale }}" data-preview="sections.{{ $index }}.items.{{ $itemIndex }}.title.{{ $locale }}" aria-label="{{ __('common.title') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'title') }}">
                                            <input id="section-{{ $index }}-item-{{ $itemIndex }}-text" class="ag-input" type="text" maxlength="140" wire:model.live.debounce.600ms="sections.{{ $index }}.items.{{ $itemIndex }}.text.{{ $locale }}" data-preview="sections.{{ $index }}.items.{{ $itemIndex }}.text.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.trust_text') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'text') }}">
                                        @endif
                                    </fieldset>
                                @endforeach
                                @if (count($sectionItems) < $itemLimit)
                                    <button type="button" class="theme-editor__add-item" wire:click="addSectionItem({{ $index }})"><x-ag.icon name="plus" :size="15" />{{ __($isFaq ? 'admin.appearance.customize.sections.add_faq_item' : 'admin.appearance.customize.sections.add_highlight_item') }}</button>
                                @endif
                            @endif
                        </div>
                    @endif

                    @if ($sectionType === 'trust_strip')
                        @php $trustItems = is_array($section['items'] ?? null) ? $section['items'] : []; @endphp
                        <div class="theme-editor__group">
                            @foreach ($trustItems as $itemIndex => $item)
                                <fieldset class="theme-editor__item" wire:key="trust-{{ $index }}-{{ $itemIndex }}">
                                    <legend class="visually-hidden">{{ __('admin.appearance.customize.sections.trust_item', ['number' => $itemIndex + 1]) }}</legend>
                                    <div class="theme-editor__item-head">
                                        <span class="theme-editor__item-label">{{ __('admin.appearance.customize.sections.trust_item', ['number' => $itemIndex + 1]) }}</span>
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeTrustItem({{ $index }}, {{ $itemIndex }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}"><x-ag.icon name="trash" :size="15" /></button>
                                    </div>
                                    <input id="section-{{ $index }}-item-{{ $itemIndex }}-title" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.items.{{ $itemIndex }}.title.{{ $locale }}" aria-label="{{ __('common.title') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'title') }}">
                                    <input id="section-{{ $index }}-item-{{ $itemIndex }}-text" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.items.{{ $itemIndex }}.text.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.trust_text') }}" placeholder="{{ $itemDefault((string) $sectionType, $item, 'text') }}">
                                </fieldset>
                            @endforeach
                            @if (count($trustItems) < 6)
                                <button type="button" class="theme-editor__add-item" wire:click="addTrustItem({{ $index }})"><x-ag.icon name="plus" :size="15" />{{ __('admin.appearance.customize.sections.add_trust_item') }}</button>
                            @endif
                        </div>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    {{-- Add section: a compact menu under the list. --}}
    <aside class="theme-customizer__section-rail" x-data="agDisclosure" @if ($selectedSection !== null) hidden @endif aria-label="{{ __('admin.appearance.customize.sections.add_aria') }}">
        <button type="button" class="theme-editor__add" aria-controls="theme-editor-add-menu" x-on:click="toggle" x-bind:aria-expanded="open">
            <x-ag.icon name="plus" :size="16" />
            <span>{{ __('admin.appearance.customize.sections.add_section') }}</span>
        </button>
        <div id="theme-editor-add-menu" class="theme-editor__add-menu" role="group" aria-label="{{ __('admin.appearance.customize.sections.add_aria') }}" x-show="open" x-on:click.outside="close" x-on:keydown.escape="close" x-cloak>
            @foreach (['hero', 'featured_products', 'featured_categories', 'promo_split', 'highlights', 'faq', 'rich_text', 'trust_strip'] as $addType)
                <button type="button" class="theme-editor__add-option" wire:click="addSection('{{ $addType }}')" x-on:click="close">
                    <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$sectionIcons[$addType]" :size="16" /></span>
                    <span>{{ $sectionLabel($addType) }}</span>
                </button>
            @endforeach
        </div>
    </aside>
</div>
