<div class="admin-page ag-list-page notification-templates">
    <x-ag.page-header :heading="__('admin.notifications.title')" :lede="__('admin.notifications.lede')">
        <x-slot:actions>
            @can('notifications.manage')
                <a class="ag-btn ag-btn--primary" href="{{ route('admin.notifications.create') }}">
                    <x-ag.icon name="plus" :size="16" />
                    {{ __('admin.notifications.add') }}
                </a>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="ag-alert ag-alert--danger" role="alert">{{ session('error') }}</p>
    @endif

    <x-ag.table-toolbar filters>
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline ag-field--search">
                <label class="visually-hidden" for="notification-search">{{ __('admin.notifications.search_label') }}</label>
                <input id="notification-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.notifications.search_placeholder') }}">
            </div>
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="notification-source">{{ __('admin.notifications.source') }}</label>
                <select id="notification-source" class="ag-select" wire:model.live="source">
                    <option value="">{{ __('admin.notifications.source_all') }}</option>
                    <option value="customized">{{ __('admin.notifications.customized') }}</option>
                    <option value="default">{{ __('admin.notifications.default') }}</option>
                </select>
            </div>
        </div>
    </x-ag.table-toolbar>

    @if ($bulkResult !== null)
        <div class="ag-alert {{ $bulkResult['skipped'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.notifications.bulk_result', $bulkResult) }}
        </div>
    @endif

    @if ($definitions === [])
        <div class="ag-empty" role="status">
            @if ($hasDefinitions)
                <p class="ag-empty__title">{{ __('common.no_matching_filter') }}</p>
                <div class="ag-empty__actions">
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="clearFilters">{{ __('common.clear_filter') }}</button>
                </div>
            @else
                <p class="ag-empty__title">{{ __('admin.notifications.empty') }}</p>
            @endif
        </div>
    @else
        @php
            $canBulk = auth()->user()?->can('notifications.manage') ?? false;
            $visibleKeys = array_map(static fn ($definition): string => $definition->key, $definitions);
            $selectedKeyStrings = array_map(static fn ($key) => is_string($key) ? $key : '', $selectedKeys);
            $allSelected = $visibleKeys !== [] && array_diff($visibleKeys, $selectedKeyStrings) === [];
            $toggleLabel = __($allSelected ? 'admin.notifications.bulk_deselect_page' : 'admin.notifications.bulk_select_page');
        @endphp
        <div
            class="ag-bulk-selection__scope"
            @if ($canBulk)
                x-data="agBulkSelection"
                data-bulk-model="selectedKeys"
                data-bulk-visible="{{ json_encode($visibleKeys) }}"
                data-bulk-count-label="{{ __('admin.notifications.bulk_selected', ['count' => '__COUNT__']) }}"
                data-bulk-select-label="{{ __('admin.notifications.bulk_select_page') }}"
                data-bulk-deselect-label="{{ __('admin.notifications.bulk_deselect_page') }}"
            @endif
        >
            @if ($canBulk)
                @error('selectedKeys') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
                <div class="ag-toolbar ag-catalog-bulk-mobile" role="region" aria-label="{{ __('admin.notifications.bulk_selected', ['count' => count($selectedKeys)]) }}">
                    <button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button>
                    <span aria-live="polite" x-text="countLabel">{{ __('admin.notifications.bulk_selected', ['count' => count($selectedKeys)]) }}</span>
                    @include('livewire.admin.notifications.partials.bulk-menu', ['menuId' => 'notification-bulk-actions-mobile', 'selectedCount' => count($selectedKeys)])
                </div>
            @endif
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" aria-label="{{ __('admin.notifications.list_heading') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search,source">
                <table class="ag-table ag-table--mobile-cards notification-templates__table">
                    <caption class="visually-hidden">{{ __('admin.notifications.list_heading') }}</caption>
                    <thead>
                        <tr>
                            @if ($canBulk)
                                <th scope="col" class="ag-table__select-col"><button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button></th>
                            @endif
                            <th scope="col">{{ __('admin.notifications.event') }} @if ($canBulk)<span class="ag-bulk-selection__count" aria-live="polite" x-text="countLabel">{{ __('admin.notifications.bulk_selected', ['count' => count($selectedKeys)]) }}</span>@endif</th>
                            <th scope="col">{{ __('admin.notifications.channels') }}</th>
                            <th scope="col">{{ __('admin.notifications.format') }}</th>
                            <th scope="col">{{ __('admin.notifications.source') }}</th>
                            <th scope="col" class="ag-bulk-selection__header-actions">
                                @if ($canBulk)
                                    @include('livewire.admin.notifications.partials.bulk-menu', ['menuId' => 'notification-bulk-actions', 'selectedCount' => count($selectedKeys)])
                                @else
                                    <span class="visually-hidden">{{ __('common.actions') }}</span>
                                @endif
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($definitions as $definition)
                            @php
                                $template = $templates->get($definition->key);
                                $mailEnabled = $template?->mail_enabled ?? true;
                                $inAppEnabled = $template?->in_app_enabled ?? true;
                                $pushEnabled = $template?->push_enabled ?? true;
                            @endphp
                            <tr wire:key="notification-template-{{ $definition->key }}" @class(['notification-templates__row--selectable' => $canBulk])>
                                @if ($canBulk)
                                    <td class="ag-table__select-col notification-templates__select"><x-ag.checkbox id="notification-select-{{ $definition->key }}" wire:model="selectedKeys" value="{{ $definition->key }}" aria-label="{{ __('admin.notifications.bulk_select_row', ['name' => __($definition->label)]) }}" /></td>
                                @endif
                                <td data-label="{{ __('admin.notifications.event') }}">
                                    <div class="ag-table__primary">
                                        <span class="ag-table__name">{{ __($definition->label) }}</span>
                                        <span class="ag-muted">{{ $definition->key }}</span>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.notifications.channels') }}">
                                    <div class="notification-templates__channel-badges" aria-label="{{ __('admin.notifications.channels') }}">
                                        <span @class(['ag-badge', 'ag-badge--success' => $mailEnabled, 'ag-badge--muted' => ! $mailEnabled])>{{ __('admin.notifications.mail_short') }}</span>
                                        <span @class(['ag-badge', 'ag-badge--success' => $inAppEnabled, 'ag-badge--muted' => ! $inAppEnabled])>{{ __('admin.notifications.in_app_short') }}</span>
                                        <span @class(['ag-badge', 'ag-badge--success' => $pushEnabled, 'ag-badge--muted' => ! $pushEnabled])>{{ __('admin.notifications.push_short') }}</span>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.notifications.format') }}">{{ $template?->mail_format ? __('admin.notifications.formats.'.$template->mail_format) : __('admin.notifications.default_format') }}</td>
                                <td data-label="{{ __('admin.notifications.source') }}">
                                    <span @class(['ag-badge', 'ag-badge--info' => $template, 'ag-badge--muted' => ! $template])>
                                        {{ $template ? __('admin.notifications.customized') : __('admin.notifications.default') }}
                                    </span>
                                </td>
                                <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                    <x-ag.row-actions>
                                        @can('notifications.manage')
                                            <a
                                                class="ag-icon-btn"
                                                href="{{ route('admin.notifications.edit', $definition->key) }}"
                                                title="{{ __('common.edit') }}"
                                                aria-label="{{ __('admin.notifications.edit_aria', ['name' => __($definition->label)]) }}"
                                            >
                                                <x-ag.icon name="pencil" :size="16" />
                                            </a>
                                            @if ($template)
                                                <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="confirmRemove('{{ $definition->key }}')" title="{{ __('common.remove') }}" aria-label="{{ __('admin.notifications.remove_aria', ['name' => __($definition->label)]) }}"><x-ag.icon name="trash" :size="16" /></button>
                                            @endif
                                        @else
                                            <a
                                                class="ag-icon-btn"
                                                href="{{ route('admin.notifications.edit', $definition->key) }}"
                                                title="{{ __('common.view') }}"
                                                aria-label="{{ __('admin.notifications.view_aria', ['name' => __($definition->label)]) }}"
                                            >
                                                <x-ag.icon name="eye" :size="16" />
                                            </a>
                                        @endcan
                                    </x-ag.row-actions>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($confirmingDefinition)
        <div class="ag-modal" role="dialog" aria-modal="true" aria-labelledby="remove-notification-template-title">
            <div class="ag-modal__backdrop" wire:click="cancelRemove"></div>
            <div class="ag-modal__panel">
                <h3 id="remove-notification-template-title" class="ag-modal__title">
                    {{ __('admin.notifications.remove_title', ['name' => __($confirmingDefinition->label)]) }}
                </h3>
                <p class="ag-modal__text">{{ __('admin.notifications.remove_text') }}</p>
                <div class="ag-modal__actions">
                    <button type="button" class="ag-btn ag-btn--danger" wire:click="remove">{{ __('common.remove') }}</button>
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelRemove">{{ __('common.cancel') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
