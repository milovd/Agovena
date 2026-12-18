@php
    /** @var string $groupKey One schema group of the active Theme, rendered as a fieldset of its fields. */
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
            @elseif ($field->type === 'image')
                {{-- A path on the public disk, like a section image (ThemeConfig::mediaPath on save). --}}
                <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                <input id="{{ $fieldId }}" class="ag-input" type="text" maxlength="256" wire:model.blur="values.{{ $field->key }}" placeholder="theme/sign-in.jpg" @if ($field->help) aria-describedby="{{ $fieldId }}-help" @endif>
            @elseif ($field->key === 'footer.tagline')
                <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                <input id="{{ $fieldId }}" class="ag-input" type="text" maxlength="240" wire:model.live.debounce.500ms="footerTagline.{{ $locale }}" data-preview="footerTagline.{{ $locale }}" placeholder="{{ trans('storefront.theme_defaults.footer_tagline', [], $locale) }}">
            @else
                <label class="ag-field__label" for="{{ $fieldId }}">{{ $translate($field->label) }}</label>
                <input id="{{ $fieldId }}" class="ag-input" type="text" wire:model.live.debounce.500ms="values.{{ $field->key }}">
            @endif
            @if ($field->help)
                <p class="ag-field__help" id="{{ $fieldId }}-help">{{ $translate($field->help) }}</p>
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
