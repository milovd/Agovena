@props([
    'id',
    'field',
    'selected' => '',
    'placeholder' => '',
    'open' => false,
    'results' => [],
    'disabled' => false,
    'invalid' => false,
])
{{--
    Search select. The panel opens in the browser at once (agSearchSelect); Livewire then loads the
    matches through openPicker(field) and pickerTerm, and pick(field, id) stores the choice.
--}}
<div {{ $attributes->class(['ag-search-select', 'is-disabled' => $disabled]) }}
    x-data="agSearchSelect" data-field="{{ $field }}" data-open="{{ $open ? '1' : '0' }}"
    :class="{ 'is-open': open }"
    @click.outside="close()" @keydown.escape.window="close()">
    @if ($disabled)
        <div id="{{ $id }}" class="ag-search-select__control" aria-disabled="true">
            <span class="ag-search-select__value">{{ $selected !== '' ? $selected : $placeholder }}</span>
            <x-ag.icon name="lock" :size="15" />
        </div>
    @else
        <button id="{{ $id }}" type="button" @class(['ag-search-select__control', 'is-invalid' => $invalid])
            @click="toggle()" aria-haspopup="listbox" :aria-expanded="open.toString()">
            <span @class(['ag-search-select__value', 'is-placeholder' => $selected === ''])>{{ $selected !== '' ? $selected : $placeholder }}</span>
            <x-ag.icon name="chevron-down" :size="16" />
        </button>

        <div class="ag-search-select__panel" x-show="open" x-cloak>
            <div class="ag-search-select__search">
                <x-ag.icon name="search" :size="15" />
                <input type="search" @if ($open) wire:model.live.debounce.250ms="pickerTerm" @endif
                    placeholder="{{ __('admin.orders.inline.search') }}" autocomplete="off" aria-label="{{ __('admin.orders.inline.search') }}">
            </div>
            <div class="ag-search-select__options" role="listbox">
                @if ($open)
                    @forelse ($results as $result)
                        <button type="button" class="ag-search-select__option" role="option"
                            wire:key="{{ $id }}-option-{{ $result['id'] }}"
                            @click="choose()" wire:click="pick('{{ $field }}', {{ $result['id'] }})">
                            <span>{{ $result['label'] }}</span>
                            @if (! empty($result['hint']))
                                <span class="ag-search-select__hint">{{ $result['hint'] }}</span>
                            @endif
                        </button>
                    @empty
                        <p class="ag-search-select__empty">{{ __('admin.orders.inline.no_results') }}</p>
                    @endforelse
                @else
                    {{-- Shown only while the first matches load, and only after a short delay. --}}
                    <div class="ag-search-select__loading" aria-hidden="true">
                        <span class="ag-skeleton"></span>
                        <span class="ag-skeleton"></span>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
