<div class="admin-page c-maintenance" id="storefront-maintenance">
    <x-ag.page-header
        :heading="__('admin.maintenance.title')"
        :lede="__('admin.maintenance.lede')"
    />

    @if (session('status'))
        <div class="ag-alert ag-alert--success" role="status" aria-live="polite">
            <div class="ag-alert__body">{{ session('status') }}</div>
        </div>
    @endif

    <section class="ag-card" aria-labelledby="maintenance-page-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile :name="$state->enabled ? 'circle-alert' : 'store'" :tone="$state->enabled ? 'amber' : 'emerald'" :size="16" />
            <h2 id="maintenance-page-heading" class="ag-card__title">{{ __('admin.maintenance.page_title') }}</h2>
            <p class="ag-card__description">
                @if ($state->enabled)
                    {{ __('admin.maintenance.status_since', [
                        'since' => $enabledAt ? $enabledAt->format('Y-m-d H:i') : __('common.em_dash'),
                        'end' => $endsAtDisplay ? $endsAtDisplay->format('Y-m-d H:i') : __('admin.maintenance.ends_at_none'),
                    ]) }}
                @else
                    {{ __('admin.maintenance.page_description') }}
                @endif
            </p>
            <span class="ag-card__action ag-badge ag-badge--{{ $state->enabled ? 'warning' : 'success' }}">
                {{ $state->enabled ? __('admin.maintenance.status_on') : __('admin.maintenance.status_off') }}
            </span>
        </header>
        {{-- Livewire asks wire:confirm on the element that owns the action. The action is the form's submit, so the confirmation belongs on the form (and only while turning maintenance on, not when saving the message of a closed shop). --}}
        <form wire:submit="enable" @if (! $state->enabled) wire:confirm="{{ __('admin.maintenance.turn_on_confirm') }}" @endif>
            <div class="ag-card__content ag-form">
                <div class="ag-field">
                    <label class="ag-field__label" for="maintenance-message">{{ __('admin.maintenance.message_label') }}</label>
                    <textarea
                        id="maintenance-message"
                        class="ag-input ag-input--area"
                        rows="3"
                        maxlength="{{ $messageMaxLength }}"
                        wire:model="message"
                        aria-describedby="maintenance-message-help"
                    ></textarea>
                    <p id="maintenance-message-help" class="ag-field__help">{{ __('admin.maintenance.message_help', ['max' => $messageMaxLength]) }}</p>
                    @error('message')
                        <p class="ag-field__error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="ag-field c-maintenance__ends-at">
                    <label class="ag-field__label" for="maintenance-ends-at">{{ __('admin.maintenance.ends_at_label') }}</label>
                    <x-ag.date-input
                        id="maintenance-ends-at"
                        class="ag-input"
                        type="datetime-local"
                        wire:model="endsAt"
                        aria-describedby="maintenance-ends-at-help"
                    />
                    <p id="maintenance-ends-at-help" class="ag-field__help">{{ __('admin.maintenance.ends_at_help') }}</p>
                    @error('endsAt')
                        <p class="ag-field__error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <footer class="ag-card__footer">
                @if ($state->enabled)
                    <button
                        type="button"
                        class="ag-btn ag-btn--primary"
                        wire:click="disable"
                        wire:loading.attr="disabled"
                        wire:target="disable"
                    >
                        {{ __('admin.maintenance.turn_off') }}
                    </button>
                    <button type="submit" class="ag-btn ag-btn--secondary" wire:loading.attr="disabled" wire:target="enable">
                        {{ __('admin.maintenance.save') }}
                    </button>
                @else
                    <button
                        type="submit"
                        class="ag-btn ag-btn--danger"
                        wire:loading.attr="disabled"
                        wire:target="enable"
                    >
                        {{ __('admin.maintenance.turn_on') }}
                    </button>
                @endif
            </footer>
        </form>
    </section>

    <p class="ag-muted c-maintenance__recovery">
        {{ __('admin.maintenance.recovery_text') }}
        <code>php artisan agovena:maintenance off</code>
    </p>
</div>
