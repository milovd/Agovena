@php
    /** One permission checkbox in the matrix. Not grantable: disabled with the reason as title. Full access: shown checked and locked. */
    $labelled = $labelled ?? false;
    $isLocked = $fullAccess || ! $cell['grantable'];
    $title = ! $cell['grantable'] ? __('admin.api_tokens.not_grantable_title') : $cell['label'];
@endphp
@if ($isLocked)
    <input
        type="checkbox"
        value="{{ $cell['key'] }}"
        class="ag-permission-matrix__check"
        @checked($fullAccess || isset($selectedLookup[$cell['key']]))
        disabled
        aria-disabled="true"
        title="{{ $title }}"
        @unless ($labelled) aria-label="{{ $cell['label'] }}" @endunless
    >
@else
    <input
        type="checkbox"
        value="{{ $cell['key'] }}"
        class="ag-permission-matrix__check"
        wire:model.live="selectedAbilities"
        title="{{ $title }}"
        @unless ($labelled) aria-label="{{ $cell['label'] }}" @endunless
    >
@endif
