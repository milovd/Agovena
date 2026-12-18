@props([
    'id',
    'label',
    'length' => 6,
    'autoSubmit' => false,
    'hint' => null,
    'error' => null,
    'fieldClass' => 'store-input',
])
{{--
    One-time code input. Renders one normal code field (the no-JavaScript fallback, it also carries
    `wire:model`) plus one box per digit that resources/js/shared/otp-input.js shows and drives:
    auto-advance, Backspace back, paste or autofill fills every box, optional auto submit once all
    boxes hold a digit. The boxes form one group: the legend is the single label, each box says
    "Digit n of 6" and a hidden summary reads the code entered so far as a whole.

    `error` is the id of the error message the view renders outside this component (for example
    under it with role="alert"); the boxes point at it and the script marks them invalid while it
    exists. `wire:ignore` keeps the boxes as the visitor left them when Livewire re-renders.
    Themes style `.ag-otp`, `.ag-otp__digits`, `.ag-otp__digit` and `.ag-otp__hint`.
--}}
@php
    $legendId = $id.'-legend';
    $hintId = filled($hint) ? $id.'-hint' : null;
    $summaryId = $id.'-summary';
    $describedBy = trim(implode(' ', array_filter([$hintId, $error])));
@endphp
<fieldset
    {{ $attributes->whereDoesntStartWith('wire:model')->class('ag-otp') }}
    data-otp-input
    data-otp-auto-submit="{{ $autoSubmit ? 'true' : 'false' }}"
    @if (filled($error)) data-otp-error="{{ $error }}" @endif
    wire:ignore
>
    <legend id="{{ $legendId }}" class="ag-otp__legend">{{ $label }}</legend>
    <input
        id="{{ $id }}"
        class="{{ $fieldClass }} ag-otp__field"
        type="text"
        inputmode="numeric"
        pattern="[0-9]*"
        maxlength="{{ $length }}"
        autocomplete="one-time-code"
        aria-labelledby="{{ $legendId }}"
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        required
        data-otp-field
        {{ $attributes->whereStartsWith('wire:model') }}
    >
    <div class="ag-otp__digits" data-otp-digits hidden>
        @for ($digit = 1; $digit <= $length; $digit++)
            <input
                class="ag-otp__digit"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                autocomplete="{{ $digit === 1 ? 'one-time-code' : 'off' }}"
                aria-label="{{ __('auth.otp.digit', ['number' => $digit, 'total' => $length]) }}"
                aria-describedby="{{ trim($summaryId.' '.$describedBy) }}"
                data-otp-digit
            >
        @endfor
    </div>
    <span id="{{ $summaryId }}" class="visually-hidden" data-otp-summary data-template="{{ __('auth.otp.entered', ['code' => ':code']) }}"></span>
    @if ($hintId !== null)
        <p id="{{ $hintId }}" class="ag-otp__hint">{{ $hint }}</p>
    @endif
</fieldset>
