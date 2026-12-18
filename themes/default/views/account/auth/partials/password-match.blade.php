{{--
    Live hint under a password confirmation field (resources/js/storefront/auth.js): "Passwords match"
    or "The passwords do not match.". Only a hint; the server rule "confirmed" decides.
--}}
<p
    id="{{ $id }}"
    class="store-auth__match"
    data-password-match="{{ $password }}"
    data-password-match-for="{{ $confirmation }}"
    data-match-label="{{ __('customer.auth.passwords_match') }}"
    data-mismatch-label="{{ __('customer.auth.passwords_mismatch') }}"
    data-state="empty"
    aria-live="polite"
>
    <x-ag.icon name="check" :size="14" class="store-auth__match-yes" />
    <x-ag.icon name="x" :size="14" class="store-auth__match-no" />
    <span data-password-match-label></span>
</p>
