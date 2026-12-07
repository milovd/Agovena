@php
    $groupKeys = match ($tab) {
        'header' => ['header'],
        'storefront' => ['footer', 'catalog'],
        default => ['appearance', 'branding'],
    };
    $groupIcons = ['appearance' => 'sun', 'branding' => 'palette', 'header' => 'menu', 'footer' => 'layout-template', 'catalog' => 'shopping-bag'];
@endphp
<div class="theme-editor__settings">
    <div class="theme-editor__list-head">
        <h2 class="theme-editor__panel-title">{{ __('admin.appearance.customize.tab_heading_'.$tab) }}</h2>
        <p class="theme-editor__panel-help">{{ __('admin.appearance.customize.tab_help_'.$tab) }}</p>
    </div>

    @if ($tab === 'design' && ($looks ?? []) !== [])
        <fieldset class="theme-editor__group theme-editor__looks" wire:key="group-looks">
            <legend class="theme-editor__group-legend">
                <x-ag.icon name="swatch-book" :size="15" />
                <span>{{ __('admin.appearance.customize.looks.heading') }}</span>
            </legend>
            <p class="ag-field__hint">{{ __('admin.appearance.customize.looks.help') }}</p>
            <div class="theme-editor__look-grid">
                @foreach ($looks as $look)
                    @php $lookName = $translate($look['label']); @endphp
                    <button
                        type="button"
                        @class(['theme-editor__look', 'is-active' => $activeLook === $look['key']])
                        wire:key="look-{{ $look['key'] }}"
                        wire:click="applyLook('{{ $look['key'] }}')"
                        aria-pressed="{{ $activeLook === $look['key'] ? 'true' : 'false' }}"
                        title="{{ __('admin.appearance.customize.looks.apply', ['name' => $lookName]) }}"
                        data-look="{{ $look['key'] }}"
                    >
                        <span class="theme-editor__look-bar" aria-hidden="true">
                            @foreach ($look['swatches'] as $swatch)
                                @if (\App\Agovena\Theme\ThemeSettingsSchema::isHexColor($swatch))
                                    <span class="theme-editor__look-swatch" style="--look-swatch: {{ $swatch }}"></span>
                                @endif
                            @endforeach
                        </span>
                        <span class="theme-editor__look-name">{{ $lookName }}</span>
                    </button>
                @endforeach
            </div>
        </fieldset>
    @endif

    @foreach ($groupKeys as $groupKey)
        @if (isset($groups[$groupKey]))
            @php
                $groupLabelKey = 'admin.appearance.customize.groups.'.$groupKey;
                $fields = collect($groups[$groupKey])->reject(fn ($field) => in_array($field->type, ['sections', 'usp_items'], true));
                $colorFields = $fields->filter(fn ($field) => $field->type === 'color');
                $otherFields = $fields->reject(fn ($field) => $field->type === 'color');
            @endphp
            <fieldset class="theme-editor__group theme-customizer__card--{{ $groupKey }}" wire:key="group-{{ $groupKey }}">
                <legend class="theme-editor__group-legend">
                    <x-ag.icon :name="$groupIcons[$groupKey] ?? 'settings'" :size="15" />
                    <span>{{ \Illuminate\Support\Facades\Lang::has($groupLabelKey) ? __($groupLabelKey) : ucfirst(str_replace('_', ' ', $groupKey)) }}</span>
                </legend>

                @foreach ($otherFields as $field)
                    @php $fieldId = 'tf-'.md5($field->key); @endphp
                    <div class="ag-field" wire:key="field-{{ $field->key }}">
                        @if ($field->type === 'boolean')
                            <x-ag.switch :id="$fieldId" wire:model.live="values.{{ $field->key }}" value="1" :label="$translate($field->label)" />
                        @elseif ($field->type === 'select')
                            <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                            <select id="{{ $fieldId }}" class="ag-select" wire:model.live="values.{{ $field->key }}">
                                @foreach ($field->options ?? [] as $option)
                                    @php $optionLabelKey = 'admin.appearance.theme_options.'.$field->key.'.'.$option; @endphp
                                    <option value="{{ $option }}">
                                        @if ($field->key === 'appearance.default_color_mode')
                                            {{ __('admin.appearance.customize.color_modes.'.$option) }}
                                        @else
                                            {{ \Illuminate\Support\Facades\Lang::has($optionLabelKey) ? __($optionLabelKey) : $option }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        @elseif ($field->key === 'footer.tagline')
                            <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                            <input id="{{ $fieldId }}" class="ag-input" type="text" maxlength="240" wire:model.live.debounce.500ms="footerTagline.{{ $locale }}" data-preview="footerTagline.{{ $locale }}" placeholder="{{ trans('storefront.theme_defaults.footer_tagline', [], $locale) }}">
                        @else
                            <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                            <input id="{{ $fieldId }}" class="ag-input" type="text" wire:model.live.debounce.500ms="values.{{ $field->key }}">
                        @endif
                        @if ($field->help)
                            <p class="ag-field__help">{{ $translate($field->help) }}</p>
                        @endif
                        @error('values.'.$field->key)
                            <p class="ag-field__error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                @if ($colorFields->isNotEmpty())
                    @foreach ($colorFields->groupBy(fn ($field) => str_starts_with((string) $field->key, 'colors.dark') ? 'dark' : 'light') as $mode => $modeFields)
                        <div class="theme-editor__swatches">
                            <p class="theme-editor__swatch-mode">
                                <x-ag.icon :name="$mode === 'dark' ? 'moon' : 'sun'" :size="14" />
                                {{ __('admin.appearance.customize.color_group_'.$mode) }}
                            </p>
                            @foreach ($modeFields as $field)
                                @php $fieldId = 'tf-'.md5($field->key); @endphp
                                <label class="theme-editor__swatch" for="{{ $fieldId }}" wire:key="field-{{ $field->key }}">
                                    <input id="{{ $fieldId }}" class="theme-customizer__color" type="color" wire:model.live.debounce.250ms="values.{{ $field->key }}">
                                    <span class="theme-editor__swatch-text">
                                        <span>{{ $translate($field->label) }}</span>
                                        <code>{{ strtoupper((string) data_get($values, $field->key)) }}</code>
                                    </span>
                                </label>
                                @error('values.'.$field->key)
                                    <p class="ag-field__error" role="alert">{{ $message }}</p>
                                @enderror
                            @endforeach
                        </div>
                    @endforeach
                @endif
            </fieldset>
        @endif
    @endforeach

    {{-- Menus live in the database and save at once, unlike the draft settings around them. --}}
    @can('navigation.view')
        @foreach ($tab === 'header' ? ['header'] : ($tab === 'storefront' ? ['footer', 'footer_legal'] : []) as $menuHandle)
            <livewire:admin.content.menu-editor :handle="$menuHandle" :locale="$locale" :reveal="$revealMenuItem" :key="'menu-editor-'.$menuHandle" />
        @endforeach
    @endcan

    @if ($tab === 'header')
        <fieldset class="theme-editor__group" wire:key="group-usp">
            <legend class="theme-editor__group-legend">
                <x-ag.icon name="sparkles" :size="15" />
                <span>{{ __('admin.appearance.customize.usp.heading') }}</span>
            </legend>
            <p class="ag-field__hint">{{ __('admin.appearance.customize.usp.help') }}</p>

            @php
                $uspDefaults = $config->defaultItems('usp', $locale);
                // The storefront numbers the items it shows; new items without text are not shown yet.
                $uspShown = [];
                foreach ($uspItems as $uspIndex => $uspItem) {
                    if (is_array($uspItem) && (is_int($uspItem['preset'] ?? null) || $config->normalizeText($uspItem['text'] ?? '', 240) !== [])) {
                        $uspShown[$uspIndex] = count($uspShown);
                    }
                }
                $uspField = static fn (array $usp, array $default, string $field): string => is_string($usp[$field][$locale] ?? null) && $usp[$field][$locale] !== '' ? $usp[$field][$locale] : (string) ($default[$field] ?? '');
            @endphp
            @if ($uspItems === [])
                <div class="theme-customizer__empty">{{ __('admin.appearance.customize.usp.empty') }}</div>
            @else
                <x-ag.sort-list action="moveUspItemTo" :label="__('admin.appearance.customize.usp.heading')">
                    @foreach ($uspItems as $index => $usp)
                        @php
                            $uspDefault = is_int($usp['preset'] ?? null) ? ($uspDefaults[$usp['preset']] ?? []) : [];
                            $shown = $uspShown[$index] ?? null;
                            $uspName = __('admin.appearance.customize.usp.item', ['number' => $index + 1]);
                            $uspText = $uspField($usp, $uspDefault, 'text');
                        @endphp
                        <li class="theme-editor__sort-item theme-editor__item" wire:key="usp-{{ $index }}" data-sort-item data-sort-label="{{ $uspName }}">
                            <div class="theme-editor__item-head">
                                <button type="button" class="theme-editor__handle" data-sort-handle aria-label="{{ __('admin.appearance.customize.sort.move', ['name' => $uspName]) }}" title="{{ __('admin.appearance.customize.sort.help') }}"><x-ag.icon name="grip-vertical" :size="16" /></button>
                                <span class="theme-editor__item-label">{{ $uspName }}</span>
                                <span class="theme-editor__usp-sample" title="{{ __('admin.appearance.customize.usp.shows_as') }}">{!! \App\Agovena\Theme\ThemeConfig::emphasizeHtml($uspText, $uspField($usp, $uspDefault, 'emphasis')) !!}</span>
                                <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeUspItem({{ $index }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ $uspName }}"><x-ag.icon name="trash" :size="15" /></button>
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="usp-text-{{ $index }}">{{ __('admin.appearance.customize.usp.text') }}</label>
                                <input id="usp-text-{{ $index }}" class="ag-input" type="text" maxlength="240" wire:model.live.debounce.500ms="uspItems.{{ $index }}.text.{{ $locale }}" @if ($shown !== null) data-preview="uspItems.{{ $shown }}.text.{{ $locale }}" @endif placeholder="{{ $uspDefault['text'] ?? __('admin.appearance.customize.usp.empty_item') }}">
                            </div>
                            <div class="theme-editor__pair">
                                <div class="ag-field">
                                    <label class="ag-field__label" for="usp-emphasis-{{ $index }}">{{ __('admin.appearance.customize.usp.emphasis') }}</label>
                                    <input id="usp-emphasis-{{ $index }}" class="ag-input" type="text" maxlength="120" wire:model.live.debounce.500ms="uspItems.{{ $index }}.emphasis.{{ $locale }}" placeholder="{{ ($uspDefault['emphasis'] ?? '') !== '' ? $uspDefault['emphasis'] : __('admin.appearance.customize.usp.emphasis_placeholder') }}">
                                </div>
                                <div class="ag-field">
                                    <label class="ag-field__label" for="usp-short-{{ $index }}">{{ __('admin.appearance.customize.usp.short') }}</label>
                                    <input id="usp-short-{{ $index }}" class="ag-input" type="text" maxlength="120" wire:model.live.debounce.500ms="uspItems.{{ $index }}.short.{{ $locale }}" @if ($shown !== null) data-preview="uspItems.{{ $shown }}.short.{{ $locale }}" @endif placeholder="{{ ($uspDefault['short'] ?? '') !== '' ? $uspDefault['short'] : __('admin.appearance.customize.usp.short_placeholder') }}">
                                </div>
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="usp-link-{{ $index }}">{{ __('admin.appearance.customize.usp.link') }}</label>
                                <input id="usp-link-{{ $index }}" class="ag-input" type="text" wire:model.live.debounce.500ms="uspItems.{{ $index }}.href" placeholder="{{ __('admin.appearance.customize.usp.link_placeholder') }}">
                            </div>
                            <x-ag.switch id="usp-highlight-{{ $index }}" wire:model.live="uspItems.{{ $index }}.highlight" value="1" :label="__('admin.appearance.customize.usp.highlight')" />
                        </li>
                    @endforeach
                </x-ag.sort-list>
            @endif
            <button type="button" class="theme-editor__add-item" wire:click="addUspItem"><x-ag.icon name="plus" :size="15" />{{ __('admin.appearance.customize.usp.add') }}</button>
        </fieldset>

        @include('livewire.admin.appearance.partials.customize-copy', ['copyOwner' => 'header', 'copyHeading' => __('admin.appearance.customize.copy.header_heading')])
    @endif

    @if ($tab === 'storefront')
        @include('livewire.admin.appearance.partials.customize-copy', ['copyOwner' => 'footer', 'copyHeading' => __('admin.appearance.customize.copy.footer_heading')])
    @endif
</div>
