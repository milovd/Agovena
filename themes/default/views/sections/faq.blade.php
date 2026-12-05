@php
    $items = array_key_exists('items', $section) && is_array($section['items'])
        ? $section['items']
        : (is_array(__('storefront.faq.defaults')) ? __('storefront.faq.defaults') : []);
    $title = ($section['title'] ?? '') !== '' ? $section['title'] : __('storefront.faq.title');
@endphp
@if ($items !== [])
{{-- Native details/summary: works without JavaScript and keeps keyboard and screen reader behavior. --}}
<section class="store-section store-faq" aria-labelledby="faq-heading">
    <h2 id="faq-heading" class="store-faq__title" @previewEdit($sectionIndex ?? null, 'title')>{{ $title }}</h2>
    <div class="store-faq__list">
        @php $customItems = array_key_exists('items', $section); @endphp
        @foreach ($items as $itemIndex => $item)
            <details class="store-faq__item">
                <summary class="store-faq__question">
                    <span class="store-faq__question-text" @if ($customItems) @previewEdit($sectionIndex ?? null, 'items.'.$itemIndex.'.question') @endif>{{ $item['question'] ?? '' }}</span>
                    <span class="store-faq__icon" aria-hidden="true"></span>
                </summary>
                @if (($item['answer'] ?? '') !== '')
                    <div class="store-faq__answer">
                        <p @if ($customItems) @previewEdit($sectionIndex ?? null, 'items.'.$itemIndex.'.answer') @endif>{{ $item['answer'] }}</p>
                    </div>
                @endif
            </details>
        @endforeach
    </div>
</section>
@endif
