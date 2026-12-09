{{-- Customer workspace: profile, contact details and addresses. Part of livewire.admin.customers.show. --}}
<section class="ag-card customer-workspace__card" aria-labelledby="profile-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="user" tone="blue" />
        <h2 id="profile-heading" class="ag-card__title">{{ __('admin.customers.profile_heading') }}</h2>
        <p class="ag-card__description">{{ __('admin.customers.profile_lede') }}</p>
    </header>
    @can('customers.manage')
        @if (! $customer->anonymized_at && $accountManageable)
            <form wire:submit="saveProfile" novalidate>
                <div class="ag-card__content">
                    <div class="customer-workspace__field-grid">
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-name">{{ __('common.name') }}</label>
                            <input id="customer-name" class="ag-input" type="text" wire:model="name" required>
                            @error('name') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-email">{{ __('admin.customers.email') }}</label>
                            <input id="customer-email" class="ag-input" type="email" wire:model="email" required>
                            @error('email') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            <p class="ag-field__help">{{ __('admin.customers.email_change_help') }}</p>
                        </div>
                    </div>
                </div>
                <footer class="ag-card__footer">
                    <button class="ag-btn ag-btn--primary" type="submit" wire:loading.attr="disabled" wire:target="saveProfile">{{ __('admin.customers.save_profile') }}</button>
                </footer>
            </form>
        @elseif ($customer->anonymized_at)
            <div class="ag-card__content">
                <p class="customer-workspace__locked">{{ __('admin.customers.anonymized_locked') }}</p>
            </div>
        @else
            <div class="ag-card__content customer-workspace__stack">
                <dl class="customer-workspace__details">
                    <div><dt>{{ __('common.name') }}</dt><dd>{{ $customer->name }}</dd></div>
                    <div><dt>{{ __('admin.customers.email') }}</dt><dd>{{ $customer->email }}</dd></div>
                </dl>
                <p class="customer-workspace__locked">{{ __('admin.customers.account_protected') }}</p>
            </div>
        @endif
    @else
        <div class="ag-card__content">
            <dl class="customer-workspace__details">
                <div><dt>{{ __('common.name') }}</dt><dd>{{ $customer->name }}</dd></div>
                <div><dt>{{ __('admin.customers.email') }}</dt><dd>{{ $customer->email }}</dd></div>
            </dl>
        </div>
    @endcan
</section>

@if (($propertyDefinitions ?? collect())->isNotEmpty() && ! $customer->anonymized_at)
    <section class="ag-card customer-workspace__card" aria-labelledby="contact-details-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="file-text" tone="cyan" />
            <h2 id="contact-details-heading" class="ag-card__title">{{ __('admin.customers.contact_details_heading') }}</h2>
            <p class="ag-card__description">{{ __('admin.customers.contact_details_lede') }}</p>
        </header>
        @if ($propertyEditable)
            <form wire:submit="saveProperties" novalidate>
                <div class="ag-card__content">
                    <div class="customer-workspace__field-grid customer-workspace__field-grid--properties">
                        @include('partials.custom-property-fields')
                    </div>
                </div>
                <footer class="ag-card__footer">
                    <button class="ag-btn ag-btn--primary" type="submit" wire:loading.attr="disabled" wire:target="saveProperties">{{ __('admin.customers.save_contact_details') }}</button>
                </footer>
            </form>
        @else
            <div class="ag-card__content customer-workspace__stack">
                <div class="customer-workspace__field-grid customer-workspace__field-grid--properties">
                    @include('partials.custom-property-fields', ['propertyEditable' => false])
                </div>
                @can('customers.manage')
                    <p class="customer-workspace__locked">{{ __('admin.customers.contact_protected') }}</p>
                @endcan
            </div>
        @endif
    </section>
@endif

<section class="ag-card customer-workspace__card" aria-labelledby="addresses-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="map-pin" tone="emerald" />
        <h2 id="addresses-heading" class="ag-card__title">{{ __('admin.customers.saved_addresses_heading') }}</h2>
        <p class="ag-card__description">{{ __('admin.customers.saved_addresses_lede') }}</p>
    </header>
    <div class="ag-card__content">
        @if ($addresses->isEmpty())
            <p class="customer-workspace__empty">{{ __('admin.customers.no_addresses') }}</p>
        @else
            <div class="customer-workspace__address-list">
                @foreach ($addresses as $address)
                    <article class="customer-workspace__address" wire:key="customer-address-{{ $address->id }}">
                        <div class="customer-workspace__address-title">
                            <strong>{{ $address->label ?: __('admin.customers.address_label') }}</strong>
                            <div>
                                @if ($address->is_default_billing)
                                    <span class="ag-badge">{{ __('admin.customers.default_billing') }}</span>
                                @endif
                                @if ($address->is_default_shipping)
                                    <span class="ag-badge">{{ __('admin.customers.default_shipping') }}</span>
                                @endif
                            </div>
                        </div>
                        <p>
                            {{ $address->name }}<br>
                            @if ($address->company){{ $address->company }}<br>@endif
                            {{ $address->line1 }}@if ($address->line2), {{ $address->line2 }}@endif<br>
                            {{ $address->postal_code }} {{ $address->city }}@if ($address->region), {{ $address->region }}@endif<br>
                            {{ $address->country }}
                        </p>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
