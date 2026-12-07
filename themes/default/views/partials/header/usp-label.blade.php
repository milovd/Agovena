@php
    // In the customizer preview the text is typed in place: the editable part holds exactly the stored text.
    $formatUspLabel = static function (string $text, string $emphasis, string $editAttribute): string {
        // Bold words found in the text stay inside the editable text; otherwise they lead outside it.
        if ($emphasis === '' || mb_stripos($text, $emphasis) !== false || $editAttribute === '') {
            $html = \App\Agovena\Theme\ThemeConfig::emphasizeHtml($text, $emphasis);

            return $editAttribute === '' ? $html : '<span'.$editAttribute.'>'.$html.'</span>';
        }

        return '<strong>'.e($emphasis).'</strong> <span'.$editAttribute.'>'.e($text).'</span>';
    };

    $preview = app(\App\Agovena\Theme\ThemePreview::class);
    $uspIndex = $usp['index'] ?? null;
    $short = $usp['short'] !== '' ? $usp['short'] : $usp['text'];
    $hasShort = $short !== $usp['text'];
    $fullHtml = $formatUspLabel($usp['text'], $usp['emphasis'], is_int($uspIndex) ? $preview->textAttribute('uspItems.'.$uspIndex.'.text', 240) : '');
    $shortHtml = $formatUspLabel($short, $usp['emphasis'], $hasShort && is_int($uspIndex) ? $preview->textAttribute('uspItems.'.$uspIndex.'.short', 120) : '');
@endphp
<span class="store-usp__label">
    <span @class(['store-usp__label-full', 'store-usp__label-full--only' => ! $hasShort])>{!! $fullHtml !!}</span>
    @if ($hasShort)
        <span class="store-usp__label-short" aria-hidden="true">{!! $shortHtml !!}</span>
    @endif
</span>
