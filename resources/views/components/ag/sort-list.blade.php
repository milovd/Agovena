@props(['action', 'label' => null, 'scope' => null])

{{-- Reorderable customizer list: rows are x-ag.sort-row; agSortList calls the Livewire $action(from, to). --}}
<div class="theme-editor__sort" x-data="agSortList" data-sort-action="{{ $action }}" @if ($scope !== null) data-sort-scope="{{ $scope }}" @endif data-sort-moved="{{ __('admin.appearance.customize.sort.moved', ['name' => ':name', 'position' => ':position']) }}">
    <ol class="theme-editor__rows" role="list" @if ($label) aria-label="{{ $label }}" @endif>
        {{ $slot }}
    </ol>
    <p class="ag-visually-hidden" aria-live="polite" data-sort-status></p>
</div>
