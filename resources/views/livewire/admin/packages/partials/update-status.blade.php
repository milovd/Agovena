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

@if ($packageRefIsBranch || $packagesOnOtherRef !== [] || $refMovePreview !== [])
    <section class="ag-package-updates ag-package-ref" aria-labelledby="package-ref-heading" wire:key="package-ref-{{ $kind }}">
        <div class="ag-package-updates__summary">
            <h2 id="package-ref-heading" class="ag-package-updates__title">
                {{ __('admin.packages.ref.title') }}
                <code class="ag-package-ref__name">{{ $packageRef }}</code>
                @if ($packageRefIsBranch)
                    <span class="ag-badge ag-badge--warning">{{ __('admin.packages.ref.branch_badge') }}</span>
                @endif
            </h2>
            <p class="ag-package-updates__meta">
                @if ($packageRefIsBranch)
                    <span class="ag-package-updates__warning">{{ __('admin.packages.ref.branch_warning', ['ref' => $packageRef, 'tag' => $packageRefTag]) }}</span>
                @else
                    {{ __('admin.packages.ref.current', ['ref' => $packageRef]) }}
                @endif
                @if ($packagesOnOtherRef !== [])
                    {{ trans_choice('admin.packages.ref.other_refs', count($packagesOnOtherRef), ['count' => count($packagesOnOtherRef), 'ref' => $packageRef]) }}
                @endif
            </p>
        </div>
        @can($managePermission)
            @if ($packagesOnOtherRef !== [] && $refMovePreview === [])
                <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="previewRefMove" wire:loading.attr="disabled" wire:target="previewRefMove">
                    <x-ag.icon name="repeat" :size="16" />
                    <span wire:loading.remove wire:target="previewRefMove">{{ __('admin.packages.ref.move', ['ref' => $packageRef]) }}</span>
                    <span wire:loading wire:target="previewRefMove">{{ __('common.loading') }}</span>
                </button>
            @endif
            @if ($refMovePreview !== [])
                @php
                    $movable = count(array_filter($refMovePreview, static fn (array $row): bool => ! $row['modified']));
                @endphp
                <div class="ag-package-ref__preview" role="region" aria-labelledby="package-ref-preview-heading">
                    <h3 id="package-ref-preview-heading" class="ag-package-ref__preview-title">{{ __('admin.packages.ref.preview_title', ['ref' => $packageRef]) }}</h3>
                    <p class="ag-package-updates__meta">{{ __('admin.packages.ref.preview_lede', ['ref' => $packageRef]) }}</p>
                    <ul class="ag-package-ref__list">
                        @foreach ($refMovePreview as $row)
                            <li wire:key="ref-move-{{ $row['id'] }}">
                                <strong>{{ $row['id'] }}</strong>
                                <span>{{ $row['version'] }} <code>{{ $row['ref'] }}</code></span>
                                <x-ag.icon name="arrow-right" :size="14" />
                                <span>{{ $row['target'] ?? __('admin.packages.ref.preview_unknown') }} <code>{{ $packageRef }}</code></span>
                                @if ($row['modified'])
                                    <span class="ag-badge ag-badge--warning">{{ __('admin.packages.ref.preview_modified') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="ag-form__actions">
                        @if ($movable > 0)
                            <button type="button" class="ag-btn ag-btn--primary ag-btn--sm" wire:click="moveToPinnedRef" wire:loading.attr="disabled" wire:target="moveToPinnedRef">
                                <span wire:loading.remove wire:target="moveToPinnedRef">{{ trans_choice('admin.packages.ref.confirm', $movable, ['count' => $movable]) }}</span>
                                <span wire:loading wire:target="moveToPinnedRef">{{ __('common.loading') }}</span>
                            </button>
                        @endif
                        <button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" wire:click="cancelRefMove">{{ __('admin.packages.ref.cancel') }}</button>
                    </div>
                </div>
            @endif
        @endcan
    </section>
@endif
