{{-- Customizer texts tab: every storefront and customer account text, per language. Part of livewire.admin.appearance.customize. --}}
<div class="theme-editor__texts">
    <div class="theme-editor__list-head">
        <h2 class="theme-editor__panel-title">{{ __('admin.appearance.customize.texts.heading') }}</h2>
        <p class="theme-editor__panel-help">{{ __('admin.appearance.customize.texts.help') }}</p>
    </div>

    <div class="theme-editor__text-search">
        <x-ag.icon name="search" :size="15" />
        <label class="ag-visually-hidden" for="customizer-text-search">{{ __('admin.appearance.customize.texts.search') }}</label>
        <input id="customizer-text-search" class="ag-input" type="search" wire:model.live.debounce.300ms="textSearch" placeholder="{{ __('admin.appearance.customize.texts.search') }}" autocomplete="off">
    </div>

    @if (! $textPanel['searching'] && $textGroup === '')
        <ol class="theme-editor__rows" role="list">
            @foreach ($textPanel['groups'] as $groupKey => $group)
                <li wire:key="text-group-{{ $groupKey }}">
                    <button type="button" class="theme-editor__row" wire:click="openTextGroup('{{ $groupKey }}')">
                        <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="str_starts_with($groupKey, 'customer.') ? 'user' : 'type'" :size="16" /></span>
                        <span class="theme-editor__row-text">
                            <span class="theme-editor__row-title">{{ $group['label'] }}</span>
                            <span class="theme-editor__row-meta">
                                {{ trans_choice('admin.appearance.customize.texts.count', $group['count'], ['count' => $group['count']]) }}
                                @if ($group['edited'] > 0)
                                    · {{ __('admin.appearance.customize.texts.edited', ['count' => $group['edited']]) }}
                                @endif
                            </span>
                        </span>
                        <x-ag.icon name="chevron-right" :size="16" class="theme-editor__row-chevron" />
                    </button>
                </li>
            @endforeach
        </ol>
    @else
        @if (! $textPanel['searching'])
            <header class="theme-editor__detail-head">
                <button type="button" class="theme-editor__back" wire:click="openTextGroup('')">
                    <x-ag.icon name="arrow-left" :size="15" />
                    <span>{{ __('admin.appearance.customize.texts.all') }}</span>
                </button>
                <h3 class="theme-editor__text-group">{{ $textPanel['groups'][$textGroup]['label'] ?? '' }}</h3>
            </header>
        @endif

        @forelse ($textPanel['rows'] as $row)
            @php $fieldId = 'text-'.str_replace('.', '-', $row['key']); @endphp
            <div class="ag-field theme-editor__text-field" wire:key="text-{{ $row['key'] }}-{{ $locale }}">
                <label class="ag-field__label" for="{{ $fieldId }}">{{ $row['label'] }}</label>
                @if ($row['long'])
                    <textarea id="{{ $fieldId }}" class="ag-input ag-input--area" rows="3" maxlength="2000" wire:model.live.debounce.500ms="texts.{{ $row['key'] }}.{{ $locale }}" data-preview="texts.{{ $row['key'] }}.{{ $locale }}" placeholder="{{ $row['default'] }}"></textarea>
                @else
                    <input id="{{ $fieldId }}" class="ag-input" type="text" maxlength="2000" wire:model.live.debounce.500ms="texts.{{ $row['key'] }}.{{ $locale }}" data-preview="texts.{{ $row['key'] }}.{{ $locale }}" placeholder="{{ $row['default'] }}">
                @endif
            </div>
        @empty
            <p class="theme-customizer__empty">{{ __('admin.appearance.customize.texts.none') }}</p>
        @endforelse
    @endif
</div>
