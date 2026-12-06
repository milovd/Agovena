@php
    use Illuminate\Support\Facades\Lang;

    $translate = static fn (?string $value): ?string => $value === null ? null : (Lang::has($value) ? __($value) : $value);
    $sectionIcons = [
        'hero' => 'image',
        'featured_products' => 'package',
        'featured_categories' => 'folders',
        'promo_split' => 'gift',
        'rich_text' => 'file-text',
        'highlights' => 'sparkles',
        'faq' => 'help-circle',
        'trust_strip' => 'shield',
    ];
    $sectionLabel = static function (?string $type): string {
        $key = $type ? 'admin.appearance.customize.sections.types.'.$type : null;

        return $key && Lang::has($key) ? __($key) : ($type ?? __('admin.appearance.customize.sections.fallback'));
    };
    $tabIcons = ['homepage' => 'layout-template', 'header' => 'panel-top', 'storefront' => 'panel-bottom', 'design' => 'palette'];
    $devices = ['desktop' => 'monitor', 'tablet' => 'tablet', 'mobile' => 'smartphone'];
@endphp

<div
    class="admin-page theme-editor"
    x-data="agCustomizer" x-bind:data-pane="pane"
    data-selected-section="{{ $selectedSection }}"
    data-device="{{ $device }}"
    data-dirty="{{ $dirty ? '1' : '0' }}"
>
    <header class="theme-editor__bar">
        <div class="theme-editor__identity">
            <a class="ag-icon-btn" href="{{ route('admin.appearance.themes') }}" title="{{ __('admin.appearance.themes.title') }}" aria-label="{{ __('admin.appearance.themes.title') }}">
                <x-ag.icon name="arrow-left" :size="18" />
            </a>
            <div class="theme-editor__titles">
                <h1 class="admin-page__heading">{{ __('admin.appearance.customize.title') }}</h1>
                <p class="theme-editor__theme">{{ $theme->name }}</p>
            </div>
            <span class="theme-editor__status" role="status" title="{{ $dirty ? __('admin.appearance.customize.unsaved') : __('admin.appearance.customize.all_saved') }}">
                @if ($dirty)
                    <span class="theme-editor__status-dot theme-editor__status-dot--dirty" aria-hidden="true"></span>
                    {{ __('admin.appearance.customize.unsaved') }}
                @else
                    <span class="theme-editor__status-dot" aria-hidden="true"></span>
                    {{ __('admin.appearance.customize.all_saved') }}
                @endif
            </span>
        </div>

        <div class="theme-editor__center">
        @if (count($locales) > 1)
            <label class="theme-editor__locales">
                <x-ag.icon name="globe" :size="15" />
                <span class="ag-visually-hidden">{{ __('admin.appearance.customize.language_aria') }}</span>
                <select class="theme-editor__locale-select" wire:change="switchLocale($event.target.value)" data-locale-select>
                    @foreach ($locales as $code => $label)
                        <option value="{{ $code }}" @selected($locale === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <div class="theme-editor__devices" role="group" aria-label="{{ __('admin.appearance.customize.device_aria') }}">
            @foreach ($devices as $deviceKey => $deviceIcon)
                <button
                    type="button"
                    @class(['theme-editor__device-btn', 'is-active' => $device === $deviceKey])
                    wire:click="setDevice('{{ $deviceKey }}')"
                    aria-pressed="{{ $device === $deviceKey ? 'true' : 'false' }}"
                    title="{{ __('admin.appearance.customize.devices.'.$deviceKey) }}"
                    aria-label="{{ __('admin.appearance.customize.devices.'.$deviceKey) }}"
                >
                    <x-ag.icon :name="$deviceIcon" :size="17" />
                </button>
            @endforeach
        </div>
        </div>

        <div class="theme-editor__actions">
            <a class="ag-btn ag-btn--secondary" href="{{ route('storefront.home') }}" target="_blank" rel="noopener">
                <x-ag.icon name="external-link" :size="16" />
                <span>{{ __('admin.appearance.customize.view_store') }}</span>
            </a>
            <button type="submit" form="theme-editor-form" class="ag-btn ag-btn--primary" wire:loading.attr="disabled" wire:target="save">
                <x-ag.icon name="check" :size="16" />
                <span class="theme-editor__save-long">{{ __('admin.appearance.customize.save') }}</span>
                <span class="theme-editor__save-short">{{ __('common.save') }}</span>
            </button>
        </div>
    </header>

    @if (session('status'))
        <p class="ag-alert ag-alert--success theme-editor__flash" role="status">{{ session('status') }}</p>
    @endif

    <div class="theme-editor__panes" role="group" aria-label="{{ __('admin.appearance.customize.pane_aria') }}">
        <button type="button" class="theme-editor__pane-btn" x-on:click="showEdit" x-bind:aria-pressed="pane === 'edit'">
            <x-ag.icon name="pencil" :size="15" />
            <span>{{ __('admin.appearance.customize.pane_edit') }}</span>
        </button>
        <button type="button" class="theme-editor__pane-btn" x-on:click="showPreview" x-bind:aria-pressed="pane === 'preview'">
            <x-ag.icon name="eye" :size="15" />
            <span>{{ __('admin.appearance.customize.pane_preview') }}</span>
        </button>
    </div>

    <div class="theme-editor__body">
        <form id="theme-editor-form" class="theme-editor__panel" wire:submit="save" aria-label="{{ __('admin.appearance.customize.navigation_aria') }}">
            <nav class="theme-editor__tabs" aria-label="{{ __('admin.appearance.customize.navigation_aria') }}">
                @foreach ($tabs as $tabKey => $tabLabel)
                    <button
                        type="button"
                        @class(['theme-editor__tab', 'is-active' => $tab === $tabKey])
                        wire:click="$set('tab', '{{ $tabKey }}')"
                        aria-current="{{ $tab === $tabKey ? 'page' : 'false' }}"
                    >
                        <x-ag.icon :name="$tabIcons[$tabKey] ?? 'settings'" :size="16" />
                        <span>{{ $tabLabel }}</span>
                    </button>
                @endforeach
            </nav>

            @if (count($locales) > 1 && $tab !== 'design')
                <p class="theme-editor__locale-note">
                    <x-ag.icon name="globe" :size="14" />
                    <span>{{ __('admin.appearance.customize.locale_note', ['language' => $locales[$locale] ?? strtoupper($locale)]) }}</span>
                </p>
            @endif
            <div class="theme-editor__scroll">
                @if ($tab === 'homepage')
                    @include('livewire.admin.appearance.partials.customize-sections')
                @else
                    @include('livewire.admin.appearance.partials.customize-settings')
                @endif
            </div>
        </form>

        <section class="theme-editor__stage" aria-label="{{ __('admin.appearance.customize.preview_aria') }}">
            <div class="theme-editor__device theme-editor__device--{{ $device }}">
                <div class="theme-editor__chrome" aria-hidden="true">
                    <span class="theme-editor__dots"><i></i><i></i><i></i></span>
                    <span class="theme-editor__url">
                        <x-ag.icon name="lock" :size="12" />
                        {{ parse_url(url('/'), PHP_URL_HOST) }}
                    </span>
                    <span class="theme-editor__spinner" x-show="loading"></span>
                </div>
                <div class="theme-editor__frame" wire:ignore>
                    <iframe x-ref="frame" src="{{ $previewUrl }}" title="{{ __('admin.appearance.customize.preview_title') }}"></iframe>
                </div>
            </div>
            <p class="theme-editor__hint">
                <x-ag.icon name="type" :size="14" />
                {{ __('admin.appearance.customize.preview_hint') }}
            </p>
        </section>
    </div>
</div>
