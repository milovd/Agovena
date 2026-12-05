@php
    $groupIcon = [
        'general' => 'settings',
        'branding' => 'palette',
        'mail' => 'mail',
        'auth' => 'key',
        'store' => 'store',
    ][$groupDefinition->id] ?? 'settings';
@endphp
@if ($canUpdate)
    <form wire:submit="save" class="ag-card ag-form ag-settings-form" aria-labelledby="settings-group-{{ $groupDefinition->id }}-heading" novalidate>
@else
    <div class="ag-card ag-form ag-settings-form" aria-labelledby="settings-group-{{ $groupDefinition->id }}-heading">
@endif
    <header class="ag-card__header">
        <x-ag.icon-tile :name="$groupIcon" tone="blue" />
        <h2 id="settings-group-{{ $groupDefinition->id }}-heading" class="ag-card__title">{{ __('admin.settings.group_title', ['group' => __($groupDefinition->label)]) }}</h2>
    </header>
    <div class="ag-card__content">
    <div class="ag-settings-form__fields">
    @foreach ($fields as $field)
        <div class="ag-field ag-field--{{ $field->type }}" wire:key="field-{{ $field->key }}">
            @if ($field->type !== 'boolean' && $field->type !== 'image')
                <label class="ag-field__label" for="setting-{{ $field->key }}">{{ __($field->label) }}</label>
            @endif

            @if ($field->type === 'text')
                <textarea
                    id="setting-{{ $field->key }}"
                    class="ag-input"
                    rows="3"
                    wire:model="values.{{ $field->key }}"
                    @readonly(! $canUpdate)
                ></textarea>
            @elseif ($field->type === 'boolean')
                <x-ag.switch
                    id="setting-{{ $field->key }}"
                    wire:model="values.{{ $field->key }}"
                    :label="__($field->label)"
                    :disabled="! $canUpdate"
                />
            @elseif ($field->type === 'select')
                <select
                    id="setting-{{ $field->key }}"
                    class="ag-select"
                    wire:model="values.{{ $field->key }}"
                    @disabled(! $canUpdate)
                >
                    @foreach ($field->options ?? [] as $value => $label)
                        @if (is_int($value))
                            @php $optionKey = 'admin.settings.options.'.$field->key.'.'.$label; @endphp
                            <option value="{{ $label }}">
                                {{ \Illuminate\Support\Facades\Lang::has($optionKey) ? __($optionKey) : ucfirst((string) $label) }}
                            </option>
                        @else
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
            @elseif ($field->type === 'currency')
                <select
                    id="setting-{{ $field->key }}"
                    class="ag-select"
                    wire:model="values.{{ $field->key }}"
                    @disabled(! $canUpdate)
                >
                    @forelse ($currencyOptions as $currency)
                        <option value="{{ $currency->code }}">
                            {{ $currency->code }} - {{ $currency->name }} ({{ $currency->previewSample() }})
                        </option>
                    @empty
                        <option value="">{{ __('admin.settings.no_currencies') }}</option>
                    @endforelse
                </select>
                <p class="ag-field__help">
                    @if ($field->help){{ __($field->help) }} @endif<a class="ag-settings-form__link" href="{{ route('admin.currencies.index') }}" wire:navigate>{{ __('admin.settings.currency_help') }}</a>
                </p>
            @elseif ($field->type === 'image')
                <x-ag.file-upload
                    id="setting-{{ $field->key }}"
                    :label="__($field->label)"
                    :hint="__('admin.settings.image_hint')"
                    accept="image/*"
                    :preview-url="\App\Agovena\Media\PublicMedia::url($values[$field->key] ?? null)"
                    loading-target="uploads.{{ $field->key }}"
                    :disabled="! $canUpdate"
                    wire:model="uploads.{{ $field->key }}"
                >
                    @error('uploads.'.$field->key) <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
                </x-ag.file-upload>
                @if ($field->help)
                    <p class="ag-field__help">{{ __($field->help) }}</p>
                @endif

                @if ($groupDefinition->id === 'branding' && $field->key === 'logo_path' && $canUpdate)
                    <div class="ag-settings-form__extras">
                        <x-ag.checkbox id="use-logo-as-favicon" wire:model="useLogoAsFavicon" :label="__('admin.settings.use_logo_as_favicon')" />
                        @if (! empty($values['logo_path']))
                            <button type="button" class="ag-btn ag-btn--secondary ag-btn--sm" wire:click="useCurrentLogoAsFavicon">
                                {{ __('admin.settings.use_current_logo_as_favicon') }}
                            </button>
                        @endif
                    </div>
                @endif
            @else
                <input
                    id="setting-{{ $field->key }}"
                    class="ag-input"
                    type="{{ $field->type === 'email' ? 'email' : (in_array($field->type, ['integer', 'percentage'], true) ? 'number' : ($field->type === 'password' ? 'password' : 'text')) }}"
                    wire:model="values.{{ $field->key }}"
                    @if ($field->type === 'password') @disabled(! $canUpdate) @else @readonly(! $canUpdate) @endif
                    @if (in_array($field->type, ['integer', 'percentage'], true)) min="{{ $field->min ?? 0 }}" max="{{ $field->max ?? ($field->type === 'percentage' ? 100 : 365) }}" step="1" @endif
                    @if ($field->type === 'password') autocomplete="new-password" @endif
                >
            @endif

            @if ($field->help && ! in_array($field->type, ['currency', 'image'], true))
                <p class="ag-field__help">{{ __($field->help) }}</p>
            @endif
            @if ($field->type === 'password' && ($configuredSecrets[$field->key] ?? false))
                <p class="ag-field__help">{{ __('admin.settings.secret_configured') }}</p>
                <x-ag.checkbox
                    id="setting-{{ $field->key }}-clear"
                    wire:model="clearSecrets.{{ $field->key }}"
                    :disabled="! $canUpdate"
                    :label="__('admin.settings.secret_clear')"
                />
            @endif
            @error('values.'.$field->key) <p class="ag-field__error" role="alert">{{ $message }}</p> @enderror
        </div>
    @endforeach
    </div>
    </div>

    <footer class="ag-card__footer">
        @if ($canUpdate)
            <button type="submit" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">{{ __('admin.settings.save') }}</button>
        @else
            <p class="ag-field__help" role="status">{{ __('admin.settings.read_only') }}</p>
        @endif
    </footer>
@if ($canUpdate)
    </form>
@else
    </div>
@endif
