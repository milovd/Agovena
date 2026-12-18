<div class="store-auth-split">
    <section class="store-auth" aria-labelledby="auth-heading">
        <div class="store-auth__inner">
            <h1 id="auth-heading" class="store-auth__title">{{ __('customer.auth.two_factor.heading') }}</h1>
            <p class="store-auth__lede">{{ $recovery ? __('customer.auth.two_factor.recovery_lede') : __('customer.auth.two_factor.lede') }}</p>

            <form class="store-auth__form" wire:submit="authenticate">
                @if ($recovery)
                    <div class="store-field" wire:key="two-factor-recovery-field">
                        <label class="store-label" for="two-factor-recovery">{{ __('customer.auth.two_factor.recovery_code') }}</label>
                        <input
                            id="two-factor-recovery"
                            class="store-input store-auth__code-input"
                            type="text"
                            wire:model="recovery_code"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            required
                            aria-describedby="two-factor-recovery-hint @error('recovery_code') two-factor-recovery-error @enderror"
                            @error('recovery_code') aria-invalid="true" @enderror
                        >
                        <p id="two-factor-recovery-hint" class="store-field__hint">{{ __('customer.auth.two_factor.recovery_hint') }}</p>
                        @include('theme::account.auth.partials.field-error', ['id' => 'two-factor-recovery-error', 'message' => $errors->first('recovery_code')])
                    </div>
                @else
                    <div class="store-field" wire:key="two-factor-code-field">
                        <x-ag.otp-input
                            id="two-factor-code"
                            :label="__('customer.auth.two_factor.code')"
                            wire:model="code"
                            :auto-submit="true"
                            :hint="__('customer.auth.two_factor.auto_submit_hint')"
                            error="two-factor-code-error"
                            class="store-otp"
                        />
                        @error('code')
                            <p id="two-factor-code-error" class="store-field__error" role="alert"><x-ag.icon name="circle-alert" :size="14" /><span>{{ $message }}</span></p>
                        @enderror
                    </div>
                @endif

                @include('theme::account.auth.partials.submit', ['label' => __('customer.auth.two_factor.verify'), 'busy' => __('customer.auth.two_factor.verifying'), 'target' => 'authenticate'])
            </form>

            <p class="store-auth__switch">
                @if ($recovery)
                    <button type="button" class="store-auth__link store-auth__link-button" wire:click="useCode">
                        <x-ag.icon name="smartphone" :size="16" />
                        <span>{{ __('customer.auth.two_factor.use_code') }}</span>
                    </button>
                @else
                    <button type="button" class="store-auth__link store-auth__link-button" wire:click="useRecovery">
                        <x-ag.icon name="key" :size="16" />
                        <span>{{ __('customer.auth.two_factor.use_recovery') }}</span>
                    </button>
                @endif
            </p>

            <p class="store-auth__meta store-auth__meta--ruled">
                {{ __('customer.auth.two_factor.not_you') }}
                <button type="button" class="store-auth__link store-auth__link-button" wire:click="cancel">{{ __('customer.auth.two_factor.other_account') }}</button>
            </p>
        </div>
    </section>

    @include('theme::account.auth.partials.panel', ['screen' => 'two_factor'])
</div>
