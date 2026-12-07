@php
    // In the customizer preview the text is typed in place: the editable part holds exactly the stored text.
    $formatUspLabel = static function (string $text, string $emphasis, string $editAttribute): string {
        if ($emphasis !== '' && str_starts_with(mb_strtolower($text), mb_strtolower($emphasis))) {
            $lead = $editAttribute === '' ? $emphasis : mb_substr($text, 0, mb_strlen($emphasis));
            $html = '<strong>'.e($lead).'</strong>'.e(mb_substr($text, mb_strlen($emphasis)));

            return $editAttribute === '' ? $html : '<span'.$editAttribute.'>'.$html.'</span>';
        }
        $body = $editAttribute === '' ? e($text) : '<span'.$editAttribute.'>'.e($text).'</span>';

        return $emphasis !== '' ? '<strong>'.e($emphasis).'</strong> '.$body : $body;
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
