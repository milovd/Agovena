{{-- Fill, hover fill and readable text colour for surfaces filled with the accent (primary buttons, active navigation).
     Expects $mode (light or dark), $accent and $hover; derived so the text reaches WCAG AA for any brand colour. --}}
@php($fill = \App\Agovena\Theme\AccentColours::button($accent, $hover))
            --theme-custom-{{ $mode }}-accent-fill: {{ $fill['fill'] }};
            --theme-custom-{{ $mode }}-accent-fill-hover: {{ $fill['hover'] }};
            --theme-custom-{{ $mode }}-on-accent: {{ $fill['text'] }};
