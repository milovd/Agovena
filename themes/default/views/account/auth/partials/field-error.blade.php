{{-- The error under one field: the field points at it with aria-describedby and aria-invalid. --}}
@if (($message ?? '') !== '')
    <p id="{{ $id }}" class="store-field__error"><x-ag.icon name="circle-alert" :size="14" /><span>{{ $message }}</span></p>
@endif
