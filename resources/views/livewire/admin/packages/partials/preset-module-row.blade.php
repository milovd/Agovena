@php
    $manifest = $row['manifest'];
    $updateVersion = ($updateVersions ?? [])[$manifest->id] ?? null;
    $otherPresetLabels = $otherPresetLabels ?? [];
    $uninstallConfirm = $otherPresetLabels !== []
        ? __('admin.modules.uninstall_shared_confirm', [
            'module' => $manifest->name,
            'presets' => implode(', ', $otherPresetLabels),
        ])
        : __('admin.packages.uninstall_confirm');
@endphp
<div class="ag-preset-module-row" wire:key="preset-module-row-{{ $presetId }}-{{ $manifest->id }}">
    <div class="ag-preset-module-row__intro">
        <x-ag.package-mark :manifest="$manifest" kind="module" />
        <div class="ag-preset-module-row__copy">
            <strong>{{ $manifest->name }}</strong>
            <span>{{ $manifest->description }}</span>
        </div>
    </div>
    <span @class(['ag-badge', 'ag-badge--info' => $updateVersion !== null, 'ag-badge--success' => $updateVersion === null && $row['enabled'], 'ag-badge--warning' => $updateVersion === null && $row['installed'] && ! $row['enabled'], 'ag-badge--muted' => ! $row['installed']])>
        {{ $updateVersion !== null ? __('admin.packages.updates.badge', ['version' => $updateVersion]) : __($row['lifecycle']->labelKey()) }}
    </span>
    <div class="ag-preset-module-row__actions">
        @can('modules.manage')
            @if (! $row['on_disk'] && $row['compatible'])
                <button type="button" class="ag-btn ag-btn--primary ag-btn--sm" wire:click="installFromMonorepo('{{ $row['monorepo_key'] }}')">{{ __('admin.packages.actions.download_install') }}</button>
            @elseif (! $row['installed'] && $row['compatible'] && $row['on_disk'])
                <button type="button" class="ag-btn ag-btn--primary ag-btn--sm" wire:click="install('{{ $manifest->id }}')">{{ __('admin.modules.actions.install') }}</button>
            @elseif ($row['enabled'])
                <button type="button" class="ag-package-card__icon-action ag-package-card__icon-action--on" wire:click="disable('{{ $manifest->id }}')" aria-label="{{ __('admin.modules.actions.disable') }}" title="{{ __('admin.modules.actions.disable') }}">
                    <x-ag.icon name="power" :size="17" />
                </button>
                <button
                    type="button"
                    class="ag-package-card__icon-action ag-package-card__icon-action--danger"
                    wire:confirm="{{ $uninstallConfirm }}"
                    wire:click="uninstallPackage('{{ $manifest->id }}')"
                    aria-label="{{ __('admin.packages.actions.uninstall') }}"
                    title="{{ __('admin.packages.actions.uninstall') }}"
                >
                    <x-ag.icon name="trash" :size="17" />
                </button>
            @elseif ($row['installed'] && $row['compatible'])
                <button type="button" class="ag-btn ag-btn--primary ag-btn--sm" wire:click="enable('{{ $manifest->id }}')">{{ __('admin.modules.actions.enable') }}</button>
                <button
                    type="button"
                    class="ag-package-card__icon-action ag-package-card__icon-action--danger"
                    wire:confirm="{{ $uninstallConfirm }}"
                    wire:click="uninstallPackage('{{ $manifest->id }}')"
                    aria-label="{{ __('admin.packages.actions.uninstall') }}"
                    title="{{ __('admin.packages.actions.uninstall') }}"
                >
                    <x-ag.icon name="trash" :size="17" />
                </button>
            @endif
            @if ($row['lifecycle']->value === 'update_available')
                <button
                    type="button"
                    class="ag-btn ag-btn--primary ag-btn--sm"
                    wire:click="updatePackage('{{ $manifest->id }}')"
                    wire:confirm="{{ __('admin.packages.updates.confirm', ['package' => $manifest->name, 'version' => $updateVersion ?? $manifest->version]) }}"
                    wire:loading.attr="disabled"
                    wire:target="updatePackage('{{ $manifest->id }}')"
                    wire:key="module-update-{{ $presetId }}-{{ $manifest->id }}"
                >{{ $updateVersion !== null ? __('admin.packages.updates.update_to', ['version' => $updateVersion]) : __('admin.packages.actions.update') }}</button>
            @endif
        @endcan
    </div>
</div>
