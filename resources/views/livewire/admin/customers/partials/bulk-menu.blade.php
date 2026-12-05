{{-- Customer bulk actions menu. Rendered in the table header (desktop) and in the mobile selection bar. --}}
<div class="ag-menu ag-bulk-selection__actions" x-data="agDisclosure" @keydown.escape.window="close(true)" @click.outside="close()">
    <button type="button" class="ag-icon-btn" @click="toggle()" :aria-expanded="open.toString()" aria-controls="{{ $menuId }}" title="{{ __('common.actions') }}" aria-label="{{ __('common.actions') }}" @disabled($selectedCount === 0) :disabled="isEmpty"><x-ag.icon name="more-horizontal" :size="16" /></button>
    <div id="{{ $menuId }}" class="ag-menu__panel" x-show="open" x-cloak role="group" aria-label="{{ __('common.actions') }}">
        <button type="button" class="ag-menu__item ag-menu__item--danger" wire:click="bulkDeleteCustomers" wire:confirm="{{ __('admin.customers.bulk_confirm_delete') }}" :disabled="isEmpty">{{ __('admin.customers.bulk_delete') }}</button>
    </div>
</div>
