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

                @php
                    $textFields = array_keys(\App\Agovena\Theme\ThemeConfig::SECTION_TEXT_FIELDS[$sectionType] ?? []);
                    $textLabels = ['title' => __('common.title'), 'lede' => __('admin.appearance.customize.sections.lede'), 'body' => __('admin.appearance.customize.sections.body'), 'cta_label' => __('admin.appearance.customize.sections.cta_label')];
                    $listKey = match ($sectionType) { 'hero' => 'promises', 'highlights', 'faq', 'trust_strip' => 'items', default => null };
                    $listDefaults = match ($sectionType) { 'hero' => 'promises', 'highlights' => 'highlights', 'faq' => 'faq', default => 'trust' };
                    $listFields = $sectionType === 'faq' ? ['question', 'answer'] : ['title', 'text'];
                    $listItems = $listKey !== null && is_array($section[$listKey] ?? null) ? $section[$listKey] : [];
                    $ownText = static fn (mixed $item, string $field): string => is_array($item) && is_string($item[$field][$locale] ?? null) ? $item[$field][$locale] : '';
                    $itemSummary = static fn (mixed $item, string $field): string => ($own = $ownText($item, $field)) !== '' ? $own : $itemDefault($listDefaults, $item, $field);
                    $itemLabelKey = match ($sectionType) {
                        'hero' => 'admin.appearance.customize.sections.hero_promise',
                        'highlights' => 'admin.appearance.customize.sections.highlight_item',
                        'faq' => 'admin.appearance.customize.sections.faq_item',
                        default => 'admin.appearance.customize.sections.trust_item',
                    };
                    $hasTexts = array_intersect(['title', 'lede', 'body', 'cta_label'], $textFields) !== [] || $listItems !== [];
                @endphp
                <div class="theme-editor__fields">
                    {{-- Texts are typed in the preview; this disclosure keeps every text editable without it. --}}
                    @if ($hasTexts)
                    <details class="theme-editor__texts" wire:ignore.self>
                        <summary class="theme-editor__texts-summary">
                            <x-ag.icon name="type" :size="15" />
                            <span class="theme-editor__texts-label">{{ __('admin.appearance.customize.inline.edit_here') }}</span>
                            <x-ag.icon name="chevron-down" :size="15" class="theme-editor__texts-chevron" />
                        </summary>
                        <div class="theme-editor__texts-body">
                            @foreach (array_intersect(['title', 'lede', 'body', 'cta_label'], $textFields) as $textField)
                                @php $multiline = in_array($textField, ['lede', 'body'], true); @endphp
                                <div class="ag-field">
                                    <label class="ag-field__label" for="section-{{ $index }}-{{ $textField }}">{{ $textLabels[$textField] }}</label>
                                    @if ($multiline)
                                        <textarea id="section-{{ $index }}-{{ $textField }}" class="ag-input" rows="{{ $textField === 'body' ? 4 : 2 }}" wire:model.live.debounce.600ms="sections.{{ $index }}.{{ $textField }}.{{ $locale }}" data-preview="sections.{{ $index }}.{{ $textField }}.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, $textField, $locale) }}"></textarea>
                                    @else
                                        <input id="section-{{ $index }}-{{ $textField }}" class="ag-input" type="text" wire:model.live.debounce.600ms="sections.{{ $index }}.{{ $textField }}.{{ $locale }}" data-preview="sections.{{ $index }}.{{ $textField }}.{{ $locale }}" placeholder="{{ $config->defaultText((string) $sectionType, $textField, $locale) }}">
                                    @endif
                                </div>
                            @endforeach
                            @foreach ($listItems as $itemIndex => $item)
                                <fieldset class="theme-editor__texts-item" wire:key="texts-{{ $index }}-{{ $itemIndex }}">
                                    <legend class="theme-editor__item-label">{{ __($itemLabelKey, ['number' => $itemIndex + 1]) }}</legend>
                                    @foreach ($listFields as $listField)
                                        @php $long = $listField === 'answer'; @endphp
                                        @if ($long)
                                            <textarea id="section-{{ $index }}-item-{{ $itemIndex }}-{{ $listField }}" class="ag-input" rows="3" wire:model.live.debounce.600ms="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.{{ $listField }}.{{ $locale }}" data-preview="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.{{ $listField }}.{{ $locale }}" aria-label="{{ __('admin.appearance.customize.sections.faq_answer') }}" placeholder="{{ $itemDefault($listDefaults, $item, $listField) }}"></textarea>
                                        @else
                                            <input id="section-{{ $index }}-item-{{ $itemIndex }}-{{ $listField }}" class="ag-input" type="text" wire:model.live.debounce.600ms="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.{{ $listField }}.{{ $locale }}" data-preview="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.{{ $listField }}.{{ $locale }}" aria-label="{{ __(match ($listField) { 'question' => 'admin.appearance.customize.sections.faq_question', 'text' => 'admin.appearance.customize.sections.trust_text', default => 'common.title' }) }}" placeholder="{{ $itemDefault($listDefaults, $item, $listField) }}">
                                        @endif
                                    @endforeach
                                </fieldset>
                            @endforeach
                        </div>
                    </details>
                    @endif

                    @if (in_array($sectionType, ['hero', 'promo_split'], true))
                        <div class="ag-field">
                            <label class="ag-field__label" for="section-{{ $index }}-cta-href">{{ __('admin.appearance.customize.sections.cta_href') }}</label>
                            <input id="section-{{ $index }}-cta-href" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.cta_href" placeholder="#catalog">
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

                    @if ($listKey !== null)
                        @php
                            [$listHeading, $addLabelKey, $removeAction, $addAction, $limit, $icons, $iconLabels] = match ($sectionType) {
                                'hero' => [__('admin.appearance.customize.sections.hero_promises'), 'admin.appearance.customize.sections.add_hero_promise', 'removeHeroPromise', 'addHeroPromise', 3, \App\Agovena\Theme\ThemeConfig::HERO_PROMISE_ICONS, 'admin.appearance.customize.sections.hero_promise_icons.'],
                                'highlights' => [__('admin.appearance.customize.sections.highlight_items'), 'admin.appearance.customize.sections.add_highlight_item', 'removeSectionItem', 'addSectionItem', \App\Agovena\Theme\ThemeConfig::SECTION_ITEM_LIMITS['highlights'], \App\Agovena\Theme\ThemeConfig::HIGHLIGHT_ICONS, 'admin.appearance.customize.sections.highlight_icons.'],
                                'faq' => [__('admin.appearance.customize.sections.faq_items'), 'admin.appearance.customize.sections.add_faq_item', 'removeSectionItem', 'addSectionItem', \App\Agovena\Theme\ThemeConfig::SECTION_ITEM_LIMITS['faq'], null, null],
                                default => [__('admin.appearance.customize.inline.trust_items'), 'admin.appearance.customize.sections.add_trust_item', 'removeTrustItem', 'addTrustItem', 6, null, null],
                            };
                            $customized = array_key_exists($listKey, $section);
                        @endphp
                        <div class="theme-editor__group">
                            <div class="theme-editor__group-head">
                                <h3>{{ $listHeading }}</h3>
                            </div>
                            @if (! $customized)
                                <p class="ag-field__hint">{{ __($sectionType === 'hero' ? 'admin.appearance.customize.sections.hero_promises_default' : 'admin.appearance.customize.sections.items_default') }}</p>
                                <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="{{ $sectionType === 'hero' ? 'customizeHeroPromises' : 'customizeSectionItems' }}({{ $index }})">{{ __($sectionType === 'hero' ? 'admin.appearance.customize.sections.customize_hero_promises' : 'admin.appearance.customize.sections.customize_items') }}</button>
                            @else
                                @foreach ($listItems as $itemIndex => $item)
                                    <div class="theme-editor__item theme-editor__item--row" wire:key="list-{{ $index }}-{{ $itemIndex }}" role="group" aria-label="{{ __($itemLabelKey, ['number' => $itemIndex + 1]) }}">
                                        <div class="theme-editor__item-head">
                                            @if ($icons !== null)
                                                <select id="section-{{ $index }}-item-{{ $itemIndex }}-icon" class="ag-select ag-select--sm" wire:model.live="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.icon" aria-label="{{ __('admin.appearance.customize.sections.hero_promise_icon') }}">
                                                    @foreach ($icons as $iconName)
                                                        <option value="{{ $iconName }}">{{ __($iconLabels.$iconName) }}</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                            <span class="theme-editor__item-summary">{{ \Illuminate\Support\Str::limit($itemSummary($item, $listFields[0]), 60) }}</span>
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="{{ $removeAction }}({{ $index }}, {{ $itemIndex }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ __($itemLabelKey, ['number' => $itemIndex + 1]) }}"><x-ag.icon name="trash" :size="15" /></button>
                                        </div>
                                    </div>
                                @endforeach
                                @if (count($listItems) < $limit)
                                    <button type="button" class="theme-editor__add-item" wire:click="{{ $addAction }}({{ $index }})"><x-ag.icon name="plus" :size="15" />{{ __($addLabelKey) }}</button>
                                @endif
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
