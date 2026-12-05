{{-- Customer workspace sidebar: login access card. Part of livewire.admin.customers.show. --}}
<section class="ag-card customer-workspace__card" aria-labelledby="access-heading">
    <header class="ag-card__header">
        <x-ag.icon-tile name="key" tone="amber" />
        <h2 id="access-heading" class="ag-card__title">{{ __('admin.customers.access_heading') }}</h2>
    </header>
    @if ($user)
        @can('users.update')
            <form wire:submit="saveRoles" novalidate>
                <div class="ag-card__content">
                    <fieldset class="ag-fieldset customer-workspace__fieldset">
                        <legend class="ag-fieldset__legend">{{ __('admin.customers.roles') }}</legend>
                        <div class="customer-workspace__role-options">
                            @forelse ($availableRoles as $roleOption)
                                <label class="ag-check" wire:key="customer-role-{{ $roleOption->id }}">
                                    <input type="checkbox" value="{{ $roleOption->name }}" wire:model="selectedRoles">
                                    <span>{{ $roleOption->name }}</span>
                                </label>
                            @empty
                                <p class="ag-field__help">{{ __('admin.customers.no_roles_available') }}</p>
                            @endforelse
                        </div>
                        @error('selectedRoles') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        @error('selectedRoles.*') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                    </fieldset>
                </div>
                <footer class="ag-card__footer">
                    <button class="ag-btn ag-btn--secondary" type="submit" wire:loading.attr="disabled" wire:target="saveRoles">{{ __('admin.customers.save_roles') }}</button>
                </footer>
            </form>
        @else
            <div class="ag-card__content">
                <div class="customer-workspace__role-list">
                    @forelse (($user->roles ?? collect()) as $role)
                        <span class="ag-badge">{{ $role->name }}</span>
                    @empty
                        <span class="customer-workspace__empty">{{ __('admin.customers.no_roles') }}</span>
                    @endforelse
                </div>
            </div>
        @endcan
    @else
        <div class="ag-card__content">
            <p class="customer-workspace__empty">{{ __('admin.customers.no_user') }}</p>
        </div>
    @endif
</section>
