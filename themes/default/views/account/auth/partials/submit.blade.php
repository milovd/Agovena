{{-- Primary submit: disabled with a spinner and a busy label while Livewire runs $target. --}}
<button class="store-btn store-btn--primary store-btn--block store-auth__submit" type="submit" wire:loading.attr="disabled" wire:target="{{ $target }}">
    <span wire:loading.remove wire:target="{{ $target }}">{{ $label }}</span>
    <span class="store-auth__busy" wire:loading.inline-flex wire:target="{{ $target }}">
        <span class="store-auth__spinner" aria-hidden="true"></span>
        {{ $busy }}
    </span>
</button>
