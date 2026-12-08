<footer class="ag-card__footer">
    @if ($canManage)
        <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ $isCreate ? __('admin.notifications.create') : __('admin.notifications.save_changes') }}</span>
            <span wire:loading wire:target="save">{{ __('common.saving') }}</span>
        </button>
    @endif
    <a class="ag-btn ag-btn--secondary" href="{{ route('admin.notifications') }}">{{ $canManage ? __('common.cancel') : __('common.back') }}</a>
</footer>
