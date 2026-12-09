<div class="admin-page ag-list-page admin-page--customers">
    <x-ag.page-header :heading="__('admin.customers.title')" :lede="__('admin.customers.lede')">
        <x-slot:actions>
            @can('users.create')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="createUser">{{ __('admin.customers.add_user') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    <x-ag.flash />

    @include('livewire.admin.customers.partials.tabs', ['activeTab' => 'customers'])

    @if ($showUserForm)
        <section class="ag-section ag-form ag-form--constrained ag-customer-form" aria-labelledby="customer-account-heading">
            <header class="ag-section__header ag-customer-form__heading">
                <x-ag.icon-tile name="users" tone="blue" />
                <h2 id="customer-account-heading" class="ag-section__title">{{ __('admin.customers.new_user') }}</h2>
            </header>
            <form wire:submit="saveUser" novalidate>
                <div class="ag-section__body">
                    <div class="ag-grid ag-grid--2">
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-user-name">{{ __('common.name') }}</label>
                            <input id="customer-user-name" class="ag-input" type="text" wire:model="userName" required autocomplete="name">
                            @error('userName') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-user-email">{{ __('common.email') }}</label>
                            <input id="customer-user-email" class="ag-input" type="email" wire:model="userEmail" required autocomplete="username">
                            @error('userEmail') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-user-password">{{ __('common.password') }}</label>
                            <input id="customer-user-password" class="ag-input" type="password" wire:model="userPassword" required autocomplete="new-password" aria-describedby="customer-user-password-requirements">
                            @error('userPassword') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            <x-ag.password-checklist for="customer-user-password" />
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-user-role">{{ __('admin.customers.roles') }}</label>
                            <select id="customer-user-role" class="ag-select" wire:model="userRole" required>
                                <option value="" disabled>{{ __('admin.customers.choose_role') }}</option>
                                @foreach ($roles as $roleOption)
                                    <option value="{{ $roleOption->name }}">{{ $roleOption->name }}</option>
                                @endforeach
                            </select>
                            <p class="ag-field__help">{{ __('admin.customers.role_help') }}</p>
                            @error('userRole') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="ag-form__actions">
                        <button type="submit" class="ag-btn ag-btn--primary">{{ __('admin.customers.add_user') }}</button>
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelUser">{{ __('common.cancel') }}</button>
                    </div>
                </div>
            </form>
        </section>
    @endif

    <div class="ag-toolbar ag-toolbar--filters">
        <div class="ag-toolbar__filters">
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="customer-search">{{ __('common.search') }}</label>
                <input
                    id="customer-search"
                    class="ag-input ag-input--search"
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('admin.customers.search_placeholder') }}"
                >
            </div>
            <div class="ag-field ag-field--inline">
                <label class="visually-hidden" for="customer-status">{{ __('common.status') }}</label>
                <select id="customer-status" class="ag-select" wire:model.live="status">
                    <option value="">{{ __('admin.customers.status_all') }}</option>
                    <option value="active">{{ __('admin.customers.status_active') }}</option>
                    <option value="deletion">{{ __('admin.customers.deletion_requested_badge') }}</option>
                    <option value="anonymized">{{ __('admin.customers.anonymized_badge') }}</option>
                </select>
            </div>
        </div>
    </div>

    @if ($bulkDeleteResult !== null)
        <div class="ag-alert {{ $bulkDeleteResult['failed'] || $bulkDeleteResult['skipped'] ? 'ag-alert--danger' : 'ag-alert--success' }}" role="status" aria-live="polite" tabindex="-1">
            {{ __('admin.customers.bulk_delete_result', $bulkDeleteResult) }}
        </div>
    @endif

    @if ($customers->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ $search || $status ? __('admin.customers.empty_filtered_title') : __('admin.customers.empty_title') }}</p>
            <p class="ag-empty__text">{{ $search || $status ? __('admin.customers.empty_filtered_text') : __('admin.customers.empty_text') }}</p>
            @if ($search || $status)
                <div class="ag-empty__actions">
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="clearFilters">{{ __('common.clear_filter') }}</button>
                </div>
            @endif
        </div>
    @else
        @php
            $canBulk = auth()->user()?->can('customers.manage') ?? false;
            $visibleIds = $customers->getCollection()->pluck('id')->map(static fn ($id) => (string) $id)->all();
            $selectedIds = array_map(static fn ($id) => is_int($id) || is_string($id) ? (string) $id : '', $selectedCustomerIds);
            $allSelected = $visibleIds !== [] && array_diff($visibleIds, $selectedIds) === [];
            $toggleLabel = __($allSelected ? 'admin.customers.bulk_deselect_page' : 'admin.customers.bulk_select_page');
        @endphp
        <div
            class="ag-bulk-selection__scope"
            @if ($canBulk)
                x-data="agBulkSelection"
                data-bulk-model="selectedCustomerIds"
                data-bulk-visible="{{ json_encode($visibleIds) }}"
                data-bulk-count-label="{{ __('admin.customers.bulk_selected', ['count' => '__COUNT__']) }}"
                data-bulk-select-label="{{ __('admin.customers.bulk_select_page') }}"
                data-bulk-deselect-label="{{ __('admin.customers.bulk_deselect_page') }}"
            @endif
        >
        @if ($canBulk)
            @error('selectedCustomerIds') <div class="ag-alert ag-alert--danger" role="alert">{{ $message }}</div> @enderror
            <div class="ag-toolbar ag-catalog-bulk-mobile" role="region" aria-label="{{ __('admin.customers.bulk_selected', ['count' => count($selectedCustomerIds)]) }}">
                <button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button>
                <span aria-live="polite" x-text="countLabel">{{ __('admin.customers.bulk_selected', ['count' => count($selectedCustomerIds)]) }}</span>
                @include('livewire.admin.customers.partials.bulk-menu', ['menuId' => 'customer-bulk-actions-mobile', 'selectedCount' => count($selectedCustomerIds)])
            </div>
        @endif
        <div class="ag-table-wrap ag-customer-table-wrap" role="region" aria-label="{{ __('admin.customers.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="search,status,gotoPage,previousPage,nextPage">
            <table class="ag-table ag-table--customers">
                <thead>
                    <tr>
                        @if ($canBulk)
                            <th scope="col" class="ag-table__select-col"><button type="button" class="ag-bulk-selection__select" role="checkbox" aria-checked="{{ $allSelected ? 'true' : 'false' }}" @click="toggleAll" :aria-checked="ariaChecked" title="{{ $toggleLabel }}" :title="toggleLabel" aria-label="{{ $toggleLabel }}" :aria-label="toggleLabel"><x-ag.icon name="check" :size="13" /></button></th>
                        @endif
                        <th scope="col">{{ __('admin.customers.customer_column') }} @if ($canBulk)<span class="ag-bulk-selection__count" aria-live="polite" x-text="countLabel">{{ __('admin.customers.bulk_selected', ['count' => count($selectedCustomerIds)]) }}</span>@endif</th>
                        <th scope="col">{{ __('admin.orders.title') }}</th>
                        <th scope="col">{{ __('admin.customers.spent_column') }}</th>
                        <th scope="col">{{ __('admin.customers.credit_heading') }}</th>
                        <th scope="col">{{ __('admin.customers.roles') }}</th>
                        <th scope="col">{{ __('common.status') }}</th>
                        <th scope="col">{{ __('common.created') }}</th>
                        <th scope="col" class="ag-bulk-selection__header-actions">
                            @if ($canBulk)
                                @include('livewire.admin.customers.partials.bulk-menu', ['menuId' => 'customer-bulk-actions', 'selectedCount' => count($selectedCustomerIds)])
                            @else
                                <span class="visually-hidden">{{ __('common.actions') }}</span>
                            @endif
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($customers as $customer)
                        @php
                            $initials = collect(preg_split('/\s+/', trim((string) $customer->name)) ?: [])
                                ->filter()
                                ->take(2)
                                ->map(fn (string $part): string => mb_substr($part, 0, 1))
                                ->implode('');
                            if ($initials === '') {
                                $initials = 'C';
                            }
                            $creditCurrency = (string) ($customer->creditAccount?->currency ?? 'EUR');
                            $creditBalance = (int) ($customer->creditAccount?->balance_minor ?? 0);
                        @endphp
                        <tr wire:key="customer-row-{{ $customer->id }}" @class(['ag-customer-row--selectable' => $canBulk])>
                            @if ($canBulk)
                                <td class="ag-table__select-col ag-customer-cell--select"><x-ag.checkbox id="customer-select-{{ $customer->id }}" wire:model="selectedCustomerIds" value="{{ $customer->id }}" aria-label="{{ __('admin.customers.bulk_select_row', ['name' => $customer->name]) }}" /></td>
                            @endif
                            <td class="ag-customer-cell ag-customer-cell--identity">
                                <div class="ag-identity">
                                    <span class="ag-identity__avatar" aria-hidden="true">{{ $initials }}</span>
                                    <div class="ag-identity__text">
                                        <span class="ag-identity__name">
                                            <a href="{{ route('admin.customers.show', $customer) }}">{{ $customer->name }}</a>
                                        </span>
                                        <span class="ag-identity__meta">{{ $customer->email }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="ag-customer-cell ag-customer-cell--metric" data-label="{{ __('admin.orders.title') }}">{{ number_format((int) $customer->orders_count) }}</td>
                            <td class="ag-customer-cell ag-customer-cell--metric" data-label="{{ __('admin.customers.spent_column') }}">{{ \App\Support\MoneyFormatter::format((int) ($customer->paid_orders_total ?? 0), $creditCurrency) }}</td>
                            <td class="ag-customer-cell ag-customer-cell--metric" data-label="{{ __('admin.customers.credit_heading') }}">{{ \App\Support\MoneyFormatter::format($creditBalance, $creditCurrency) }}</td>
                            <td class="ag-customer-cell ag-customer-cell--detail" data-label="{{ __('admin.customers.roles') }}">
                                @forelse (($customer->user?->roles ?? collect()) as $role)
                                    <span class="ag-badge">{{ $role->name }}</span>
                                @empty
                                    <span class="ag-muted">{{ __('admin.customers.no_roles') }}</span>
                                @endforelse
                            </td>
                            <td class="ag-customer-cell ag-customer-cell--detail" data-label="{{ __('common.status') }}">
                                @if ($customer->anonymized_at)
                                    <span class="ag-badge">{{ __('admin.customers.anonymized_badge') }}</span>
                                @elseif ($customer->deletion_requested_at)
                                    <span class="ag-badge ag-badge--warning">{{ __('admin.customers.deletion_requested_badge') }}</span>
                                @else
                                    <span class="ag-badge ag-badge--success">{{ __('admin.customers.status_active') }}</span>
                                @endif
                            </td>
                            <td class="ag-customer-cell ag-customer-cell--detail" data-label="{{ __('common.created') }}">
                                <span class="ag-muted" title="{{ $customer->created_at?->toDateTimeString() }}">
                                    {{ $customer->created_at?->toFormattedDateString() }}
                                </span>
                            </td>
                            <td class="ag-table__actions">
                                <x-ag.row-actions>
                                    @can('customers.view')
                                        <a
                                            class="ag-icon-btn"
                                            href="{{ route('admin.customers.show', ['customer' => $customer, 'panel' => 'profile']) }}"
                                            title="{{ auth()->user()->can('customers.manage') ? __('common.edit') : __('common.view') }}"
                                            aria-label="{{ auth()->user()->can('customers.manage') ? __('admin.customers.edit_aria', ['name' => $customer->name]) : __('common.view').': '.$customer->name }}"
                                        ><x-ag.icon :name="auth()->user()->can('customers.manage') ? 'pencil' : 'eye'" :size="16" /></a>
                                    @endcan
                                    @can('customers.manage')
                                        @if (! $customer->anonymized_at && ! in_array($customer->id, $protectedCustomerIds, true))
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteCustomer({{ $customer->id }})" wire:confirm="{{ __('admin.customers.delete_confirm') }}" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $customer->name }}"><x-ag.icon name="trash" :size="16" /></button>
                                        @endif
                                    @endcan
                                </x-ag.row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </div>
        {{ $customers->links() }}
    @endif

    @include('livewire.admin.partials.confirm-password-modal')
</div>
