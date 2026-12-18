@php
    $passwordError = $errors->first('password');
    $describedBy = trim('customer-password-requirements '.($passwordError !== '' ? 'customer-password-error' : ''));
@endphp
<div class="store-auth-split">
    <section class="store-auth" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.reset_heading') }}</h1>
            <p class="store-auth__lede">{{ __('customer.auth.reset_lede') }}</p>

            <form class="store-auth__form" wire:submit="resetPassword">
                <div class="store-field">
                    <label class="store-label" for="customer-email">{{ __('customer.auth.email') }}</label>
                    <input id="customer-email" class="store-input" type="email" wire:model="email" autocomplete="username" required @error('email') aria-invalid="true" aria-describedby="customer-email-error" @enderror>
                    @include('theme::account.auth.partials.field-error', ['id' => 'customer-email-error', 'message' => $errors->first('email')])
                </div>

                <div class="store-field">
                    <label class="store-label" for="customer-password">{{ __('customer.auth.password') }}</label>
                    @include('theme::account.auth.partials.password-input', [
                        'id' => 'customer-password',
                        'model' => 'password',
                        'autocomplete' => 'new-password',
                        'describedBy' => $describedBy,
                        'invalid' => $passwordError !== '',
                    ])
                    @include('theme::account.auth.partials.field-error', ['id' => 'customer-password-error', 'message' => $passwordError])
                    <x-ag.password-checklist for="customer-password" class="store-auth__checklist" />
                </div>

                <div class="store-field">
                    <label class="store-label" for="customer-password-confirmation">{{ __('customer.auth.password_confirmation') }}</label>
                    @include('theme::account.auth.partials.password-input', [
                        'id' => 'customer-password-confirmation',
                        'model' => 'password_confirmation',
                        'autocomplete' => 'new-password',
                        'describedBy' => 'customer-password-match',
                        'invalid' => false,
                    ])
                    @include('theme::account.auth.partials.password-match', ['id' => 'customer-password-match', 'password' => 'customer-password', 'confirmation' => 'customer-password-confirmation'])
                </div>

                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.reset_password'), 'busy' => __('customer.auth.saving'), 'target' => 'resetPassword'])
            </form>
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'recovery', 'step' => 3])
</div>
