@props([
    'label',
    'meta' => null,
    'icon' => null,
    'edit' => null,
    'delete' => null,
    'deleteConfirm' => null,
    'sortable' => true,
])

{{-- One row of a reorderable customizer list (sections, menu items): handle, name, Edit, Delete. --}}
<li {{ $attributes->class(['theme-editor__sort-item']) }} data-sort-item data-sort-label="{{ $label }}">
    <div class="theme-editor__sort-row">
        @if ($sortable)
            <button type="button" class="theme-editor__handle" data-sort-handle aria-label="{{ __('admin.appearance.customize.sort.move', ['name' => $label]) }}" title="{{ __('admin.appearance.customize.sort.help') }}">
                <x-ag.icon name="grip-vertical" :size="16" />
            </button>
        @endif
        @if ($icon)
            <span class="theme-editor__row-icon" aria-hidden="true"><x-ag.icon :name="$icon" :size="15" /></span>
        @endif
        <span class="theme-editor__row-text">
            <span class="theme-editor__row-title">{{ $label }}{{ $badge ?? '' }}</span>
            @if (filled($meta))
                <span class="theme-editor__row-meta">{{ $meta }}</span>
            @endif
        </span>
        @if ($edit)
            <button type="button" class="ag-icon-btn" wire:click="{{ $edit }}" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $label }}"><x-ag.icon name="pencil" :size="15" /></button>
        @endif
        @if ($delete)
            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="{{ $delete }}" @if ($deleteConfirm) wire:confirm="{{ $deleteConfirm }}" @endif title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ $label }}"><x-ag.icon name="trash" :size="15" /></button>
        @endif
    </div>
</li>
