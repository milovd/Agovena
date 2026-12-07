{{-- Invoice page: the administrative details printed on the invoice, corrected in place. Part of livewire.admin.invoices.show. --}}
@php
    $billingFields = [
        'billingName' => ['id' => 'billing-name', 'label' => __('admin.invoices.edit.billing_name'), 'type' => 'text', 'autocomplete' => 'billing name'],
        'billingCompany' => ['id' => 'billing-company', 'label' => __('admin.orders.edit.company'), 'type' => 'text', 'autocomplete' => 'billing organization'],
        'billingLine1' => ['id' => 'billing-line1', 'label' => __('admin.orders.edit.address'), 'type' => 'text', 'autocomplete' => 'billing address-line1'],
        'billingLine2' => ['id' => 'billing-line2', 'label' => __('admin.orders.edit.address_line2'), 'type' => 'text', 'autocomplete' => 'billing address-line2'],
        'billingPostalCode' => ['id' => 'billing-postal-code', 'label' => __('admin.orders.edit.postal_code'), 'type' => 'text', 'autocomplete' => 'billing postal-code'],
        'billingCity' => ['id' => 'billing-city', 'label' => __('admin.orders.edit.city'), 'type' => 'text', 'autocomplete' => 'billing address-level2'],
        'billingRegion' => ['id' => 'billing-region', 'label' => __('admin.orders.edit.region'), 'type' => 'text', 'autocomplete' => 'billing address-level1'],
        'billingCountry' => ['id' => 'billing-country', 'label' => __('admin.orders.edit.country_code'), 'type' => 'text', 'autocomplete' => 'billing country'],
        'billingPhone' => ['id' => 'billing-phone', 'label' => __('admin.orders.edit.phone'), 'type' => 'tel', 'autocomplete' => 'billing tel'],
    ];
@endphp
<section class="ag-card admin-invoice__customer" aria-labelledby="invoice-customer-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="user" tone="indigo" />
        <h2 id="invoice-customer-heading" class="ag-card__title">{{ __('admin.invoices.edit.contact_heading') }}</h2>
    </header>
    <div class="ag-card__content">
        <div class="ag-grid ag-grid--2">
            <div class="ag-field">
                <label class="ag-field__label" for="invoice-customer-name">{{ __('common.name') }}</label>
                <input id="invoice-customer-name" class="ag-input" type="text" wire:model="customerName" autocomplete="name" required @disabled(! $canUpdate)>
                @error('customerName') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="ag-field">
                <label class="ag-field__label" for="invoice-customer-email">{{ __('common.email') }}</label>
                <input id="invoice-customer-email" class="ag-input" type="email" wire:model="customerEmail" autocomplete="email" required @disabled(! $canUpdate)>
                @error('customerEmail') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
            </div>
        </div>

        <fieldset class="admin-invoice__fieldset">
            <legend class="admin-invoice__legend">{{ __('admin.invoices.edit.billing_heading') }}</legend>
            <div class="ag-grid ag-grid--2">
                @foreach ($billingFields as $property => $field)
                    <div class="ag-field">
                        <label class="ag-field__label" for="invoice-{{ $field['id'] }}">{{ $field['label'] }}</label>
                        <input id="invoice-{{ $field['id'] }}" class="ag-input" type="{{ $field['type'] }}" wire:model="{{ $property }}" autocomplete="{{ $field['autocomplete'] }}" @if ($property === 'billingCountry') maxlength="2" @endif @disabled(! $canUpdate)>
                        @error($property) <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </fieldset>
    </div>
</section>

<section class="ag-card admin-invoice__seller" aria-labelledby="invoice-seller-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="store" tone="violet" />
        <h2 id="invoice-seller-heading" class="ag-card__title">{{ __('admin.invoices.edit.merchant_heading') }}</h2>
    </header>
    <div class="ag-card__content">
        <div class="ag-grid ag-grid--2">
            <div class="ag-field">
                <label class="ag-field__label" for="invoice-merchant-name">{{ __('admin.invoices.edit.merchant_name') }}</label>
                <input id="invoice-merchant-name" class="ag-input" type="text" wire:model="merchantName" autocomplete="organization" @disabled(! $canUpdate)>
                @error('merchantName') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="ag-field">
                <label class="ag-field__label" for="invoice-due-at">{{ __('admin.invoices.edit.due_at') }}</label>
                <x-ag.date-input id="invoice-due-at" class="ag-input" type="date" wire:model="dueAt" :disabled="! $canUpdate" />
                @error('dueAt') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="ag-field ag-field--full">
                <label class="ag-field__label" for="invoice-merchant-address">{{ __('admin.invoices.edit.merchant_address') }}</label>
                <textarea id="invoice-merchant-address" class="ag-input" rows="3" wire:model="merchantAddress" autocomplete="street-address" @disabled(! $canUpdate)></textarea>
                @error('merchantAddress') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
            </div>
        </div>
    </div>
</section>
