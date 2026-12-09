{{-- Customer workspace sidebar: security card. Part of livewire.admin.customers.show. --}}
<section class="ag-card customer-workspace__card" aria-labelledby="security-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="shield" tone="blue" />
        <h2 id="security-heading" class="ag-card__title">{{ __('admin.customers.security_heading') }}</h2>
    </header>
    @if ($user)
        <div class="ag-card__content">
            <dl class="customer-workspace__status-list">
                <div>
                    <dt>{{ __('admin.customers.email_verification_status') }}</dt>
                    <dd><span class="ag-badge {{ $user->hasVerifiedEmail() ? 'ag-badge--success' : 'ag-badge--warning' }}">{{ $user->hasVerifiedEmail() ? __('admin.customers.email_verified') : __('admin.customers.email_unverified') }}</span></dd>
                </div>
                <div>
                    <dt>{{ __('admin.customers.two_factor_status') }}</dt>
                    <dd><span class="ag-badge {{ $user->hasTwoFactorEnabled() ? 'ag-badge--success' : '' }}">{{ $user->hasTwoFactorEnabled() ? __('admin.customers.two_factor_on') : __('admin.customers.two_factor_off') }}</span></dd>
                </div>
            </dl>
            @if ($accountManageable && auth()->user()?->can('customers.manage'))
                <div class="customer-workspace__security-actions">
                    @if ($user->hasVerifiedEmail())
                        <button class="ag-btn ag-btn--secondary ag-btn--sm" type="button" wire:click="markEmailUnverified" wire:confirm="{{ __('admin.customers.mark_email_unverified_confirm') }}">{{ __('admin.customers.mark_email_unverified') }}</button>
                    @else
                        <button class="ag-btn ag-btn--secondary ag-btn--sm" type="button" wire:click="markEmailVerified" wire:confirm="{{ __('admin.customers.mark_email_verified_confirm') }}">{{ __('admin.customers.mark_email_verified') }}</button>
                    @endif
                </div>
            @endif
        </div>
        @if ($accountManageable && auth()->user()?->can('customers.manage'))
            @if ($user->hasTwoFactorEnabled())
                <div class="ag-card__content customer-workspace__subsection">
                    <div class="customer-workspace__security-warning">
                        <strong>{{ __('admin.customers.two_factor_enabled_warning_title') }}</strong>
                        <p>{{ __('admin.customers.two_factor_enabled_warning') }}</p>
                        <button class="ag-btn ag-btn--danger-outline" type="button" wire:click="disableTwoFactor" wire:confirm="{{ __('admin.customers.disable_two_factor_confirm') }}" wire:loading.attr="disabled">
                            {{ __('admin.customers.disable_two_factor') }}
                        </button>
                    </div>
                </div>
            @else
                <form wire:submit="changePassword" novalidate>
                    <div class="ag-card__content customer-workspace__subsection customer-workspace__stack">
                        <div class="customer-workspace__subsection-header">
                            <h3>{{ __('admin.customers.password_heading') }}</h3>
                            <p>{{ __('admin.customers.password_lede') }}</p>
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-password">{{ __('admin.customers.new_password') }}</label>
                            <input id="customer-password" class="ag-input" type="password" wire:model="password" autocomplete="new-password" required aria-describedby="customer-password-requirements">
                            @error('password') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            <x-ag.password-checklist for="customer-password" />
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="customer-password-confirmation">{{ __('admin.customers.confirm_password') }}</label>
                            <input id="customer-password-confirmation" class="ag-input" type="password" wire:model="password_confirmation" autocomplete="new-password" required>
                        </div>
                    </div>
                    <footer class="ag-card__footer">
                        <button class="ag-btn ag-btn--secondary" type="submit" wire:loading.attr="disabled" wire:target="changePassword">{{ __('admin.customers.set_password') }}</button>
                    </footer>
                </form>
            @endif
        @endif
    @else
        <div class="ag-card__content">
            <p class="customer-workspace__empty">{{ __('admin.customers.password_no_user') }}</p>
        </div>
    @endif
</section>
