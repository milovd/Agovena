<div class="store-account">
    @include('theme::account.partials.nav', ['accountSection' => $accountSection])

    <section class="store-account__main store-account-panel">
        @include('theme::account.partials.page-header', [
            'trail' => [['label' => __('customer.security.title')]],
            'title' => __('customer.security.title'),
            'lede' => __('customer.security.lede'),
            'icon' => 'shield',
        ])

        @if (session('status'))
            <p class="store-note" role="status">{{ session('status') }}</p>
        @endif

        @if ($forced)
            <div class="store-note store-note--warning" role="status">
                <strong>{{ __('customer.security.required_title') }}</strong>
                <p>{{ __('customer.security.required_text') }}</p>
            </div>
        @endif

        <div class="store-account-form-stack">
            <x-ag.card>
                <x-ag.card.header>
                    <x-ag.card.title>{{ __('customer.security.two_factor_heading') }}</x-ag.card.title>
                    <x-ag.card.description>
                        @if ($enabled)
                            {{ __('customer.security.enabled_text') }}
                        @else
                            {{ __('customer.security.enable_text') }}
                        @endif
                    </x-ag.card.description>
                </x-ag.card.header>
                <x-ag.card.content>
                    @if ($enabled)
                        <div class="store-form-actions">
                            <button type="button" class="store-btn store-btn--outline" wire:click="regenerateRecoveryCodes">
                                {{ __('customer.security.regenerate_recovery') }}
                            </button>
                            <button type="button" class="store-btn store-btn--outline" wire:click="disable">
                                {{ __('customer.security.disable') }}
                            </button>
                        </div>
                    @elseif ($setupSecret !== '')
                        <ol class="store-security-steps">
                            <li class="store-security-step">
                                <span class="store-security-step__mark" aria-hidden="true">1</span>
                                <div class="store-security-step__body">
                                    <h3 class="store-security-step__title">{{ __('customer.security.step_scan') }}</h3>
                                    <div class="store-security-scan">
                                        @if ($qrSvg)
                                            <div class="store-security-qr" aria-hidden="true">{!! $qrSvg !!}</div>
                                        @endif
                                        <div class="store-security-scan__text">
                                            <p class="store-field__hint">{{ __('customer.security.setup_text') }}</p>
                                            <p class="store-label" id="totp-secret-label">{{ __('customer.security.manual_secret') }}</p>
                                            <div class="store-security-key">
                                                {{-- Groups of four are easier to type; authenticator apps ignore the spaces. --}}
                                                <code class="store-security-secret" aria-labelledby="totp-secret-label">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</code>
                                                <button type="button" class="store-btn store-btn--outline store-security-copy" data-copy-text="{{ $setupSecret }}" data-copied-label="{{ __('customer.security.copied') }}">
                                                    <x-ag.icon name="copy" :size="16" />
                                                    <span data-copy-label>{{ __('customer.security.copy') }}</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </li>
                            <li class="store-security-step">
                                <span class="store-security-step__mark" aria-hidden="true">2</span>
                                <div class="store-security-step__body">
                                    <h3 class="store-security-step__title">{{ __('customer.security.step_code') }}</h3>
                                    <p class="store-field__hint">{{ __('customer.security.step_code_text') }}</p>
                                    {{-- No automatic submit here: enabling two-factor is a deliberate confirmation. --}}
                                    <form class="store-security-confirm" wire:submit="confirmSetup">
                                        <div class="store-field">
                                            <x-ag.otp-input
                                                id="totp-code"
                                                :label="__('customer.security.code')"
                                                wire:model="code"
                                                error="totp-code-error"
                                                class="store-otp store-otp--setup"
                                            />
                                            @error('code')
                                                <p id="totp-code-error" class="store-field__error" role="alert"><x-ag.icon name="circle-alert" :size="14" /><span>{{ $message }}</span></p>
                                            @enderror
                                        </div>
                                        <div class="store-form-actions">
                                            <button type="submit" class="store-btn store-btn--primary" wire:loading.attr="disabled" wire:target="confirmSetup">{{ __('customer.security.confirm') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </li>
                            <li class="store-security-step store-security-step--next">
                                <span class="store-security-step__mark" aria-hidden="true">3</span>
                                <div class="store-security-step__body">
                                    <h3 class="store-security-step__title">{{ __('customer.security.step_codes') }}</h3>
                                    <p class="store-field__hint">{{ __('customer.security.step_codes_text') }}</p>
                                </div>
                            </li>
                        </ol>
                    @else
                        <div class="store-form-actions">
                            <button type="button" class="store-btn store-btn--primary" wire:click="startSetup">
                                {{ __('customer.security.start') }}
                            </button>
                        </div>
                    @endif
                </x-ag.card.content>
            </x-ag.card>

            @if ($showingRecoveryCodes)
                <x-ag.card>
                    <x-ag.card.header>
                        <x-ag.card.title>{{ __('customer.security.recovery_heading') }}</x-ag.card.title>
                        <x-ag.card.description>{{ __('customer.security.recovery_text') }}</x-ag.card.description>
                    </x-ag.card.header>
                    <x-ag.card.content>
                        <ul class="store-security-recovery" aria-label="{{ __('customer.security.recovery_heading') }}">
                            @foreach ($recoveryCodes as $recoveryCode)
                                <li><code>{{ $recoveryCode }}</code></li>
                            @endforeach
                        </ul>
                        <div class="store-form-actions">
                            <button type="button" class="store-btn store-btn--outline store-security-copy" data-copy-text="{{ implode("\n", $recoveryCodes) }}" data-copied-label="{{ __('customer.security.copied') }}">
                                <x-ag.icon name="copy" :size="16" />
                                <span data-copy-label>{{ __('customer.security.copy_all') }}</span>
                            </button>
                            <button type="button" class="store-btn store-btn--outline" data-download-text="{{ implode("\n", $recoveryCodes) }}" data-download-name="{{ \Illuminate\Support\Str::slug(config('app.name', 'store')) }}-recovery-codes.txt">
                                <x-ag.icon name="download" :size="16" />
                                <span>{{ __('customer.security.download') }}</span>
                            </button>
                            <button type="button" class="store-btn store-btn--primary" wire:click="hideRecoveryCodes">
                                {{ __('customer.security.recovery_done') }}
                            </button>
                        </div>
                    </x-ag.card.content>
                </x-ag.card>
            @endif

            <x-ag.card>
                <x-ag.card.header>
                    <x-ag.card.title>{{ __('customer.security.sessions_heading') }}</x-ag.card.title>
                    <x-ag.card.description>{{ __('customer.security.sessions_lede') }}</x-ag.card.description>
                </x-ag.card.header>
                <x-ag.card.content>
                    @if (! $sessionsSupported)
                        <p class="store-note">{{ __('customer.security.sessions_unsupported') }}</p>
                    @elseif ($sessions->isEmpty())
                        <p class="store-note">{{ __('customer.security.sessions_empty') }}</p>
                    @else
                        <ul class="store-security-sessions">
                            @foreach ($sessions as $session)
                                <li class="store-security-session" wire:key="session-{{ $session['id'] }}">
                                    <div class="store-security-session__info">
                                        <div class="store-security-session__label">
                                            <strong>{{ $session['device_label'] }}</strong>
                                            @if ($session['is_current'])
                                                <span class="store-badge">{{ __('customer.security.session_current') }}</span>
                                            @endif
                                        </div>
                                        <p class="store-field__hint">
                                            {{ $session['ip_address'] ?? __('customer.security.session_unknown_ip') }}
                                            · {{ $session['last_activity']->diffForHumans() }}
                                        </p>
                                    </div>
                                    @unless ($session['is_current'])
                                        <button
                                            type="button"
                                            class="store-btn store-btn--outline store-security-session__revoke"
                                            wire:click="revokeSession(@js($session['id']))"
                                            wire:confirm="{{ __('customer.security.session_revoke_confirm') }}"
                                        >
                                            {{ __('customer.security.session_revoke') }}
                                        </button>
                                    @endunless
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <form class="store-auth__form store-security-logout-others" wire:submit="logoutOtherDevices">
                        <div class="store-field">
                            <label class="store-label" for="logout-others-password">{{ __('customer.profile.current_password') }}</label>
                            <input
                                id="logout-others-password"
                                class="store-input"
                                type="password"
                                wire:model="logoutPassword"
                                autocomplete="current-password"
                                required
                                aria-describedby="logout-others-password-hint @error('logoutPassword') logout-others-password-error @enderror"
                                @error('logoutPassword') aria-invalid="true" @enderror
                            >
                            <p id="logout-others-password-hint" class="store-field__hint">{{ __('customer.security.logout_others_hint') }}</p>
                            @error('logoutPassword') <p id="logout-others-password-error" class="store-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="store-form-actions">
                            <button type="submit" class="store-btn store-btn--outline">{{ __('customer.security.revoke_others') }}</button>
                        </div>
                    </form>
                </x-ag.card.content>
            </x-ag.card>
        </div>

        @include('livewire.admin.partials.confirm-password-modal')
    </section>
</div>
