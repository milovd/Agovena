@php
    $managePermission = $kind === 'module' ? 'modules.manage' : 'extensions.manage';
@endphp
<section class="ag-package-updates" aria-labelledby="package-updates-heading" wire:key="package-updates-{{ $kind }}">
    <div class="ag-package-updates__summary">
        <h2 id="package-updates-heading" class="ag-package-updates__title">
            {{ __('admin.packages.updates.heading') }}
            @if ($updateCount > 0)
                <span class="ag-badge ag-badge--info">{{ trans_choice('admin.packages.updates.count', $updateCount, ['count' => $updateCount]) }}</span>
            @elseif ($lastUpdateCheck === null)
                <span class="ag-badge ag-badge--muted">{{ __('admin.packages.updates.not_checked_badge') }}</span>
            @elseif ($lastUpdateCheckFailed > 0)
                <span class="ag-badge ag-badge--warning">{{ __('admin.packages.updates.incomplete_badge') }}</span>
            @else
                <span class="ag-badge ag-badge--success">{{ __('admin.packages.updates.none') }}</span>
            @endif
        </h2>
        <p class="ag-package-updates__meta">
            {{ $lastUpdateCheck !== null
                ? __('admin.packages.updates.last_checked', ['time' => $lastUpdateCheck])
                : __('admin.packages.updates.never_checked') }}
            @if ($lastUpdateCheck !== null && $lastUpdateCheckFailed > 0)
                <span class="ag-package-updates__warning">{{ trans_choice('admin.packages.updates.last_failed', $lastUpdateCheckFailed, ['count' => $lastUpdateCheckFailed]) }}</span>
            @endif
        </p>
    </div>
    @can($managePermission)
        <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="checkForUpdates" wire:loading.attr="disabled" wire:target="checkForUpdates">
            <x-ag.icon name="repeat" :size="16" />
            <span wire:loading.remove wire:target="checkForUpdates">{{ __('admin.packages.updates.check') }}</span>
            <span wire:loading wire:target="checkForUpdates">{{ __('admin.packages.updates.checking') }}</span>
        </button>
    @endcan
</section>
