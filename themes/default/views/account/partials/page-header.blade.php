{{--
    The header of every /account page: breadcrumb trail, optional back link and the header card.
    Core pages and Module pages rendered through this Theme all use it, so the area keeps one pattern.

    Parameters:
      trail    list of ['label' => ..., 'url' => ...] after the Overview root; the last one is the current page
      title    the h1
      lede     one line under the title (optional)
      icon     icon name for the card (optional)
      back     ['label' => ..., 'url' => ...] back link above the card (optional); a detail page without one
               gets a link to its parent in the trail
      headingId  id of the h1 when the section labels itself with it (optional)
    Slot `aside` (via @component) is placed at the end of the card: a status, a balance or an action.
--}}
@php
    $headerTrail = array_merge(
        [['label' => __('customer.account.nav_overview'), 'url' => route('customer.account')]],
        $trail ?? [],
    );
@endphp

@php
    $parent = count($headerTrail) > 2 ? $headerTrail[count($headerTrail) - 2] : null;
    $backLink = $back ?? ($parent !== null && filled($parent['url'] ?? null)
        ? ['label' => __('customer.account.back_to', ['page' => $parent['label']]), 'url' => $parent['url']]
        : null);
@endphp

@include('theme::account.partials.breadcrumbs', ['items' => $headerTrail, 'back' => $backLink])

<header class="store-support-hero store-support-hero--compact">
    <div class="store-support-hero__copy">
        @if (! empty($icon))
            <span class="store-support-hero__icon" aria-hidden="true">
                <x-ag.icon :name="$icon" :size="22" />
            </span>
        @endif
        <div>
            <h1 @if (! empty($headingId)) id="{{ $headingId }}" @endif class="store-support-hero__title">{{ $title }}</h1>
            @if (filled($lede ?? null))
                <p class="store-support-hero__lede">{{ $lede }}</p>
            @endif
        </div>
    </div>
    @isset($aside)
        <div class="store-support-hero__aside">{{ $aside }}</div>
    @endisset
</header>
