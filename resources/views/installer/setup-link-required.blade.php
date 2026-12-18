@php
    /** @var string $reason missing|invalid|expired|claimed|throttled */
@endphp

<div class="install-wizard">
    <section class="install-panel" aria-labelledby="install-step-heading">
        <header class="install-panel__brand">
            <div class="install-panel__brand-identity">
                <x-ag.logo class="install-panel__logo" :alt="__('installer.brand_alt')" />
                <div class="install-panel__brand-copy">
                    <p class="install-panel__product">Agovena</p>
                    <p class="install-panel__tagline">{{ __('installer.tagline') }}</p>
                </div>
            </div>
            @include('installer.partials.preferences')
        </header>

        <div class="install-panel__body">
            <div class="install-welcome install-setup-link" data-setup-link-reason="{{ $reason }}">
                <div class="install-welcome__hero">
                    <p class="install-eyebrow">{{ __('installer.setup_link.eyebrow') }}</p>
                    <h1 id="install-step-heading" class="install-panel__title">{{ __('installer.setup_link.'.$reason.'.heading') }}</h1>
                    <p class="install-panel__lede">{{ __('installer.setup_link.'.$reason.'.lede') }}</p>

                    <div class="install-setup-link__command" data-install-command>
                        <p class="install-setup-link__label">{{ __('installer.setup_link.command_label') }}</p>
                        <div class="install-setup-link__code">
                            <code>php artisan agovena:setup-link</code>
                            <button
                                type="button"
                                class="install-command__copy"
                                data-installer-copy
                                data-copy-label="{{ __('installer.welcome.copy_command') }}"
                                data-copied-label="{{ __('installer.welcome.copied_command') }}"
                                aria-label="{{ __('installer.welcome.copy_command') }}"
                                title="{{ __('installer.welcome.copy_command') }}"
                            >
                                <x-ag.icon name="copy" :size="16" />
                            </button>
                        </div>
                    </div>
                </div>

                <p class="install-setup-link__note">{{ __('installer.setup_link.note') }}</p>
            </div>
        </div>
    </section>
</div>
