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
    $tabIcons = ['homepage' => 'layout-template', 'header' => 'panel-top', 'storefront' => 'panel-bottom', 'design' => 'palette', 'texts' => 'type'];
    $devices = ['desktop' => 'monitor', 'tablet' => 'tablet', 'mobile' => 'smartphone'];
    $previewAreas = ['store' => 'store', 'admin' => 'layout-dashboard'];
@endphp

<div
    class="admin-page theme-editor"
    x-data="agCustomizer" x-bind:data-pane="pane"
    data-selected-section="{{ $selectedSection }}"
    data-device="{{ $device }}"
    data-preview-area="{{ $previewArea }}"
    data-preview-url="{{ $previewUrl }}"
    data-texts-editor
    data-dirty="{{ $dirty ? '1' : '0' }}"
>
    <header class="theme-editor__bar">
        <div class="theme-editor__identity">
            <div class="theme-editor__titles">
                {{-- Same breadcrumb as other sub pages: Overview, parent, current. --}}
                <x-ag.breadcrumbs :items="[
                    ['label' => __('admin.nav_groups.overview'), 'url' => route('admin.dashboard')],
                    ['label' => __('admin.appearance.themes.title'), 'url' => route('admin.appearance.themes')],
                    ['label' => $theme->name],
                ]" />
                <div class="admin-page__back">
                    <x-ag.back :href="route('admin.appearance.themes')" :label="__('admin.appearance.themes.title')" />
                </div>
                <div class="theme-editor__title-row">
                    <h1 class="admin-page__heading">{{ __('admin.appearance.customize.title') }}</h1>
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
            </div>
        </div>

        <div class="theme-editor__center">
        @if (count($locales) > 1)
            <div class="ag-menu theme-editor__locales" x-data="agDisclosure" @keydown.escape.window="close(true)" @click.outside="close()" data-locale-menu>
                <button type="button" class="ag-btn ag-btn--secondary theme-editor__locale-trigger" @click="toggle()" :aria-expanded="open.toString()" aria-controls="customizer-locale-menu" aria-haspopup="menu" title="{{ __('admin.appearance.customize.language_aria') }}">
                    <x-ag.flag :code="$locale" :width="18" />
                    <span>{{ $locales[$locale] ?? strtoupper($locale) }}</span>
                    <x-ag.icon name="chevron-down" :size="14" />
                </button>
                <div id="customizer-locale-menu" class="ag-menu__panel theme-editor__locale-menu" x-show="open" x-cloak role="menu" aria-label="{{ __('admin.appearance.customize.language_aria') }}">
                    @foreach ($locales as $code => $label)
                        <button type="button" class="ag-menu__item" role="menuitemradio" aria-checked="{{ $locale === $code ? 'true' : 'false' }}" wire:click="switchLocale('{{ $code }}')" @click="close()">
                            <x-ag.flag :code="$code" :width="18" />
                            <span>{{ $label }}</span>
                            @if ($locale === $code)
                                <span class="theme-editor__locale-check"><x-ag.icon name="check" :size="14" /></span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="theme-editor__areas" role="group" aria-label="{{ __('admin.appearance.customize.preview_area_aria') }}">
            @foreach ($previewAreas as $areaKey => $areaIcon)
                <button
                    type="button"
                    @class(['theme-editor__area-btn', 'is-active' => $previewArea === $areaKey])
                    wire:click="setPreviewArea('{{ $areaKey }}')"
                    aria-pressed="{{ $previewArea === $areaKey ? 'true' : 'false' }}"
                    title="{{ __('admin.appearance.customize.preview_areas.'.$areaKey.'_title') }}"
                >
                    <x-ag.icon :name="$areaIcon" :size="16" />
                    <span>{{ __('admin.appearance.customize.preview_areas.'.$areaKey) }}</span>
                </button>
            @endforeach
        </div>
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
            <a class="ag-btn ag-btn--secondary theme-editor__view-store" href="{{ route('storefront.home') }}" target="_blank" rel="noopener" title="{{ __('admin.appearance.customize.view_store') }}">
                <x-ag.icon name="external-link" :size="16" />
                <span class="theme-editor__view-store-label">{{ __('admin.appearance.customize.view_store') }}</span>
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
            <nav class="theme-editor__tabs" aria-label="{{ __('admin.appearance.customize.navigation_aria') }}" style="--tab-count: {{ count($tabs) }}">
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
                @elseif ($tab === 'texts')
                    @include('livewire.admin.appearance.partials.customize-texts')
                @else
                    @include('livewire.admin.appearance.partials.customize-settings')
                @endif
            </div>
        </form>

        <section class="theme-editor__stage" aria-label="{{ __('admin.appearance.customize.preview_aria') }}">
            <div class="theme-editor__device" data-mode="{{ $device }}" x-ref="device" wire:ignore>
                <span class="theme-editor__camera" aria-hidden="true"></span>
                <span class="theme-editor__statusbar" aria-hidden="true">
                    <span class="theme-editor__clock">9:41</span>
                    <span class="theme-editor__status-icons">
                        <svg width="18" height="12" viewBox="0 0 18 12" fill="currentColor"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5.5" width="3" height="6.5" rx="1"/><rect x="10" y="3" width="3" height="9" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>
                        <svg width="16" height="12" viewBox="0 0 16 12" fill="currentColor"><path d="M8 2.6c2.3 0 4.4.9 6 2.4l1.2-1.2A10.3 10.3 0 0 0 8 .9 10.3 10.3 0 0 0 .8 3.8L2 5c1.6-1.5 3.7-2.4 6-2.4Z"/><path d="M8 6.1c1.3 0 2.5.5 3.4 1.3l1.2-1.2A6.6 6.6 0 0 0 8 4.4c-1.8 0-3.4.7-4.6 1.8l1.2 1.2C5.5 6.6 6.7 6.1 8 6.1Z"/><path d="M8 9.4 9.9 11.3 8 12l-1.9-.7L8 9.4Z" transform="translate(0 -1.6)"/><circle cx="8" cy="10.2" r="1.6"/></svg>
                        <svg width="27" height="13" viewBox="0 0 27 13" fill="none"><rect x="0.5" y="0.5" width="23" height="12" rx="3.8" stroke="currentColor" opacity="0.4"/><rect x="2" y="2" width="20" height="9" rx="2.5" fill="currentColor"/><path d="M25 4.5v4c.8-.3 1.4-1.1 1.4-2s-.6-1.7-1.4-2Z" fill="currentColor" opacity="0.45"/></svg>
                    </span>
                </span>
                <div class="theme-editor__chrome" aria-hidden="true">
                    <span class="theme-editor__dots"><i></i><i></i><i></i></span>
                    <span class="theme-editor__url">
                        <x-ag.icon name="lock" :size="12" />
                        {{ parse_url(url('/'), PHP_URL_HOST) }}
                    </span>
                    <span class="theme-editor__spinner" x-show="loading"></span>
                </div>
                <div class="theme-editor__frame">
                    <iframe x-ref="frame" src="{{ $previewUrl }}" title="{{ __('admin.appearance.customize.preview_title') }}"></iframe>
                </div>
            </div>
            <p class="theme-editor__hint">
                @if ($previewArea === 'admin')
                    <x-ag.icon name="palette" :size="14" />
                    {{ __('admin.appearance.customize.preview_hint_admin') }}
                @else
                    <x-ag.icon name="type" :size="14" />
                    {{ __('admin.appearance.customize.preview_hint') }}
                @endif
            </p>
        </section>
    </div>
</div>
