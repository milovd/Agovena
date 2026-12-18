{{--
    A password field with a show / hide button (resources/js/storefront/auth.js). Livewire renders it
    hidden again after each request, which is the safe default.
    $id, $model, $autocomplete, optional $describedBy (ids) and $required (default true).
--}}
@php $passwordDescribedBy = trim((string) ($describedBy ?? '')); @endphp
<div class="store-auth__password">
    <input
        id="{{ $id }}"
        class="store-input"
        type="password"
        wire:model="{{ $model }}"
        autocomplete="{{ $autocomplete }}"
        @if ($required ?? true) required @endif
        @if ($passwordDescribedBy !== '') aria-describedby="{{ $passwordDescribedBy }}" @endif
        @if ($invalid ?? str_contains($passwordDescribedBy, '-error')) aria-invalid="true" @endif
    >
    <button
        type="button"
        class="store-auth__reveal"
        data-password-toggle="{{ $id }}"
        data-show-label="{{ __('customer.auth.show_password') }}"
        data-hide-label="{{ __('customer.auth.hide_password') }}"
        aria-controls="{{ $id }}"
        aria-pressed="false"
        aria-label="{{ __('customer.auth.show_password') }}"
        title="{{ __('customer.auth.show_password') }}"
    >
        <x-ag.icon name="eye" :size="20" class="store-auth__reveal-show" />
        <x-ag.icon name="eye-off" :size="20" class="store-auth__reveal-hide" />
    </button>
</div>
