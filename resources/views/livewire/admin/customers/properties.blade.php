<div class="admin-page ag-list-page admin-page--customer-properties">
    @if ($showForm)
        @php
            $hasLimits = in_array($type, ['text', 'textarea', 'number'], true);
            $isNumber = $type === 'number';
        @endphp

        <x-ag.page-header :heading="$formHeading" :lede="__('admin.customer_properties.core_note')">
            <x-slot:breadcrumbs>
                <x-ag.breadcrumbs :items="[
                    ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                    ['label' => __('admin.customers.title'), 'url' => route('admin.customers.index')],
                    ['label' => __('admin.customer_properties.title'), 'url' => route('admin.customers.properties')],
                    ['label' => $formHeading],
                ]" />
            </x-slot:breadcrumbs>
            <x-slot:back>
                <x-ag.back :href="route('admin.customers.properties')" :label="__('admin.customer_properties.title')" />
            </x-slot:back>
            @if ($editingId)
                <x-slot:actions>
                    <button
                        type="button"
                        class="ag-icon-btn ag-icon-btn--header ag-icon-btn--danger"
                        wire:click="deleteProperty({{ $editingId }})"
                        wire:confirm="{{ __('admin.customer_properties.delete_confirm') }}"
                        title="{{ __('common.delete') }}"
                        aria-label="{{ __('common.delete') }}: {{ $label }}"
                    >
                        <x-ag.icon name="trash" :size="18" />
                    </button>
                </x-slot:actions>
            @endif
        </x-ag.page-header>

        <x-ag.flash />

        <form wire:submit="save" class="ag-form ag-property-form" novalidate>
            <div class="ag-property-form__layout">
                <div class="ag-property-form__main">
                    <section class="ag-card ag-form-section" aria-labelledby="property-general-heading">
                        <header class="ag-card__header">
                            <x-ag.icon-tile name="pencil" tone="blue" />
                            <h2 id="property-general-heading" class="ag-card__title">{{ __('admin.customer_properties.section_general') }}</h2>
                            <p class="ag-card__description">{{ __('admin.customer_properties.section_general_lede') }}</p>
                        </header>
                        <div class="ag-card__content ag-property-form__fields">
                            <div class="ag-grid ag-grid--2">
                                <div class="ag-field">
                                    <label class="ag-field__label" for="property-label">{{ __('admin.customer_properties.field_label') }}</label>
                                    <input id="property-label" type="text" class="ag-input" wire:model="label" required>
                                    @error('label') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="ag-field">
                                    <label class="ag-field__label" for="property-key">{{ __('admin.customer_properties.key') }}</label>
                                    <input id="property-key" type="text" class="ag-input ag-property-form__mono" wire:model="key" required @disabled($editingId !== null)>
                                    <p class="ag-field__help">{{ __('admin.customer_properties.key_help') }}</p>
                                    @error('key') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="property-type">{{ __('admin.customer_properties.type') }}</label>
                                <select id="property-type" class="ag-select" wire:model.live="type">
                                    @foreach ($types as $case)
                                        <option value="{{ $case->value }}">{{ __('admin.customer_properties.types.'.$case->value) }}</option>
                                    @endforeach
                                </select>
                                @error('type') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="ag-field">
                                <label class="ag-field__label" for="property-description">{{ __('admin.customer_properties.description') }}</label>
                                <textarea id="property-description" class="ag-input" rows="3" wire:model="description"></textarea>
                                @error('description') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </section>

                    @if ($hasLimits)
                        <section class="ag-card ag-form-section" aria-labelledby="property-validation-heading">
                            <header class="ag-card__header">
                                <x-ag.icon-tile name="shield" tone="violet" />
                                <h2 id="property-validation-heading" class="ag-card__title">{{ __('admin.customer_properties.section_validation') }}</h2>
                                <p class="ag-card__description">{{ __('admin.customer_properties.section_validation_lede') }}</p>
                            </header>
                            <div class="ag-card__content">
                                <div class="ag-grid ag-grid--2">
                                    <div class="ag-field">
                                        <label class="ag-field__label" for="property-minimum">{{ $isNumber ? __('admin.customer_properties.min') : __('admin.customer_properties.min_length') }}</label>
                                        <input id="property-minimum" type="number" min="0" step="1" inputmode="numeric" class="ag-input" wire:model="minimum">
                                        @error('minimum') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="ag-field">
                                        <label class="ag-field__label" for="property-maximum">{{ $isNumber ? __('admin.customer_properties.max') : __('admin.customer_properties.max_length') }}</label>
                                        <input id="property-maximum" type="number" min="1" step="1" inputmode="numeric" class="ag-input" wire:model="maximum">
                                        @error('maximum') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </div>
                        </section>
                    @endif

                    @if ($type === 'select')
                        <section class="ag-card ag-form-section" aria-labelledby="property-options-heading">
                            <header class="ag-card__header">
                                <x-ag.icon-tile name="menu" tone="cyan" />
                                <h2 id="property-options-heading" class="ag-card__title">{{ __('admin.customer_properties.options') }}</h2>
                                <p class="ag-card__description">{{ __('admin.customer_properties.section_options_lede') }}</p>
                            </header>
                            <div class="ag-card__content ag-property-form__fields">
                                @forelse ($options as $index => $option)
                                    <div class="ag-property-form__option" wire:key="option-{{ $index }}">
                                        <input type="text" class="ag-input ag-property-form__mono" aria-label="{{ __('admin.customer_properties.option_value') }} {{ $index + 1 }}" placeholder="{{ __('admin.customer_properties.option_value') }}" wire:model="options.{{ $index }}.value">
                                        <input type="text" class="ag-input" aria-label="{{ __('admin.customer_properties.option_label') }} {{ $index + 1 }}" placeholder="{{ __('admin.customer_properties.option_label') }}" wire:model="options.{{ $index }}.label">
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="removeOption({{ $index }})" title="{{ __('common.remove') }}" aria-label="{{ __('common.remove') }}: {{ $index + 1 }}">
                                            <x-ag.icon name="trash" :size="16" />
                                        </button>
                                    </div>
                                @empty
                                    <p class="ag-muted">{{ __('admin.customer_properties.no_options') }}</p>
                                @endforelse
                                <div>
                                    <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="addOption">
                                        <x-ag.icon name="plus" :size="16" />
                                        {{ __('admin.customer_properties.add_option') }}
                                    </button>
                                </div>
                                @error('options') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        </section>
                    @endif
                </div>

                <aside class="ag-property-form__aside">
                    <section class="ag-card ag-form-section" aria-labelledby="property-status-heading">
                        <header class="ag-card__header">
                            <x-ag.icon-tile name="settings" tone="indigo" />
                            <h2 id="property-status-heading" class="ag-card__title">{{ __('admin.customer_properties.section_status') }}</h2>
                            <p class="ag-card__description">{{ __('admin.customer_properties.section_status_lede') }}</p>
                        </header>
                        <div class="ag-card__content ag-property-form__fields">
                            <x-ag.switch id="property-active" wire:model="is_active" :label="__('common.active')" />
                            <div class="ag-field">
                                <label class="ag-field__label" for="property-sort">{{ __('admin.customer_properties.sort') }}</label>
                                <input id="property-sort" type="number" class="ag-input" wire:model="sort" min="0" max="9999" inputmode="numeric">
                                <p class="ag-field__help">{{ __('admin.customer_properties.sort_help') }}</p>
                                @error('sort') <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </section>

                    <section class="ag-card ag-form-section" aria-labelledby="property-visibility-heading">
                        <header class="ag-card__header">
                            <x-ag.icon-tile name="eye" tone="emerald" />
                            <h2 id="property-visibility-heading" class="ag-card__title">{{ __('admin.customer_properties.surfaces') }}</h2>
                            <p class="ag-card__description">{{ __('admin.customer_properties.section_visibility_lede') }}</p>
                        </header>
                        <div class="ag-card__content ag-property-form__switches">
                            @if ($internal_only)
                                <p class="ag-alert ag-alert--info ag-property-form__hint" role="note">{{ __('admin.customer_properties.internal_only_hint') }}</p>
                            @endif
                            <x-ag.switch id="property-show-registration" wire:model="show_on_registration" :disabled="$internal_only" :label="__('admin.customer_properties.show_on_registration')" />
                            <x-ag.switch id="property-show-checkout" wire:model="show_on_checkout" :disabled="$internal_only" :label="__('admin.customer_properties.show_on_checkout')" />
                            <x-ag.switch id="property-show-account" wire:model="show_on_account" :disabled="$internal_only" :label="__('admin.customer_properties.show_on_account')" />
                            <x-ag.switch id="property-show-invoice" wire:model="show_on_invoice" :disabled="$internal_only" :label="__('admin.customer_properties.show_on_invoice')" />
                        </div>
                    </section>

                    <section class="ag-card ag-form-section" aria-labelledby="property-behavior-heading">
                        <header class="ag-card__header">
                            <x-ag.icon-tile name="users" tone="amber" />
                            <h2 id="property-behavior-heading" class="ag-card__title">{{ __('admin.customer_properties.behavior') }}</h2>
                            <p class="ag-card__description">{{ __('admin.customer_properties.section_behavior_lede') }}</p>
                        </header>
                        <div class="ag-card__content ag-property-form__switches">
                            <x-ag.switch id="property-required" wire:model="is_required" :label="__('admin.customer_properties.required')" />
                            <x-ag.switch id="property-internal" wire:model.live="internal_only" :label="__('admin.customer_properties.internal_only')" />
                            <x-ag.switch id="property-customer-editable" wire:model="customer_editable" :disabled="$internal_only" :label="__('admin.customer_properties.customer_editable')" />
                            <x-ag.switch id="property-staff-editable" wire:model="staff_editable" :label="__('admin.customer_properties.staff_editable')" />
                        </div>
                    </section>
                </aside>
            </div>

            <div class="ag-property-form__bar">
                <a class="ag-btn ag-btn--secondary" href="{{ route('admin.customers.properties') }}" wire:click.prevent="cancel">{{ __('common.cancel') }}</a>
                <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">{{ $editingId ? __('common.save') : __('admin.customer_properties.add') }}</button>
            </div>
        </form>
    @else
        <x-ag.page-header :heading="__('admin.customer_properties.title')" :lede="__('admin.customer_properties.lede')">
            <x-slot:actions>
                <button type="button" class="ag-btn ag-btn--primary" wire:click="create">
                    {{ __('admin.customer_properties.add') }}
                </button>
            </x-slot:actions>
        </x-ag.page-header>

        <x-ag.flash />

        @include('livewire.admin.customers.partials.tabs', ['activeTab' => 'properties'])

        <x-ag.table-toolbar filters>
            <div class="ag-toolbar__filters">
                <div class="ag-field ag-field--inline">
                    <label class="visually-hidden" for="property-search">{{ __('admin.customer_properties.search_label') }}</label>
                    <input id="property-search" class="ag-input ag-input--search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.customer_properties.search_placeholder') }}">
                </div>
            </div>
        </x-ag.table-toolbar>

        @if ($definitions->isEmpty())
            <div class="ag-empty" role="status">
                @if ($hasDefinitions)
                    <p class="ag-empty__title">{{ __('admin.customer_properties.empty_filtered') }}</p>
                    <div class="ag-empty__actions">
                        <button type="button" class="ag-btn ag-btn--secondary" wire:click="$set('search', '')">{{ __('common.clear_search') }}</button>
                    </div>
                @else
                    <p class="ag-empty__title">{{ __('admin.customer_properties.empty') }}</p>
                    <p class="ag-empty__text">{{ __('admin.customer_properties.empty_text') }}</p>
                    <div class="ag-empty__actions">
                        <button type="button" class="ag-btn ag-btn--primary" wire:click="create">{{ __('admin.customer_properties.add') }}</button>
                    </div>
                @endif
            </div>
        @else
            <div class="ag-table-wrap ag-customer-table-wrap" role="region" aria-label="{{ __('admin.customer_properties.title') }}" tabindex="0">
                <table class="ag-table ag-table--properties">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin.customer_properties.property') }}</th>
                            <th scope="col">{{ __('admin.customer_properties.key') }}</th>
                            <th scope="col">{{ __('admin.customer_properties.type') }}</th>
                            <th scope="col" class="ag-table__col-toggle">{{ __('admin.customer_properties.non_editable') }}</th>
                            <th scope="col" class="ag-table__col-toggle">{{ __('admin.customer_properties.required') }}</th>
                            <th scope="col" class="ag-table__col-toggle">{{ __('admin.customer_properties.show_on_invoice') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('common.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($definitions as $definition)
                            <tr wire:key="property-{{ $definition->id }}">
                                <td class="ag-property-cell--identity">
                                    <span class="ag-table__primary">{{ $definition->label }}</span>
                                    @if ($definition->description)
                                        <span class="ag-table__muted">{{ Str::limit($definition->description, 60) }}</span>
                                    @endif
                                </td>
                                <td class="ag-property-cell--key" data-label="{{ __('admin.customer_properties.key') }}"><span class="ag-muted">{{ $definition->key }}</span></td>
                                <td class="ag-property-cell--type" data-label="{{ __('admin.customer_properties.type') }}">{{ __('admin.customer_properties.types.'.$definition->type->value) }}</td>
                                <td class="ag-table__col-toggle" data-label="{{ __('admin.customer_properties.non_editable') }}">
                                    <x-ag.switch
                                        class="ag-switch--table"
                                        :checked="! $definition->customer_editable"
                                        wire:click.prevent="toggleField({{ $definition->id }}, 'customer_editable')"
                                        :aria-label="__('admin.customer_properties.non_editable')"
                                    />
                                </td>
                                <td class="ag-table__col-toggle" data-label="{{ __('admin.customer_properties.required') }}">
                                    <x-ag.switch
                                        class="ag-switch--table"
                                        :checked="$definition->is_required"
                                        wire:click.prevent="toggleField({{ $definition->id }}, 'is_required')"
                                        :aria-label="__('admin.customer_properties.required')"
                                    />
                                </td>
                                <td class="ag-table__col-toggle" data-label="{{ __('admin.customer_properties.show_on_invoice') }}">
                                    <x-ag.switch
                                        class="ag-switch--table"
                                        :checked="$definition->show_on_invoice"
                                        wire:click.prevent="toggleField({{ $definition->id }}, 'show_on_invoice')"
                                        :aria-label="__('admin.customer_properties.show_on_invoice')"
                                    />
                                </td>
                                <td class="ag-table__actions">
                                    <x-ag.row-actions>
                                        <button type="button" class="ag-icon-btn" wire:click="edit({{ $definition->id }})" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $definition->label }}">
                                            <x-ag.icon name="pencil" :size="16" />
                                        </button>
                                        <button type="button" class="ag-icon-btn ag-icon-btn--danger" wire:click="deleteProperty({{ $definition->id }})" wire:confirm="{{ __('admin.customer_properties.delete_confirm') }}" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $definition->label }}"><x-ag.icon name="trash" :size="16" /></button>
                                    </x-ag.row-actions>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
