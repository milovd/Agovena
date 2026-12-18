<div class="store-auth-split">
    <section class="store-auth" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.forgot_heading') }}</h1>
            <p class="store-auth__lede">{{ __('customer.auth.forgot_lede') }}</p>

            @if ($status)
                @include('theme::account.auth.partials.alert', ['message' => $status, 'tone' => 'success'])
            @endif

            <form class="store-auth__form" wire:submit="sendResetLink">
                <div class="store-field">
                    <label class="store-label" for="customer-email">{{ __('customer.auth.email') }}</label>
                    <input id="customer-email" class="store-input" type="email" wire:model="email" autocomplete="username" placeholder="you@example.com" required @error('email') aria-invalid="true" aria-describedby="customer-email-error" @enderror>
                    @include('theme::account.auth.partials.field-error', ['id' => 'customer-email-error', 'message' => $errors->first('email')])
                </div>

                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.send_reset_link'), 'busy' => __('customer.auth.sending'), 'target' => 'sendResetLink'])
            </form>

            <p class="store-auth__meta">
                <a class="store-auth__link store-auth__back" href="{{ route('login') }}"><x-ag.icon name="arrow-left" :size="16" /><span>{{ __('customer.auth.back_to_login') }}</span></a>
            </p>
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'recovery', 'step' => $status ? 2 : 1])
</div>
