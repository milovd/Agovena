@if ($showingPasswordConfirmation ?? false)
    @php
        $passwordTimeout = app(\App\Agovena\Auth\ConfirmsRecentPassword::class)->timeoutSeconds();
        $passwordTimeoutHours = intdiv($passwordTimeout, 3600);
        $passwordTimeoutMinutes = max(1, intdiv($passwordTimeout, 60));
        $passwordLede = $passwordTimeoutHours >= 1
            ? trans_choice('admin.security.confirm_password_lede_hours', $passwordTimeoutHours, ['count' => $passwordTimeoutHours])
            : trans_choice('admin.security.confirm_password_lede_minutes', $passwordTimeoutMinutes, ['count' => $passwordTimeoutMinutes]);
        $passwordAccountEmail = (string) (auth()->user()?->email ?? '');
    @endphp
    <div class="ag-modal ag-password-confirm" role="dialog" aria-modal="true" aria-labelledby="confirm-password-title" aria-describedby="confirm-password-text" x-data="agPasswordConfirm">
        <div class="ag-modal__backdrop ag-password-confirm__backdrop" wire:click="cancelPasswordConfirmation"></div>
        <form class="ag-modal__panel ag-password-confirm__panel" wire:submit="confirmRecentPassword" wire:keydown.escape="cancelPasswordConfirmation" novalidate>
            <div class="ag-password-confirm__body">
                <span class="ag-password-confirm__icon" aria-hidden="true"><x-ag.icon name="lock" :size="20" /></span>
                <h2 id="confirm-password-title" class="ag-password-confirm__title">{{ __('admin.security.confirm_password_title') }}</h2>
                <p id="confirm-password-text" class="ag-password-confirm__text">{{ $passwordLede }}</p>

                @if ($passwordAccountEmail !== '')
                    <div class="ag-password-confirm__account">
                        <x-ag.icon name="user" :size="14" />
                        <label class="visually-hidden" for="recent-password-account">{{ __('admin.security.confirm_password_account') }}</label>
                        <input id="recent-password-account" class="ag-password-confirm__account-input" type="email" value="{{ $passwordAccountEmail }}" autocomplete="username" readonly tabindex="-1">
                    </div>
                @endif

                <div class="ag-field ag-password-confirm__field">
                    <label class="ag-field__label" for="recent-password">{{ __('admin.security.password') }}</label>
                    <input
                        id="recent-password"
                        class="ag-input"
                        type="password"
                        wire:model="recentPassword"
                        autocomplete="current-password"
                        autofocus
                        required
                        @error('recentPassword') aria-invalid="true" aria-describedby="recent-password-error" @enderror
                    >
                    @error('recentPassword') <p id="recent-password-error" class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="ag-password-confirm__footer">
                <button type="button" class="ag-btn ag-btn--secondary" wire:click="cancelPasswordConfirmation">{{ __('common.cancel') }}</button>
                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="confirmRecentPassword">{{ __('common.confirm') }}</button>
            </div>
        </form>
    </div>
@endif
