@php
    /** @var string $copyOwner A section type, "header" or "footer" (EditableTexts::GROUPS). */
    $copyKeys = \App\Agovena\Theme\EditableTexts::GROUPS[$copyOwner] ?? [];
    $copyIdPrefix = 'copy-'.$copyOwner.(isset($copyScope) ? '-'.$copyScope : '');
    $copyDefaults = collect($copyKeys)->map(static fn (string $key): string => \App\Agovena\Theme\EditableTexts::fileText($key, $locale));
    $hasCounter = $copyDefaults->contains(static fn (string $text): bool => str_contains($text, ':count'));
    $hasName = $copyDefaults->contains(static fn (string $text): bool => str_contains($text, ':name'));
@endphp
@if ($copyKeys !== [])
    <fieldset class="theme-editor__group" wire:key="{{ $copyIdPrefix }}">
        <legend class="theme-editor__group-legend">
            <x-ag.icon name="type" :size="15" />
            <span>{{ $copyHeading }}</span>
        </legend>
        <div class="theme-editor__copy">
            @foreach ($copyKeys as $copyKey)
                @php
                    $copyId = $copyIdPrefix.'-'.str_replace(['.', '_'], '-', $copyKey);
                    $copyPath = 'texts.'.$copyKey.'.'.$locale;
                @endphp
                <div @class(['ag-field', 'theme-editor__copy-field--half' => str_ends_with($copyKey, '_one') || str_ends_with($copyKey, '_other')])>
                    <label class="ag-field__label" for="{{ $copyId }}">{{ __(\App\Agovena\Theme\EditableTexts::labelKey($copyKey)) }}</label>
                    <input id="{{ $copyId }}" class="ag-input" type="text" maxlength="{{ \App\Agovena\Theme\EditableTexts::MAX_LENGTH }}" wire:model.live.debounce.500ms="{{ $copyPath }}" data-preview="{{ $copyPath }}" placeholder="{{ \App\Agovena\Theme\EditableTexts::fileText($copyKey, $locale) }}">
                </div>
            @endforeach
        </div>
        @if ($hasCounter)
            <p class="ag-field__hint">{{ __('admin.appearance.customize.copy.count_hint') }}</p>
        @endif
        @if ($hasName)
            <p class="ag-field__hint">{{ __('admin.appearance.customize.copy.name_hint') }}</p>
        @endif
    </fieldset>
@endif
