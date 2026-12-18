@php
    $passwordError = $errors->first('password');
    $describedBy = trim('customer-password-requirements '.($passwordError !== '' ? 'customer-password-error' : ''));
    $hasContactFields = isset($propertyDefinitions) && $propertyDefinitions->isNotEmpty();
@endphp
<div class="store-auth-split store-auth-split--long">
    <section class="store-auth store-auth--wide" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.register_heading') }}</h1>
            <p class="store-auth__lede">{{ __('customer.auth.register_lede') }}</p>

            @include('theme::account.auth.partials.oauth', ['divider' => __('customer.auth.or_use_email'), 'dividerAfter' => true])

            <form class="store-auth__form" wire:submit="register">
                <div class="store-auth__grid">
                    <div class="store-field">
                        <label class="store-label" for="customer-name">{{ __('customer.auth.name') }}</label>
                        <input id="customer-name" class="store-input" type="text" wire:model="name" autocomplete="name" required @error('name') aria-invalid="true" aria-describedby="customer-name-error" @enderror>
                        @include('theme::account.auth.partials.field-error', ['id' => 'customer-name-error', 'message' => $errors->first('name')])
                    </div>

                    <div class="store-field">
                        <label class="store-label" for="customer-email">{{ __('customer.auth.email') }}</label>
                        <input id="customer-email" class="store-input" type="email" wire:model="email" autocomplete="username" required @error('email') aria-invalid="true" aria-describedby="customer-email-error" @enderror>
                        @include('theme::account.auth.partials.field-error', ['id' => 'customer-email-error', 'message' => $errors->first('email')])
                    </div>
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

                @if ($hasContactFields)
                    <fieldset class="store-auth__section">
                        <legend class="store-auth__section-title">{{ __('customer.auth.contact_heading') }}</legend>
                        <p class="store-auth__section-lede">{{ __('customer.auth.contact_lede') }}</p>
                        <div class="store-auth__grid">
                            @include('partials.custom-property-fields', ['actor' => 'customer'])
                        </div>
                    </fieldset>
                @endif

                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.create_account'), 'busy' => __('customer.auth.creating_account'), 'target' => 'register'])
            </form>

            <p class="store-auth__meta">
                {{ __('customer.auth.have_account') }}
                <a class="store-auth__link" href="{{ route('login') }}">{{ __('customer.auth.login_link') }}</a>
            </p>
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'register'])
</div>
