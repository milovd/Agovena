<div class="admin-page admin-page--form notification-templates notification-templates--form">
    <x-ag.page-header
        :heading="$isCreate ? __('admin.notifications.create_title') : ($canManage ? __('admin.notifications.edit_title') : __('admin.notifications.view_title'))"
        :lede="$canManage ? __('admin.notifications.form_lede') : __('admin.notifications.view_lede')"
    >
        <x-slot:back>
            <x-ag.back :href="route('admin.notifications')" :label="__('admin.notifications.title')" />
        </x-slot:back>
    </x-ag.page-header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success" role="status">{{ session('status') }}</p>
    @endif

    <section class="ag-card notification-templates__event" aria-labelledby="notification-event-heading">
        <header class="ag-card__header">
            <x-ag.icon-tile name="bell" tone="blue" :size="16" />
            <h2 id="notification-event-heading" class="ag-card__title">{{ __('admin.notifications.event') }}</h2>
        </header>
        <div class="ag-card__content">
            @if ($isCreate)
                <div class="ag-field">
                    <label class="visually-hidden" for="tpl-event">{{ __('admin.notifications.event') }}</label>
                    <select id="tpl-event" class="ag-select" wire:model.live="selected">
                        @foreach ($definitions as $item)
                            <option value="{{ $item->key }}">{{ __($item->label) }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <p class="notification-templates__event-name">{{ $definition ? __($definition->label) : __('admin.notifications.title') }}</p>
            @endif
        </div>
    </section>

    <div class="notification-templates__tabs">
        @include('livewire.admin.partials.tabs', [
            'active' => $tab,
            'tabs' => $tabs,
            'ariaLabel' => __('admin.notifications.form_tabs_aria'),
        ])
    </div>

    @if ($canManage)
        <form id="notification-template-form" wire:submit="save" class="ag-form ag-form--product notification-templates__form-page" novalidate>
    @else
        <div class="ag-form ag-form--product notification-templates__form-page">
    @endif
        <fieldset id="notification-template-fields" class="notification-templates__fields">
        @if ($tab === 'mail')
            <section class="ag-card" aria-labelledby="notification-mail-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="mail" tone="violet" :size="16" />
                    <h3 id="notification-mail-heading" class="ag-card__title">{{ __('admin.notifications.mail_heading') }}</h3>
                    <p class="ag-card__description">{{ __('admin.notifications.mail_help_short') }}</p>
                </header>
                <div class="ag-card__content notification-templates__card-body">
                    <div class="ag-field">
                        <x-ag.switch id="tpl-mail-enabled" wire:model="mailEnabled" value="1" :disabled="! $canManage" :label="__('admin.notifications.mail_enabled')" />
                    </div>

                    <div class="ag-grid ag-grid--2">
                        <div class="ag-field">
                            <label class="ag-field__label" for="tpl-mail-format">{{ __('admin.notifications.mail_format') }}</label>
                            @if ($canManage)
                                <select id="tpl-mail-format" class="ag-select" wire:model="mailFormat">
                                    @foreach (__('admin.notifications.formats') as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="tpl-mail-format" class="ag-input" value="{{ __('admin.notifications.formats.'.$mailFormat) }}" readonly>
                            @endif
                            @error('mailFormat') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field">
                            <label class="ag-field__label" for="tpl-subject">{{ __('admin.notifications.subject') }}</label>
                            <input id="tpl-subject" class="ag-input" wire:model="subject" required @readonly(! $canManage)>
                            @error('subject') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field ag-grid__span-2">
                            <label class="ag-field__label" for="tpl-body">{{ __('admin.notifications.body') }}</label>
                            <textarea id="tpl-body" class="ag-input notification-templates__body" rows="16" wire:model="body" required @readonly(! $canManage) @if ($placeholderList !== '') aria-describedby="tpl-body-placeholders" @endif></textarea>
                            @if ($placeholderList !== '')
                                <p id="tpl-body-placeholders" class="ag-field__help">{{ __('admin.notifications.placeholders') }}: <code>{{ $placeholderList }}</code></p>
                            @endif
                            @error('body') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
                @include('livewire.admin.notifications.partials.form-footer')
            </section>
        @else
            <section class="ag-card" aria-labelledby="notification-in-app-heading">
                <header class="ag-card__header">
                    <x-ag.icon-tile name="bell" tone="amber" :size="16" />
                    <h3 id="notification-in-app-heading" class="ag-card__title">{{ __('admin.notifications.notification_heading') }}</h3>
                    <p class="ag-card__description">{{ __('admin.notifications.notification_help_short') }}</p>
                </header>
                <div class="ag-card__content notification-templates__card-body">
                    <div class="ag-grid ag-grid--2">
                        <div class="ag-field">
                            <label class="ag-field__label" for="tpl-notification-title">{{ __('admin.notifications.notification_title') }}</label>
                            <input id="tpl-notification-title" class="ag-input" wire:model="notificationTitle" placeholder="{{ __('admin.notifications.notification_title_placeholder') }}" @readonly(! $canManage)>
                            @error('notificationTitle') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="ag-field notification-templates__switch-field">
                            <x-ag.switch id="tpl-notification-enabled" wire:model="notificationEnabled" value="1" :disabled="! $canManage" :label="__('admin.notifications.notification_enabled')" />
                        </div>
                        <div class="ag-field ag-grid__span-2">
                            <label class="ag-field__label" for="tpl-notification-body">{{ __('admin.notifications.notification_body') }}</label>
                            <textarea id="tpl-notification-body" class="ag-input" rows="6" wire:model="notificationBody" placeholder="{{ __('admin.notifications.notification_body_placeholder') }}" @readonly(! $canManage) @if ($placeholderList !== '') aria-describedby="tpl-notification-body-placeholders" @endif></textarea>
                            @if ($placeholderList !== '')
                                <p id="tpl-notification-body-placeholders" class="ag-field__help">{{ __('admin.notifications.placeholders') }}: <code>{{ $placeholderList }}</code></p>
                            @endif
                            @error('notificationBody') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="notification-templates__channel-list">
                        <div class="notification-templates__channel-row">
                            <strong>{{ __('admin.notifications.push_short') }}</strong>
                            <x-ag.switch id="tpl-push-enabled" wire:model="pushEnabled" value="1" :disabled="! $canManage" :label="__('admin.notifications.push_enabled')" />
                        </div>
                        <div class="notification-templates__channel-row notification-templates__channel-row--choice">
                            <strong>{{ __('admin.notifications.user_choice') }}</strong>
                            <x-ag.switch id="tpl-user-choice" wire:model="userChoice" value="1" :disabled="! $canManage" :label="__('admin.notifications.user_choice_enabled')" />
                        </div>
                    </div>
                </div>
                @include('livewire.admin.notifications.partials.form-footer')
            </section>
        @endif
        </fieldset>
    @if ($canManage)
        </form>
    @else
        </div>
    @endif
</div>
