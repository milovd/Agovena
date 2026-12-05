{{-- Category bulk actions menu. Rendered in the table header (desktop) and in the mobile selection bar. --}}
<div class="ag-menu ag-bulk-selection__actions" x-data="agDisclosure" @keydown.escape.window="close(true)" @click.outside="close()">
    <button type="button" class="ag-icon-btn" @click="toggle()" :aria-expanded="open.toString()" aria-controls="{{ $menuId }}" title="{{ __('common.actions') }}" aria-label="{{ __('common.actions') }}" @disabled($selectedCount === 0) :disabled="isEmpty"><x-ag.icon name="more-horizontal" :size="16" /></button>
    <div id="{{ $menuId }}" class="ag-menu__panel" x-show="open" x-cloak role="group" aria-label="{{ __('common.actions') }}">
        @can('categories.update')
            <button type="button" class="ag-menu__item" wire:click="bulkSetActive(true)" wire:confirm="{{ __('admin.categories.bulk_confirm_activate') }}" :disabled="isEmpty">{{ __('admin.categories.bulk_activate') }}</button>
            <button type="button" class="ag-menu__item" wire:click="bulkSetActive(false)" wire:confirm="{{ __('admin.categories.bulk_confirm_deactivate') }}" :disabled="isEmpty">{{ __('admin.categories.bulk_deactivate') }}</button>
        @endcan
        @can('categories.delete')
            <button type="button" class="ag-menu__item ag-menu__item--danger" wire:click="bulkDeleteCategories" wire:confirm="{{ __('admin.categories.bulk_confirm_delete') }}" :disabled="isEmpty">{{ __('admin.categories.bulk_delete') }}</button>
        @endcan
    </div>
</div>
