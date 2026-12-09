@props([
    'for',
    'id' => null,
    'requirements' => null,
])
{{--
    Live password checklist under a field that sets a password (never on sign in or
    "confirm it's you"). The requirements come from PasswordPolicy so the list follows
    the server rule; resources/js/shared/password-checklist.js ticks each row off while
    typing. Without JavaScript the rows stay plain text. Server validation stays the
    source of truth. Point the input's aria-describedby at this list's id.
--}}
@php
    $listId = $id ?? $for.'-requirements';
    $requirements ??= \App\Agovena\Auth\PasswordPolicy::requirements();
@endphp
<ul
    {{ $attributes->class('ag-password-checklist') }}
    id="{{ $listId }}"
    data-password-checklist
    data-password-checklist-for="{{ $for }}"
    data-password-min="{{ \App\Agovena\Auth\PasswordPolicy::MIN_LENGTH }}"
    data-met-label="{{ __('auth.password_requirements.met') }}"
    data-not-met-label="{{ __('auth.password_requirements.not_met') }}"
    aria-label="{{ __('auth.password_requirements.heading') }}"
    aria-live="polite"
>
    @foreach ($requirements as $requirement)
        <li class="ag-password-checklist__item" data-rule="{{ $requirement['key'] }}" data-met="false" aria-atomic="true">
            <span class="ag-password-checklist__icon" aria-hidden="true"></span>
            <span class="ag-password-checklist__label">{{ $requirement['label'] }}</span>
            <span class="visually-hidden" data-password-checklist-state></span>
        </li>
    @endforeach
</ul>
