<section class="store-auth">
    <h1 class="store-auth__title">{{ __('customer.auth.verify_heading') }}</h1>
    <p class="store-auth__lede">{{ __('customer.auth.verify_text') }}</p>

    <form class="store-auth__form" wire:submit="resend">
        @error('email') <p class="store-field__error" role="alert">{{ $message }}</p> @enderror
        <button class="store-btn store-btn--primary store-btn--block" type="submit">{{ __('customer.auth.resend_verification') }}</button>
    </form>

    <form class="store-auth__meta" method="POST" action="{{ route('customer.logout') }}">
        @csrf
        <button class="store-auth__link store-auth__link-button" type="submit">{{ __('customer.auth.logout') }}</button>
    </form>
</section>
