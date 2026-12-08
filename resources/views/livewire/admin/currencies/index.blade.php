<div class="admin-page admin-page--currencies ag-list-page">
    <x-ag.page-header :heading="__('admin.currencies.title')" :lede="__('admin.currencies.lede')">
        <x-slot:actions>
            @can('currencies.update')
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="syncRates" wire:loading.attr="disabled">
                    {{ __('admin.currencies.sync_rates') }}
                </button>
            @endcan
            @can('currencies.create')
                <button type="button" class="ag-btn ag-btn--primary" wire:click="toggleForm" aria-expanded="{{ $showForm ? 'true' : 'false' }}" aria-controls="currency-form">{{ __('admin.currencies.add') }}</button>
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    @if (session('error'))
        <p class="ag-alert ag-alert--danger" role="alert">{{ session('error') }}</p>
    @endif

    @if ($showForm && ($editingId === null ? auth()->user()?->can('currencies.create') : auth()->user()?->can('currencies.update')))
        <form id="currency-form" wire:submit="save" class="ag-card ag-settings-form" novalidate>
            <header class="ag-card__header">
                <x-ag.icon-tile name="coins" tone="blue" />
                <h2 class="ag-card__title">{{ $editingId ? __('admin.currencies.edit') : __('admin.currencies.new') }}</h2>
            </header>
            <div class="ag-card__content">
                <div class="ag-grid ag-grid--2">
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-code">{{ __('admin.currencies.code') }}</label>
                        <input id="currency-code" class="ag-input" type="text" maxlength="3" wire:model="code" required @disabled($editingId !== null)>
                        <p class="ag-field__help">{{ __('admin.currencies.code_hint') }}</p>
                        @error('code') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-name">{{ __('admin.currencies.display_name') }}</label>
                        <input id="currency-name" class="ag-input" type="text" wire:model="name" required>
                        @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-prefix">{{ __('admin.currencies.prefix') }}</label>
                        <input id="currency-prefix" class="ag-input" type="text" wire:model="prefix" autocomplete="off">
                        <p class="ag-field__help">{{ __('admin.currencies.prefix_hint') }}</p>
                        @error('prefix') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-suffix">{{ __('admin.currencies.suffix') }}</label>
                        <input id="currency-suffix" class="ag-input" type="text" wire:model="suffix" autocomplete="off">
                        <p class="ag-field__help">{{ __('admin.currencies.suffix_hint') }}</p>
                        @error('suffix') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-precision">{{ __('admin.currencies.precision') }}</label>
                        <input id="currency-precision" class="ag-input" type="number" min="0" max="6" wire:model.number="precision" required>
                        <p class="ag-field__help">{{ __('admin.currencies.precision_hint') }}</p>
                        @error('precision') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="currency-exchange-rate">{{ __('admin.currencies.exchange_rate') }}</label>
                        <input id="currency-exchange-rate" class="ag-input" type="text" inputmode="decimal" wire:model="exchange_rate" required @disabled(strtoupper($code) === strtoupper($baseCurrency))>
                        <p class="ag-field__help">{{ __('admin.currencies.exchange_rate_hint', ['base' => $baseCurrency]) }}</p>
                        @error('exchange_rate') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
                @php
                    $previewCurrency = new \App\Models\Currency([
                        'prefix' => $prefix,
                        'suffix' => $suffix,
                        'precision' => (int) $precision,
                    ]);
                @endphp
                <div class="ag-settings-form__row">
                    <x-ag.switch id="currency-active" wire:model="is_active" :label="__('common.active')" />
                    <p class="ag-muted" aria-live="polite">{{ __('admin.currencies.preview_label') }} <strong>{{ $previewCurrency->previewSample() }}</strong></p>
                </div>
            </div>
            <footer class="ag-card__footer">
                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</button>
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancel">{{ __('common.cancel') }}</button>
            </footer>
        </form>
    @endif

    @if ($currencies->total() === 0)
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('admin.currencies.empty') }}</p>
            <p class="ag-empty__text">{{ auth()->user()?->can('currencies.create') ? __('admin.currencies.empty_text') : __('admin.currencies.empty_viewer_text') }}</p>
        </div>
    @elseif ($currencies->isEmpty())
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('admin.currencies.empty_page') }}</p>
            <p class="ag-empty__text">{{ __('admin.currencies.empty_page_text') }}</p>
            <div class="ag-empty__actions">
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="resetPage">{{ __('admin.currencies.first_page') }}</button>
            </div>
        </div>
    @else
    <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" aria-label="{{ __('admin.currencies.title') }}" tabindex="0" wire:loading.class="is-loading" wire:target="gotoPage,previousPage,nextPage">
        <table class="ag-table ag-table--mobile-cards ag-table--currencies">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.currencies.code') }}</th>
                    <th scope="col">{{ __('common.name') }}</th>
                    <th scope="col">{{ __('admin.currencies.exchange_rate_column') }}</th>
                    <th scope="col">{{ __('common.preview') }}</th>
                    <th scope="col">{{ __('common.status') }}</th>
                    @if (auth()->user()?->can('currencies.update') || $canSetBase)
                        <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($currencies as $currency)
                    @php
                        $rate = rtrim(rtrim(bcadd((string) ($currency->exchange_rate ?? '1'), '0', 8), '0'), '.');
                    @endphp
                    <tr wire:key="currency-{{ $currency->id }}">
                        <td data-label="{{ __('admin.currencies.code') }}">
                            <span class="ag-currency-identity">
                                <span class="ag-table__name">{{ $currency->code }}</span>
                                @if ($currency->code === $baseCurrency)
                                    <span class="ag-badge ag-badge--info">{{ __('admin.currencies.base_badge') }}</span>
                                @endif
                            </span>
                        </td>
                        <td data-label="{{ __('common.name') }}">{{ $currency->name }}</td>
                        <td data-label="{{ __('admin.currencies.exchange_rate_column') }}" class="ag-table__numeric">{{ $rate === '' ? '0' : $rate }}</td>
                        <td data-label="{{ __('common.preview') }}">{{ $currency->previewSample() }}</td>
                        <td data-label="{{ __('common.status') }}"><x-ag.badge :variant="$currency->is_active ? 'success' : 'muted'">{{ $currency->is_active ? __('common.active') : __('common.inactive') }}</x-ag.badge></td>
                        @if (auth()->user()?->can('currencies.update') || $canSetBase)
                            <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                <x-ag.row-actions>
                                    @can('currencies.update')
                                        <button type="button" class="ag-icon-btn" wire:click="edit({{ $currency->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $currency->code }}"><x-ag.icon name="pencil" :size="16" /></button>
                                    @endcan
                                    @if ($canSetBase && $currency->is_active && $currency->code !== $baseCurrency)
                                        <button type="button" class="ag-icon-btn" wire:click="setAsBase({{ $currency->id }})" wire:confirm="{{ __('admin.currencies.set_base_confirm', ['code' => $currency->code]) }}" title="{{ __('admin.currencies.set_base') }}: {{ $currency->code }}" aria-label="{{ __('admin.currencies.set_base') }}: {{ $currency->code }}"><x-ag.icon name="star" :size="16" /></button>
                                    @endif
                                </x-ag.row-actions>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    @if ($canSetBase && $currencies->contains(fn ($row): bool => $row->is_active && $row->code !== $baseCurrency))
        <p class="ag-muted ag-currency-note">{{ __('admin.currencies.set_base_hint') }}</p>
    @endif
    <div class="ag-pagination">{{ $currencies->links() }}</div>

    @include('livewire.admin.partials.confirm-password-modal')
</div>
