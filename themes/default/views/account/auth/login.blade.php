@php
    // Core reports wrong credentials and the sign-in limit on "email". Those describe the whole
    // attempt, not the address, so they show as one alert above the fields, tied to no field.
    $emailError = $errors->first('email');
    $throttlePattern = str_replace(':seconds', '*', __('customer.auth.throttle'));
    $formError = $emailError !== '' && ($emailError === __('customer.auth.failed') || \Illuminate\Support\Str::is($throttlePattern, $emailError))
        ? $emailError
        : '';
    $emailFieldError = $formError === '' ? $emailError : '';
    $passwordError = $errors->first('password');
@endphp
<div class="store-auth-split">
    <section class="store-auth" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.login_heading') }}</h1>
            <p class="store-auth__lede">{{ __('customer.auth.login_lede') }}</p>

            @if ($formError !== '')
                @include('theme::account.auth.partials.alert', ['id' => 'login-error', 'message' => $formError])
            @endif

            <form class="store-auth__form" wire:submit="login">
                <div class="store-field">
                    <label class="store-label" for="customer-email">{{ __('customer.auth.email') }}</label>
                    <input
                        id="customer-email"
                        class="store-input"
                        type="email"
                        wire:model="email"
                        autocomplete="username"
                        placeholder="you@example.com"
                        required
                        @if ($emailFieldError !== '') aria-invalid="true" aria-describedby="customer-email-error" @endif
                    >
                    @include('theme::account.auth.partials.field-error', ['id' => 'customer-email-error', 'message' => $emailFieldError])
                </div>

                <div class="store-field store-field--password">
                    <label class="store-label" for="customer-password">{{ __('customer.auth.password') }}</label>
                    @include('theme::account.auth.partials.password-input', [
                        'id' => 'customer-password',
                        'model' => 'password',
                        'autocomplete' => 'current-password',
                        'describedBy' => $passwordError !== '' ? 'customer-password-error' : null,
                    ])
                    {{-- After the field in the DOM (tab order), beside the label on screen. --}}
                    <a class="store-auth__link store-field__aside" href="{{ route('password.request') }}">{{ __('customer.auth.forgot_link') }}</a>
                    @include('theme::account.auth.partials.field-error', ['id' => 'customer-password-error', 'message' => $passwordError])
                </div>

                <label class="store-check">
                    <input type="checkbox" wire:model="remember">
                    <span>{{ __('customer.auth.remember') }}</span>
                </label>

                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.sign_in'), 'busy' => __('customer.auth.signing_in'), 'target' => 'login'])
            </form>

            @include('theme::account.auth.partials.oauth', ['divider' => __('customer.auth.or_continue_with')])

            @if ($registrationEnabled)
                <p class="store-auth__meta">
                    {{ __('customer.auth.no_account') }}
                    <a class="store-auth__link" href="{{ route('register') }}">{{ __('customer.auth.register_link') }}</a>
                </p>
            @endif
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'login'])
</div>
