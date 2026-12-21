<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light"@if (app(\App\Agovena\Theme\ThemePreview::class)->isActive()) data-ag-preview @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? __('storefront.shop') }} | {{ $siteName ?? __('storefront.shop') }}</title>
    @php
        $seoTitle = trim((string) ($title ?? __('storefront.shop')));
        $seoSiteName = trim((string) ($siteName ?? config('app.name', 'Agovena')));
        $seoDescription = trim((string) ($metaDescription ?? __('storefront.meta_description')));
        $seoPrivateSurface = request()->is(
            'admin', 'admin/*', 'account', 'account/*', 'cart', 'checkout', 'checkout/*',
            'login', 'register', 'password/*', 'two-factor/*',
        );
        $seoRobots = $seoPrivateSurface ? 'noindex, nofollow' : 'index, follow';
        // A page can name its own canonical path (a category passes its full parent path).
        $seoPath = filled($canonicalPath ?? null) ? (string) $canonicalPath : request()->getPathInfo();
        $seoBaseUrl = rtrim((string) config('app.url', request()->getSchemeAndHttpHost()), '/');
        $seoCanonical = $seoPath === '/' || $seoPath === ''
            ? $seoBaseUrl
            : $seoBaseUrl.'/'.ltrim($seoPath, '/');
        $seoStructuredData = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $seoSiteName,
            'url' => $seoCanonical,
        ];
    @endphp
    <meta name="description" content="{{ $seoDescription }}">
    <meta name="robots" content="{{ $seoRobots }}">
    @if (! $seoPrivateSurface)
        <link rel="canonical" href="{{ $seoCanonical }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seoTitle }} | {{ $seoSiteName }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    <meta property="og:site_name" content="{{ $seoSiteName }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $seoTitle }} | {{ $seoSiteName }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <script type="application/ld+json">@json($seoStructuredData)</script>
    <script @cspNonce>
        (function () {
            try {
                var stored = localStorage.getItem('agovena.theme');
                var defaultMode = @js(app(\App\Agovena\Theme\ThemeManager::class)->config()->string('appearance.default_color_mode', 'system'));
                var theme = stored === 'dark' || stored === 'light'
                    ? stored
                    : (defaultMode === 'dark' || defaultMode === 'light'
                        ? defaultMode
                        : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>

    @if (! empty($brandingFaviconUrl))
        <link rel="icon" href="{{ $brandingFaviconUrl }}">
    @endif
    {{-- The page's LCP image (<x-ag.image preload>), before the stylesheet. The small header logo needs no preload. --}}
    @stack('ag-image-preload')
    @php
        $config = $themeConfig ?? null;
        if ($config === null && isset($theme)) {
            $config = app(\App\Agovena\Theme\ThemeManager::class)->config($theme);
        }
        $cssEntry = isset($theme) ? $theme->cssEntry : 'themes/default/resources/css/theme.css';
        $accent = $config?->string('colors.accent', '#155EEF') ?? '#155EEF';
        $accentHover = $config?->string('colors.accent_hover', '#1249C7') ?? '#1249C7';
        $surface = $config?->string('colors.surface', '#ffffff') ?? '#ffffff';
        $bg = $config?->string('colors.background', '#f3f7fe') ?? '#f3f7fe';
        // An unchanged default background follows the brand colour (light tint over the surface); a merchant's own colour is used as is.
        $bgCss = in_array(strtolower($bg), ['#f4f6fa', '#f3f7fe'], true)
            ? 'color-mix(in srgb, '.$accent.' 5%, '.$surface.')'
            : $bg;
        $text = $config?->string('colors.text', '#0f172a') ?? '#0f172a';
        $textMuted = $config?->string('colors.text_muted', '#576780') ?? '#576780';
        $border = $config?->string('colors.border', '#e2e8f0') ?? '#e2e8f0';
        $borderStrong = $config?->string('colors.border_strong', '#cbd5e1') ?? '#cbd5e1';
        $darkAccent = $config?->string('colors.dark_accent', '#60a5fa') ?? '#60a5fa';
        $darkAccentHover = $config?->string('colors.dark_accent_hover', '#93c5fd') ?? '#93c5fd';
        $darkSurface = $config?->string('colors.dark_surface', '#111827') ?? '#111827';
        $darkBackground = $config?->string('colors.dark_background', '#0b1220') ?? '#0b1220';
        $darkText = $config?->string('colors.dark_text', '#f8fafc') ?? '#f8fafc';
        $darkTextMuted = $config?->string('colors.dark_text_muted', '#94a3b8') ?? '#94a3b8';
        $darkBorder = $config?->string('colors.dark_border', '#243044') ?? '#243044';
        $darkBorderStrong = $config?->string('colors.dark_border_strong', '#334155') ?? '#334155';
        $darkSurfaceMuted = \App\Agovena\Theme\SurfaceColours::darkMuted($darkSurface, $darkBorderStrong);
        $perRow = $config?->string('catalog.products_per_row', '4') ?? '4';
        $ratio = $config?->string('catalog.image_ratio', '1/1') ?? '1/1';
    @endphp
    <style>
        :root {
            --theme-custom-light-accent: {{ $accent }};
            --theme-custom-light-accent-hover: {{ $accentHover }};
            --theme-custom-light-surface: {{ $surface }};
            --theme-custom-light-background: {{ $bgCss }};
            --theme-custom-light-text: {{ $text }};
            --theme-custom-light-text-muted: {{ $textMuted }};
            --theme-custom-light-border: {{ $border }};
            --theme-custom-light-border-strong: {{ $borderStrong }};
            --theme-custom-dark-accent: {{ $darkAccent }};
            --theme-custom-dark-accent-hover: {{ $darkAccentHover }};
            @include('theme::partials.accent-fill-tokens', ['mode' => 'light', 'accent' => $accent, 'hover' => $accentHover, 'surface' => $surface, 'background' => $bg])
            @include('theme::partials.accent-fill-tokens', ['mode' => 'dark', 'accent' => $darkAccent, 'hover' => $darkAccentHover, 'surface' => $darkSurface, 'background' => $darkBackground, 'muted' => $darkSurfaceMuted])
            --theme-custom-dark-surface: {{ $darkSurface }};
            --theme-custom-dark-surface-muted: {{ $darkSurfaceMuted }};
            --theme-custom-dark-background: {{ $darkBackground }};
            --theme-custom-dark-text: {{ $darkText }};
            --theme-custom-dark-text-muted: {{ $darkTextMuted }};
            --theme-custom-dark-border: {{ $darkBorder }};
            --theme-custom-dark-border-strong: {{ $darkBorderStrong }};
            --theme-color-accent: {{ $accent }};
            --theme-color-accent-hover: {{ $accentHover }};
            --theme-color-accent-soft: color-mix(in srgb, {{ $accent }} 12%, transparent);
            --theme-products-per-row: {{ $perRow }};
            --theme-card-ratio: {{ $ratio }};
            --theme-focus: 0 0 0 3px color-mix(in srgb, {{ $accent }} 35%, transparent);
        }

        /* Brand surface/bg/text are light-mode only: :root must not override dark tokens */
        :root:not([data-theme="dark"]),
        [data-theme="light"] {
            --theme-color-surface: {{ $surface }};
            --theme-color-bg: {{ $bgCss }};
            --theme-color-text: {{ $text }};
            --theme-color-text-muted: {{ $textMuted }};
            --theme-color-border: {{ $border }};
            --theme-color-border-strong: {{ $borderStrong }};
        }

        [data-theme="dark"] {
            --theme-color-accent: {{ $darkAccent }};
            --theme-color-accent-hover: {{ $darkAccentHover }};
            --theme-color-accent-soft: color-mix(in srgb, {{ $darkAccent }} 16%, transparent);
            --theme-color-surface: {{ $darkSurface }};
            --theme-color-bg: {{ $darkBackground }};
            --theme-color-text: {{ $darkText }};
            --theme-color-ink: {{ $darkText }};
            --theme-color-text-muted: {{ $darkTextMuted }};
            --theme-color-border: {{ $darkBorder }};
            --theme-color-border-strong: {{ $darkBorderStrong }};
            --theme-focus: 0 0 0 3px color-mix(in srgb, {{ $darkAccent }} 40%, transparent);
        }
    </style>
    {{-- Pages whose layout shifts when the body font swaps in push the preload here (partials.font-preload). Preloading it everywhere delays first paint on a slow phone. --}}
    @stack('ag-font-preload')
    @vite([$cssEntry, 'resources/js/storefront.js'])
    @livewireStyles
</head>
<body
    class="store {{ ($config?->bool('header.sticky', true) ?? true) ? 'store--sticky-header' : '' }}"
>
    <a class="store-skip" href="#main">{{ __('storefront.skip_to_content') }}</a>

    @if (! empty($maintenanceNotice))
        @include('theme::partials.maintenance-notice', ['maintenanceNotice' => $maintenanceNotice])
    @endif

    @include('theme::partials.header', ['themeConfig' => $config])

    <main id="main" class="store-main" tabindex="-1">
        @if (session('status'))
            <p class="store-flash" role="status">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p class="store-flash store-flash--error" role="alert">{{ session('error') }}</p>
        @endif
        {{ $slot }}
    </main>

    @include('theme::partials.footer', ['themeConfig' => $config])
    @include('theme::partials.cookie-consent')

    {{-- Livewire with its Alpine where a component needs it, else only the Alpine bundle (theme.json capability livewire-on-demand). --}}
    @livewireScriptsWhenNeeded
    @stack('scripts')
</body>
</html>
