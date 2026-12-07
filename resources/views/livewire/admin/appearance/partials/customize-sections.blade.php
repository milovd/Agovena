@php
    use App\Agovena\Theme\ThemeConfig;

    // Placeholder for a list item field: its theme default in the edited language.
    $itemDefault = static function (string $list, mixed $item, string $field) use ($config, $locale): string {
        $preset = is_array($item) ? ($item['preset'] ?? null) : null;
        $text = is_int($preset) ? ($config->defaultItems($list, $locale)[$preset][$field] ?? '') : '';

        return is_string($text) ? $text : '';
    };
    $textLabels = [
        'title' => __('common.title'),
        'lede' => __('admin.appearance.customize.sections.lede'),
        'body' => __('admin.appearance.customize.sections.body'),
        'cta_label' => __('admin.appearance.customize.sections.cta_label'),
    ];
@endphp
<div class="theme-customizer__home-layout">
    <div class="theme-customizer__section-editor">
        {{-- Section list: shown until a section is opened. --}}
        <div class="theme-editor__list" @if ($selectedSection !== null) hidden @endif>
            <div class="theme-editor__list-head">
                <h2 class="theme-editor__panel-title">{{ __('admin.appearance.customize.sections.heading') }}</h2>
                <p class="theme-editor__panel-help">{{ __('admin.appearance.customize.sections.help_short') }}</p>
            </div>
            @if ($sections === [])
                <div class="theme-customizer__empty">{{ __('admin.appearance.customize.sections.empty') }}</div>
            @else
                <x-ag.sort-list action="moveSectionTo" :label="__('admin.appearance.customize.sections.heading')">
                    @foreach ($sections as $index => $section)
                        @php
                            $type = (string) ($section['type'] ?? '');
                            $summary = $config->resolveText($section['title'] ?? [], $config->defaultText($type, 'title', $locale), $locale);
                        @endphp
                        <x-ag.sort-row
                            wire:key="row-{{ $index }}-{{ $type }}"
                            :label="$sectionLabel($type)"
                            :meta="\Illuminate\Support\Str::limit($summary, 46)"
                            :icon="$sectionIcons[$type] ?? 'layout-template'"
                            :edit="'selectSection('.$index.')'"
                            :delete="'removeSection('.$index.')'"
                            :delete-confirm="__('admin.appearance.customize.sections.remove_confirm')"
                        />
                    @endforeach
                </x-ag.sort-list>
            @endif
        </div>

        {{-- The opened section: its texts, items and layout settings, all shown directly. --}}
        @foreach ($sections as $index => $section)
            @continue($selectedSection !== $index)
            @php
                $sectionType = (string) ($section['type'] ?? '');
                $textFields = array_intersect(['title', 'lede', 'body', 'cta_label'], array_keys(ThemeConfig::SECTION_TEXT_FIELDS[$sectionType] ?? []));
                $listKey = match ($sectionType) { 'hero' => 'promises', 'highlights', 'faq' => 'items', default => null };
                $listItems = $listKey !== null && is_array($section[$listKey] ?? null) ? $section[$listKey] : [];
            @endphp
            <article class="theme-editor__detail" wire:key="section-{{ $index }}-{{ $sectionType }}" aria-labelledby="section-{{ $index }}-heading">
                <header class="theme-editor__detail-head">
                    <button type="button" class="theme-editor__back" wire:click="closeSection">
                        <x-ag.icon name="arrow-left" :size="15" />
                        <span>{{ __('admin.appearance.customize.sections.all') }}</span>
                    </button>
                    <div class="theme-editor__detail-title">
                        <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$sectionIcons[$sectionType] ?? 'layout-template'" :size="16" /></span>
                        <h2 id="section-{{ $index }}-heading">{{ $sectionLabel($sectionType) }}</h2>
                    </div>
                </header>

                <div class="theme-editor__fields">
                    @if ($textFields !== [])
                        <fieldset class="theme-editor__group">
                            <legend class="theme-editor__group-legend"><x-ag.icon name="type" :size="15" /><span>{{ __('admin.appearance.customize.sections.group_texts') }}</span></legend>
                            @foreach ($textFields as $textField)
                                @php
                                    $fieldPath = 'sections.'.$index.'.'.$textField.'.'.$locale;
                                    $fieldId = 'section-'.$index.'-'.$textField;
                                    $placeholder = $config->defaultText($sectionType, $textField, $locale);
                                @endphp
                                <div class="ag-field">
                                    <label class="ag-field__label" for="{{ $fieldId }}">{{ $textLabels[$textField] }}</label>
                                    @if (in_array($textField, ['lede', 'body'], true))
                                        <textarea id="{{ $fieldId }}" class="ag-input" rows="{{ $textField === 'body' ? 3 : 2 }}" wire:model.live.debounce.600ms="{{ $fieldPath }}" data-preview="{{ $fieldPath }}" placeholder="{{ $placeholder }}"></textarea>
                                    @else
                                        <input id="{{ $fieldId }}" class="ag-input" type="text" wire:model.live.debounce.600ms="{{ $fieldPath }}" data-preview="{{ $fieldPath }}" placeholder="{{ $placeholder }}">
                                    @endif
                                </div>
                            @endforeach
                            @if (in_array($sectionType, ['hero', 'promo_split'], true))
                                <div class="ag-field">
                                    <label class="ag-field__label" for="section-{{ $index }}-cta-href">{{ __('admin.appearance.customize.sections.cta_href') }}</label>
                                    <input id="section-{{ $index }}-cta-href" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.cta_href" placeholder="#catalog">
                                </div>
                            @endif
                        </fieldset>
                    @endif

                    @if ($listKey !== null)
                        @php
                            [$listHeading, $itemLabelKey, $addLabelKey, $removeAction, $addAction, $limit, $icons, $iconLabels, $listDefaults] = match ($sectionType) {
                                'hero' => [__('admin.appearance.customize.sections.hero_promises'), 'admin.appearance.customize.sections.hero_promise', 'admin.appearance.customize.sections.add_hero_promise', 'removeHeroPromise', 'addHeroPromise', 3, ThemeConfig::HERO_PROMISE_ICONS, 'admin.appearance.customize.sections.hero_promise_icons.', 'promises'],
                                'highlights' => [__('admin.appearance.customize.sections.highlight_items'), 'admin.appearance.customize.sections.highlight_item', 'admin.appearance.customize.sections.add_highlight_item', 'removeSectionItem', 'addSectionItem', ThemeConfig::SECTION_ITEM_LIMITS['highlights'], ThemeConfig::HIGHLIGHT_ICONS, 'admin.appearance.customize.sections.highlight_icons.', 'highlights'],
                                default => [__('admin.appearance.customize.sections.faq_items'), 'admin.appearance.customize.sections.faq_item', 'admin.appearance.customize.sections.add_faq_item', 'removeSectionItem', 'addSectionItem', ThemeConfig::SECTION_ITEM_LIMITS['faq'], null, null, 'faq'],
                            };
                            $listFields = $sectionType === 'faq' ? ['question', 'answer'] : ['title', 'text'];
                            $fieldLabels = ['title' => __('common.title'), 'text' => __('admin.appearance.customize.sections.lede'), 'question' => __('admin.appearance.customize.sections.faq_question'), 'answer' => __('admin.appearance.customize.sections.faq_answer')];
                        @endphp
                        <fieldset class="theme-editor__group">
                            <legend class="theme-editor__group-legend"><x-ag.icon name="list" :size="15" /><span>{{ $listHeading }}</span></legend>
                            <x-ag.sort-list action="moveListItem" :scope="$index" :label="$listHeading">
                            @foreach ($listItems as $itemIndex => $item)
                                @php $itemName = __($itemLabelKey, ['number' => $itemIndex + 1]); @endphp
                                <li class="theme-editor__sort-item theme-editor__item" wire:key="list-{{ $index }}-{{ $itemIndex }}" data-sort-item data-sort-label="{{ $itemName }}">
                                    <div class="theme-editor__item-head">
                                        <button type="button" class="theme-editor__handle" data-sort-handle aria-label="{{ __('admin.appearance.customize.sort.move', ['name' => $itemName]) }}" title="{{ __('admin.appearance.customize.sort.help') }}"><x-ag.icon name="grip-vertical" :size="16" /></button>
                                        <span class="theme-editor__item-label">{{ $itemName }}</span>
                                        @if ($icons !== null)
                                            <select id="section-{{ $index }}-item-{{ $itemIndex }}-icon" class="ag-select ag-select--sm" wire:model.live="sections.{{ $index }}.{{ $listKey }}.{{ $itemIndex }}.icon" aria-label="{{ __('admin.appearance.customize.sections.hero_promise_icon') }}: {{ $itemName }}">
                                                @foreach ($icons as $iconName)
                                                    <option value="{{ $iconName }}">{{ __($iconLabels.$iconName) }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="{{ $removeAction }}({{ $index }}, {{ $itemIndex }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ $itemName }}"><x-ag.icon name="trash" :size="15" /></button>
                                    </div>
                                    @foreach ($listFields as $listField)
                                        @php
                                            $itemPath = 'sections.'.$index.'.'.$listKey.'.'.$itemIndex.'.'.$listField.'.'.$locale;
                                            $itemId = 'section-'.$index.'-item-'.$itemIndex.'-'.$listField;
                                            $itemPlaceholder = $itemDefault($listDefaults, $item, $listField);
                                        @endphp
                                        <div class="ag-field">
                                            <label class="ag-visually-hidden" for="{{ $itemId }}">{{ $fieldLabels[$listField] }}: {{ $itemName }}</label>
                                            @if ($listField === 'answer')
                                                <textarea id="{{ $itemId }}" class="ag-input" rows="2" wire:model.live.debounce.600ms="{{ $itemPath }}" data-preview="{{ $itemPath }}" placeholder="{{ $itemPlaceholder !== '' ? $itemPlaceholder : $fieldLabels[$listField] }}"></textarea>
                                            @else
                                                <input id="{{ $itemId }}" @class(['ag-input', 'theme-editor__item-title' => $listField === $listFields[0]]) type="text" wire:model.live.debounce.600ms="{{ $itemPath }}" data-preview="{{ $itemPath }}" placeholder="{{ $itemPlaceholder !== '' ? $itemPlaceholder : $fieldLabels[$listField] }}">
                                            @endif
                                        </div>
                                    @endforeach
                                </li>
                            @endforeach
                            </x-ag.sort-list>
                            @if (count($listItems) < $limit)
                                <button type="button" class="theme-editor__add-item" wire:click="{{ $addAction }}({{ $index }})"><x-ag.icon name="plus" :size="15" />{{ __($addLabelKey) }}</button>
                            @endif
                        </fieldset>
                    @endif

                    @include('livewire.admin.appearance.partials.customize-copy', ['copyOwner' => $sectionType, 'copyScope' => $index, 'copyHeading' => __('admin.appearance.customize.sections.group_more')])

                    @if (in_array($sectionType, ['promo_split', 'highlights', 'featured_products'], true))
                        <fieldset class="theme-editor__group">
                            <legend class="theme-editor__group-legend"><x-ag.icon name="layout-template" :size="15" /><span>{{ __('admin.appearance.customize.sections.group_layout') }}</span></legend>
                            @if ($sectionType === 'featured_products')
                                <div class="ag-field">
                                    <label class="ag-field__label" for="section-{{ $index }}-limit">{{ __('admin.appearance.customize.sections.limit') }}</label>
                                    <input id="section-{{ $index }}-limit" class="ag-input theme-editor__number" type="number" min="1" max="24" wire:model.live.debounce.500ms="sections.{{ $index }}.limit">
                                </div>
                            @else
                                <div class="ag-field">
                                    <label class="ag-field__label" for="section-{{ $index }}-image">{{ __('admin.appearance.customize.sections.image') }}</label>
                                    <input id="section-{{ $index }}-image" class="ag-input" type="text" wire:model.blur="sections.{{ $index }}.image" placeholder="theme/banner.jpg">
                                    <p class="ag-field__hint">{{ __('admin.appearance.customize.sections.highlights_image_hint') }}</p>
                                </div>
                            @endif
                        </fieldset>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</div>
