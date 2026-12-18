{{-- Per colour mode: fill, hover fill and readable text colour for surfaces filled with the accent (primary buttons, active
     navigation), and the accent as a text colour on the page (links, outline buttons, eyebrows).
     Expects $mode (light or dark), $accent, $hover, $surface and $background, and for dark the muted surface as $muted.
     Text on a fill is white (the fill is deepened when white would not read), dark only on a very light brand colour. --}}
@php
    $fill = \App\Agovena\Theme\AccentColours::button($accent, $hover);
    // The default light page colour is a brand tint over the surface (see the layout); text must read on that tint too.
    $pageBackground = $mode === 'light' && in_array(strtolower($background), ['#f4f6fa', '#f3f7fe'], true)
        ? \App\Agovena\Theme\AccentColours::mix($accent, $surface, 0.05)
        : $background;
    $dark = $mode === 'dark';
    // The muted surface (search field, order cards, table heads) is a separate step in dark; in light it is a tint of the accent, which the derivation already covers.
    $also = $dark ? [$muted ?? \App\Agovena\Theme\SurfaceColours::DEFAULT_DARK_MUTED] : [];
    $accentText = \App\Agovena\Theme\AccentColours::text($accent, $surface, $pageBackground, $dark, $also);
    $accentTextHover = \App\Agovena\Theme\AccentColours::text($hover, $surface, $pageBackground, $dark, $also);
@endphp
            --theme-custom-{{ $mode }}-accent-fill: {{ $fill['fill'] }};
            --theme-custom-{{ $mode }}-accent-fill-hover: {{ $fill['hover'] }};
            --theme-custom-{{ $mode }}-on-accent: {{ $fill['text'] }};
            --theme-custom-{{ $mode }}-accent-text: {{ $accentText }};
            --theme-custom-{{ $mode }}-accent-text-hover: {{ $accentTextHover }};
