<div class="admin-page admin-page--taxes ag-list-page">
    <x-ag.page-header :heading="__('admin.taxes.title')" :lede="__('admin.taxes.lede')">
        <x-slot:actions>
            @can('taxes.manage')
                @if ($showForm && $editingId === null)
                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancel" aria-expanded="true" aria-controls="tax-rate-form">{{ __('common.cancel') }}</button>
                @else
                    <button type="button" class="ag-btn ag-btn--primary" wire:click="create" aria-expanded="false" aria-controls="tax-rate-form">{{ __('admin.taxes.add_override') }}</button>
                @endif
            @endcan
        </x-slot:actions>
    </x-ag.page-header>

    <x-ag.flash />

    <section class="ag-card ag-tax-settings" aria-labelledby="tax-settings-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="percent" tone="blue" />
            <h2 id="tax-settings-heading" class="ag-card__title">{{ __('admin.taxes.settings_title') }}</h2>
        </header>
        <div class="ag-card__content ag-tax-settings__grid">
            @can('taxes.manage')
                <div class="ag-tax-settings__field">
                    <x-ag.switch id="tax-enabled" wire:model.live="tax_enabled" :label="__('admin.settings.fields.tax_enabled')" />
                    <p class="ag-field__help">{{ __('admin.settings.field_help.tax_enabled') }}</p>
                </div>
                <div class="ag-tax-settings__field">
                    <x-ag.switch id="automatic-tax-rates" wire:model.live="automatic_tax_rates" :label="__('admin.settings.fields.automatic_tax_rates')" :disabled="! $tax_enabled" />
                    <p class="ag-field__help">
                        {{ __('admin.settings.field_help.automatic_tax_rates') }}
                        @if ($automatic_tax_rates && $tax_enabled)
                            <span class="ag-muted">{{ $automaticSourceLabel }} ({{ $automaticVersion }})</span>
                        @endif
                    </p>
                </div>
            @else
                <dl class="ag-tax-settings__facts">
                    <div><dt>{{ __('admin.settings.fields.tax_enabled') }}</dt><dd>{{ $tax_enabled ? __('common.yes') : __('common.no') }}</dd></div>
                    <div><dt>{{ __('admin.settings.fields.automatic_tax_rates') }}</dt><dd>{{ $automatic_tax_rates ? __('common.yes') : __('common.no') }}</dd></div>
                </dl>
            @endcan
        </div>
    </section>

    @if ($showForm && auth()->user()?->can('taxes.manage'))
        <form id="tax-rate-form" wire:submit="save" class="ag-card ag-settings-form" novalidate>
            <header class="ag-card__header">
                <x-ag.icon-tile name="globe" tone="cyan" />
                <h2 class="ag-card__title">{{ $editingId ? __('admin.taxes.edit') : __('admin.taxes.new') }}</h2>
            </header>
            <div class="ag-card__content">
                <div class="ag-grid ag-grid--2">
                    <div class="ag-field">
                        <label class="ag-field__label" for="tax-name">{{ __('common.name') }}</label>
                        <input id="tax-name" class="ag-input" wire:model="name" required>
                        @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="tax-rate">{{ __('admin.taxes.rate_bps') }}</label>
                        <input id="tax-rate" class="ag-input" type="number" min="0" wire:model.number="rate_bps" required @disabled($is_disabled)>
                        <p class="ag-field__help">{{ __('admin.taxes.rate_help') }}</p>
                        @error('rate_bps') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="tax-country">{{ __('admin.taxes.country') }}</label>
                        <input id="tax-country" class="ag-input" maxlength="2" wire:model.live="country">
                        <p class="ag-field__help">{{ __('admin.taxes.country_help') }}</p>
                        @error('country') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="ag-field">
                        <label class="ag-field__label" for="tax-region">{{ __('admin.taxes.region') }}</label>
                        <input id="tax-region" class="ag-input" wire:model="region">
                        @error('region') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="ag-settings-form__row">
                    <x-ag.switch id="tax-shipping" wire:model="applies_to_shipping" :label="__('admin.taxes.applies_to_shipping')" />
                    <x-ag.switch id="tax-disabled" wire:model.live="is_disabled" :label="__('admin.taxes.disable_for_country')" />
                    <x-ag.switch id="tax-active" wire:model="is_active" :label="__('common.active')" />
                </div>
            </div>
            <footer class="ag-card__footer">
                <button class="ag-btn ag-btn--primary" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</button>
                <button class="ag-btn ag-btn--secondary" type="button" wire:click="cancel">{{ __('common.cancel') }}</button>
            </footer>
        </form>
    @endif

    <section class="ag-list-section" aria-labelledby="tax-list-heading">
        <header class="ag-list-section__header">
            <div class="ag-list-section__text">
                <h2 id="tax-list-heading" class="ag-list-section__title">{{ __('admin.taxes.list_title') }}</h2>
                @if ($rates->isNotEmpty())
                    <p class="ag-list-section__description">{{ __('admin.taxes.list_help') }}</p>
                @endif
            </div>
        </header>

        @if ($rates->isNotEmpty() || $filter !== '')
            <x-ag.table-toolbar filters>
                <div class="ag-toolbar__filters">
                    <div class="ag-field ag-field--inline ag-field--search">
                        <label class="visually-hidden" for="tax-filter">{{ __('admin.taxes.filter') }}</label>
                        <input id="tax-filter" type="search" class="ag-input ag-input--search" wire:model.live.debounce.300ms="filter" placeholder="{{ __('admin.taxes.filter_placeholder') }}">
                    </div>
                </div>
            </x-ag.table-toolbar>
        @endif

        @if ($rates->isEmpty())
            <div class="ag-empty" role="status">
                <p class="ag-empty__title">{{ $filter !== '' ? __('admin.taxes.filter_empty') : __('admin.taxes.empty') }}</p>
                @if ($filter === '')
                    <p class="ag-empty__text">
                        @if (! $tax_enabled)
                            {{ __('admin.taxes.empty_tax_disabled') }}
                        @elseif (! $automatic_tax_rates)
                            {{ __('admin.taxes.empty_manual') }}
                        @else
                            {{ __('admin.taxes.empty_text') }}
                        @endif
                    </p>
                @else
                    <div class="ag-empty__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('filter', '')">{{ __('common.clear_search') }}</button>
                    </div>
                @endif
            </div>
        @else
            <div class="ag-table-wrap ag-table-wrap--mobile-cards" role="region" aria-labelledby="tax-list-heading" tabindex="0" wire:loading.class="is-loading" wire:target="filter">
                <table class="ag-table ag-table--mobile-cards ag-table--taxes">
                    <thead><tr>
                        <th scope="col">{{ __('admin.taxes.country') }}</th>
                        <th scope="col">{{ __('common.name') }}</th>
                        <th scope="col">{{ __('admin.taxes.rate') }}</th>
                        <th scope="col">{{ __('admin.taxes.source') }}</th>
                        <th scope="col">{{ __('admin.taxes.shipping') }}</th>
                        <th scope="col">{{ __('common.status') }}</th>
                        @can('taxes.manage')
                            <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                        @endcan
                    </tr></thead>
                    <tbody>
                        @foreach ($rates as $rate)
                            <tr wire:key="tax-rate-{{ $rate->id }}">
                                <td data-label="{{ __('admin.taxes.country') }}"><span class="ag-table__name">{{ $rate->country ?: __('admin.taxes.fallback_badge') }}</span></td>
                                <td data-label="{{ __('common.name') }}">{{ $rate->name }}</td>
                                <td data-label="{{ __('admin.taxes.rate') }}">
                                    @if ($rate->is_disabled)
                                        {{ __('admin.taxes.no_tax') }}
                                    @else
                                        {{ rtrim(rtrim(number_format($rate->rate_bps / 100, 2), '0'), '.') }}%
                                    @endif
                                </td>
                                <td data-label="{{ __('admin.taxes.source') }}">
                                    <span class="ag-badge">
                                        @if ($rate->is_disabled)
                                            {{ __('admin.taxes.sources.disabled') }}
                                        @elseif ($rate->country === null)
                                            {{ __('admin.taxes.sources.fallback') }}
                                        @else
                                            {{ __('admin.taxes.sources.override') }}
                                        @endif
                                    </span>
                                </td>
                                <td data-label="{{ __('admin.taxes.shipping') }}">{{ $rate->applies_to_shipping ? __('common.yes') : __('common.no') }}</td>
                                <td data-label="{{ __('common.status') }}"><span class="ag-badge {{ $rate->is_active ? 'ag-badge--success' : 'ag-badge--muted' }}">{{ $rate->is_active ? __('common.active') : __('common.inactive') }}</span></td>
                                @can('taxes.manage')
                                    <td class="ag-table__actions" data-label="{{ __('common.actions') }}">
                                        <x-ag.row-actions>
                                            <button class="ag-icon-btn" type="button" wire:click="edit({{ $rate->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $rate->name }}"><x-ag.icon name="pencil" :size="16" /></button>
                                            <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteRate({{ $rate->id }})" wire:confirm="{{ __('admin.taxes.delete_confirm') }}" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $rate->name }}"><x-ag.icon name="trash" :size="16" /></button>
                                        </x-ag.row-actions>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
