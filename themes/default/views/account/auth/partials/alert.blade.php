{{-- A message about the whole form (wrong credentials, a rate limit), above the fields. Text and icon, never colour alone. --}}
<div @isset($id) id="{{ $id }}" @endisset @class(['store-auth__alert', 'store-auth__alert--'.($tone ?? 'error')]) role="{{ ($tone ?? 'error') === 'error' ? 'alert' : 'status' }}">
    <x-ag.icon :name="($tone ?? 'error') === 'error' ? 'circle-alert' : 'check'" :size="18" />
    <p>{{ $message }}</p>
</div>
