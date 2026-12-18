<div class="store-auth-split">
    <section class="store-auth" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <span class="store-auth__badge" aria-hidden="true"><x-ag.icon name="mail" :size="22" /></span>
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.verify_heading') }}</h1>
            <p class="store-auth__lede">{{ __('customer.auth.verify_text') }}</p>

            @if ($status ?? null)
                @include('theme::account.auth.partials.alert', ['message' => $status, 'tone' => 'success'])
            @endif

            <form class="store-auth__form" wire:submit="resend">
                {{-- The resend limit is reported on "email" (VerifyEmail::resend). --}}
                @error('email')
                    @include('theme::account.auth.partials.alert', ['id' => 'verify-email-error', 'message' => $message])
                @enderror
                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.resend_verification'), 'busy' => __('customer.auth.sending'), 'target' => 'resend'])
            </form>

            <form class="store-auth__meta" method="POST" action="{{ route('customer.logout') }}">
                @csrf
                <button class="store-auth__link store-auth__link-button" type="submit">{{ __('customer.auth.logout') }}</button>
            </form>
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'verify', 'step' => 2])
</div>
