<div class="admin-page admin-page--roles ag-list-page">
    <x-ag.page-header :heading="__('admin.roles.title')" :lede="auth()->user()?->can('roles.create') ? __('admin.roles.lede') : __('admin.roles.lede_viewer')">
        <x-slot:actions>
            @can('roles.create')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="create" aria-expanded="{{ $canShowForm && ! $editingId ? 'true' : 'false' }}" aria-controls="role-form">{{ __('admin.roles.add') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    <x-ag.flash />

    @if ($canShowForm)
        <form id="role-form" wire:submit="save" class="ag-card ag-role-form" novalidate>
            <header class="ag-card__header">
                <x-ag.icon-tile name="shield" tone="violet" />
                <h2 class="ag-card__title">{{ $editingId ? __('admin.roles.edit') : __('admin.roles.new') }}</h2>
            </header>
            <div class="ag-card__content ag-role-form__body">
                <div class="ag-field ag-role-form__name">
                    <label class="ag-field__label" for="role-name">{{ __('admin.roles.name') }}</label>
                    <input id="role-name" class="ag-input" type="text" wire:model="name" required autocomplete="off">
                    <p class="ag-field__help">{{ __('admin.roles.name_help') }}</p>
                    @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="ag-field ag-role-form__permissions" role="group" aria-labelledby="role-permissions-heading">
                    <h3 id="role-permissions-heading" class="ag-role-form__permissions-title">{{ __('admin.roles.permissions') }}</h3>
                    @foreach ($permissionGroups as $group)
                        <div
                            class="ag-fieldset ag-role-group"
                            role="group"
                            aria-labelledby="perm-group-title-{{ $group['key'] }}"
                            wire:key="perm-group-{{ $group['key'] }}"
                            x-data="agPermissionGroup"
                            data-permission-group="{{ $group['key'] }}"
                            data-group-model="selectedPermissions"
                            data-group-abilities="{{ json_encode(array_keys($group['permissions'])) }}"
                            data-group-select-label="{{ __('admin.roles.group_select') }}"
                            data-group-clear-label="{{ __('admin.roles.group_clear') }}"
                            data-group-select-aria="{{ __('admin.roles.group_select_aria', ['group' => $group['label']]) }}"
                            data-group-clear-aria="{{ __('admin.roles.group_clear_aria', ['group' => $group['label']]) }}"
                            data-group-count-label="{{ __('admin.roles.group_count') }}"
                        >
                            <div class="ag-role-group__head">
                                <h4 id="perm-group-title-{{ $group['key'] }}" class="ag-role-group__title">{{ $group['label'] }}</h4>
                                <span class="ag-role-group__count" aria-live="polite" x-text="countLabel"></span>
                                <button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" data-group-toggle @click="toggleAll" x-text="toggleLabel" aria-label="{{ __('admin.roles.group_select_aria', ['group' => $group['label']]) }}" :aria-label="toggleAria">{{ __('admin.roles.group_select') }}</button>
                            </div>
                            <div class="ag-role-permissions">
                                @foreach ($group['permissions'] as $ability => $label)
                                    <div class="ag-role-permissions__item" wire:key="perm-{{ $ability }}">
                                        <x-ag.checkbox :id="'perm-'.str_replace('.', '-', $ability)" :label="__($label)" :value="$ability" wire:model="selectedPermissions" />
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    @error('selectedPermissions') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    @error('selectedPermissions.*') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <footer class="ag-card__footer">
                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">
                    {{ $editingId ? __('common.save') : __('admin.roles.add') }}
                </button>
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancel">{{ __('common.cancel') }}</button>
            </footer>
        </form>
    @endif

    <x-ag.table-toolbar filters>
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline ag-field--search">
                <label class="visually-hidden" for="role-search">{{ __('admin.roles.search_label') }}</label>
                <input id="role-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.roles.search_placeholder') }}">
            </div>
        </div>
    </x-ag.table-toolbar>

    @if ($bulkDeleteResult !== null)
        <div class="ag-alert {{ $bulkDeleteResult['skipped'] || $bulkDeleteResult['kept'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.roles.bulk_delete_result', $bulkDeleteResult) }}
        </div>
    @endif

    @if ($roles->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ $roles->total() === 0 ? (trim($search) !== '' ? __('admin.roles.empty_filtered') : __('admin.roles.empty')) : __('admin.roles.empty_page') }}</p>
            @if ($roles->total() > 0)
                <p class="ag-empty__text">{{ __('admin.roles.empty_page_text') }}</p>
                <div class="ag-empty__actions">
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="resetPage">{{ __('admin.roles.first_page') }}</button>
                </div>
            @elseif (trim($search) !== '')
                <div class="ag-empty__actions">
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('search', '')">{{ __('common.clear_search') }}</button>
                </div>
            @endif
        </div>
    @else
        @php
            $canDelete = auth()->user()?->can('roles.delete') ?? false;
            $canUpdate = auth()->user()?->can('roles.update') ?? false;
            $selectableIds = $roles->getCollection()
                ->filter(fn ($role) => $role->name !== 'owner' && in_array($role->id, $manageableRoleIds, true))
                ->pluck('id')->map(static fn ($id) => (string) $id)->values()->all();
            $canBulk = $canDelete && $selectableIds !== [];
            $selectedIds = array_map(static fn ($id) => is_int($id) || is_string($id) ? (string) $id : '', $selectedRoleIds);
            $allSelected = $selectableIds !== [] && array_diff($selectableIds, $selectedIds) === [];
            $toggleLabel = __($allSelected ? 'admin.roles.bulk_deselect_page' : 'admin.roles.bulk_select_page');
        @endphp
        <div
            class="ag-bulk-selection__scope"
            @if ($canBulk)
                x-data="agBulkSelection"
                data-bulk-model="selectedRoleIds"
                data-bulk-visible="{{ json_encode($selectableIds) }}"
                data-bulk-count-label="{{ __('admin.roles.bulk_selected', ['count' => '__COUNT__']) }}"
                data-bulk-select-label="{{ __('admin.roles.bulk_select_page') }}"
                data-bulk-deselect-label="{{ __('admin.roles.bulk_deselect_page') }}"
            @endif
        >
            @if ($canBulk)
                @error('selectedRoleIds') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
                <div class="ag-toolbar ag-catalog-bulk-mobile" role="region" aria-label="{{ __('admin.roles.bulk_selected', ['count' => count($selectedRoleIds)]) }}">
                    <button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button>
                    <span aria-live="polite" x-text="countLabel">{{ __('admin.roles.bulk_selected', ['count' => count($selectedRoleIds)]) }}</span>
                    @include('livewire.admin.roles.partials.bulk-menu', ['menuId' => 'role-bulk-actions-mobile', 'selectedCount' => count($selectedRoleIds)])
                </div>
            @endif
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" aria-label="{{ __('admin.roles.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search,gotoPage,previousPage,nextPage">
                <table class="ag-table ag-table--mobile-cards ag-table--roles">
                    <thead>
                        <tr>
                            @if ($canBulk)
                                <th scope="col" class="ag-table__select-col"><button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button></th>
                            @endif
                            <th scope="col">{{ __('admin.roles.name') }} @if ($canBulk)<span class="ag-bulk-selection__count" aria-live="polite" x-text="countLabel">{{ __('admin.roles.bulk_selected', ['count' => count($selectedRoleIds)]) }}</span>@endif</th>
                            <th scope="col">{{ __('admin.roles.permissions') }}</th>
                            <th scope="col">{{ __('admin.roles.users_count') }}</th>
                            @if ($canUpdate || $canDelete)
                                <th scope="col" class="ag-bulk-selection__header-actions">
                                    @if ($canBulk)
                                        @include('livewire.admin.roles.partials.bulk-menu', ['menuId' => 'role-bulk-actions', 'selectedCount' => count($selectedRoleIds)])
                                    @else
                                        <span class="visually-hidden">{{ __('common.actions') }}</span>
                                    @endif
                                </th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($roles as $role)
                            @php
                                $isOwner = $role->name === 'owner';
                                $manageable = in_array($role->id, $manageableRoleIds, true);
                                $displayName = \Illuminate\Support\Str::headline($role->name);
                                $protectedReason = $isOwner ? __('admin.roles.cannot_delete_owner') : ($role->users_count > 0 ? __('admin.roles.in_use') : null);
                            @endphp
                            <tr wire:key="role-{{ $role->id }}">
                                @if ($canBulk)
                                    <td class="ag-table__select-col">
                                        @if (in_array((string) $role->id, $selectableIds, true))
                                            <x-ag.checkbox id="role-select-{{ $role->id }}" wire:model="selectedRoleIds" value="{{ $role->id }}" aria-label="{{ __('admin.roles.bulk_select_row', ['name' => $displayName]) }}" />
                                        @endif
                                    </td>
                                @endif
                                <td data-label="{{ __('admin.roles.name') }}">
                                    <div class="ag-identity">
                                        <span class="ag-identity__avatar" aria-hidden="true"><x-ag.icon :name="$isOwner ? 'key' : 'shield'" :size="16" /></span>
                                        <div class="ag-identity__text">
                                            <span class="ag-identity__name">{{ $displayName }}</span>@if ($isOwner) <span class="ag-badge ag-badge--muted">{{ __('admin.roles.system') }}</span>@endif
                                            <span class="ag-identity__meta"><code>{{ $role->name }}</code></span>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="{{ __('admin.roles.permissions') }}">
                                    @if ($isOwner)
                                        <span class="ag-badge ag-badge--success" title="{{ __('admin.roles.owner_locked') }}">{{ __('admin.roles.all_permissions') }}</span>
                                    @else
                                        <span class="ag-badge">{{ trans_choice('admin.roles.permission_count', $role->permissions->count(), ['count' => $role->permissions->count()]) }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('admin.roles.users_count') }}">{{ $role->users_count }}</td>
                                @if ($canUpdate || $canDelete)
                                <td class="ag-table__actions {{ $manageable || ($isOwner && $canDelete) ? '' : 'ag-table__actions--unavailable' }}" data-label="{{ __('common.actions') }}">
                                    <x-ag.row-actions>
                                        @if ($manageable && $canUpdate && ! $isOwner)
                                            <button type="button" class="ag-icon-btn" wire:click="edit({{ $role->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $displayName }}">
                                                <x-ag.icon name="pencil" :size="16" />
                                            </button>
                                        @endif
                                        @if ($canDelete && ($manageable || $isOwner))
                                            @if ($protectedReason)
                                                <span class="ag-icon-btn-wrap" title="{{ $protectedReason }}">
                                                    <button type="button" class="ag-icon-btn ag-icon-btn--danger" disabled aria-disabled="true" aria-label="{{ __('common.delete') }}: {{ $displayName }}. {{ $protectedReason }}"><x-ag.icon name="trash" :size="16" /></button>
                                                </span>
                                            @else
                                                <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteRole({{ $role->id }})" wire:confirm="{{ __('admin.roles.delete_confirm') }}" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $displayName }}"><x-ag.icon name="trash" :size="16" /></button>
                                            @endif
                                        @endif
                                    </x-ag.row-actions>
                                </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
    {{ $roles->links() }}
    @include('livewire.admin.partials.confirm-password-modal')
</div>
