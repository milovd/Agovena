<div class="admin-page">
    <x-ag.page-header :heading="__('admin.appearance.themes.title')" :lede="__('admin.appearance.themes.lede')" />

    <x-ag.flash />

    @if (count($themes) > 0)
        <section class="c-theme-grid" aria-label="{{ __('admin.appearance.themes.title') }}">
            @foreach ($themes as $theme)
                @php
                    $isActive = $theme->id === $activeId;
                    $canCustomize = $isActive && auth()->user()?->can('theme.manage');
                @endphp
                <article @class(['c-theme-card', 'c-theme-card--active' => $isActive]) wire:key="theme-{{ $theme->id }}">
                    {{-- The active theme opens in the customizer when its preview is clicked. --}}
                    @if ($canCustomize)
                        <a class="c-theme-card__preview" href="{{ route('admin.appearance.customize') }}" aria-label="{{ __('admin.appearance.themes.customize_named', ['name' => $theme->name]) }}">
                    @else
                        <div class="c-theme-card__preview" aria-hidden="true">
                    @endif
                        @if (app(\App\Agovena\Packages\PackageArtwork::class)->resolve($theme->basePath, $theme->previewReference, themePreview: true))
                            <img src="{{ route('admin.appearance.themes.preview', ['id' => $theme->id]) }}" alt="" loading="lazy" decoding="async">
                        @else
                            <x-ag.icon name="layout-template" :size="40" />
                        @endif
                        @if ($canCustomize)
                            <span class="c-theme-card__hover" aria-hidden="true">
                                <x-ag.icon name="palette" :size="16" />
                                {{ __('admin.appearance.themes.customize') }}
                            </span>
                        @endif
                    @if ($canCustomize)
                        </a>
                    @else
                        </div>
                    @endif
                    <div class="c-theme-card__body">
                        <div class="c-theme-card__top">
                            @php $palette = $palettes[$theme->id] ?? ['colors' => [], 'look' => null]; @endphp
                            <div class="c-theme-card__identity">
                                <div class="c-theme-card__title-row">
                                    <h2 class="c-theme-card__title">{{ $theme->name }}</h2>
                                    @if (count($palette['colors']) === 4)
                                        {{-- The colour preset in use, like the look cards in the customizer. --}}
                                        <span class="c-theme-card__palette" title="{{ $palette['look'] ?? __('admin.appearance.themes.palette_custom') }}">
                                            <span class="c-theme-card__palette-bar" aria-hidden="true">
                                                @foreach ($palette['colors'] as $color)
                                                    @if (\App\Agovena\Theme\ThemeSettingsSchema::isHexColor($color))
                                                        <span style="--palette-swatch: {{ $color }}"></span>
                                                    @endif
                                                @endforeach
                                            </span>
                                            <span class="c-theme-card__palette-label">{{ $palette['look'] ?? __('admin.appearance.themes.palette_custom') }}</span>
                                        </span>
                                    @endif
                                </div>
                                <p class="c-theme-card__version">{{ __('admin.appearance.themes.version') }} {{ $theme->version }}</p>
                            </div>
                            @if ($isActive)
                                <span class="ag-badge ag-badge--success c-theme-card__state">
                                    <span class="c-theme-card__state-dot" aria-hidden="true"></span>
                                    {{ __('admin.appearance.themes.active') }}
                                </span>
                            @else
                                <span class="ag-badge">{{ __('admin.appearance.themes.installed') }}</span>
                            @endif
                        </div>
                        <p class="c-theme-card__description">{{ $theme->description }}</p>
                        @php $fallbackViews ??= []; @endphp
                        @if ($isActive && $fallbackViews !== [])
                            {{-- Pages this Theme does not ship yet render from the Default Theme. --}}
                            <details class="c-theme-card__fallback">
                                <summary>{{ trans_choice('admin.appearance.themes.fallback_notice', count($fallbackViews), ['count' => count($fallbackViews)]) }}</summary>
                                <ul class="c-theme-card__fallback-list">
                                    @foreach ($fallbackViews as $fallbackView)
                                        <li><code>{{ $fallbackView }}</code></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        @can('theme.manage')
                            @if (! $isActive)
                                <div class="c-theme-card__actions">
                                    <button type="button" class="ag-btn ag-btn--secondary" wire:click="activate('{{ $theme->id }}')" wire:confirm="{{ __('admin.appearance.themes.confirm_activate', ['name' => $theme->name]) }}">{{ __('admin.appearance.themes.activate') }}</button>
                                </div>
                            @endif
                        @endcan
                    </div>
                </article>
            @endforeach
        </section>
    @else
        <div class="ag-empty" role="status">
            <p class="ag-empty__title">{{ __('admin.appearance.themes.empty_title') }}</p>
            <p class="ag-empty__text">
                {!! __('admin.appearance.themes.empty_text', [
                    'path' => '<code>themes/{id}</code>',
                    'file' => '<code>theme.json</code>',
                ]) !!}
            </p>
        </div>
    @endif
</div>
