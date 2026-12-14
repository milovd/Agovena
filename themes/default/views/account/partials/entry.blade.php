{{--
    One record in an /account list: the same card for invoices, domains, servers, tickets, downloads and the rest.
    The record sits on the left; the amount, date and action sit in a fixed place on the right at every width,
    so a short value never sits beside the title while a longer one drops under it.

    Parameters:
      title       the record name (required)
      meta        list of plain lines under the title (optional)
      status      status label (optional)
      tone        'success' | 'warning' | 'muted' for the status colour (optional, default warning)
      url         where the record opens; the chevron is its link and the whole card follows it (optional)
      linkLabel   screen reader text of that link (required with url)
      icon        icon of the link, chevron-right unless the action is something else, like a download (optional)
      amount      bold value at the end, usually money (optional)
      endText     muted value at the end, usually a date or a short state (optional)
      extra       HtmlString placed under the meta lines, for example a revealed code (optional)
--}}
@php
    $entryTone = match ($tone ?? 'warning') {
        'success' => 'is-success',
        'muted' => 'is-muted',
        default => 'is-warning',
    };
@endphp
<article class="store-account-entry" role="listitem">
    <div class="store-account-entry__body">
        <p class="store-account-entry__title">{{ $title }}</p>
        @foreach (array_filter($meta ?? [], fn ($line) => filled($line)) as $line)
            <p class="store-account-entry__meta">{{ $line }}</p>
        @endforeach
        @if (filled($status ?? null))
            <p class="store-order-card__status {{ $entryTone }}">{{ $status }}</p>
        @endif
        @if (isset($extra))
            {{ $extra }}
        @endif
    </div>
    @if (filled($amount ?? null) || filled($endText ?? null) || filled($url ?? null))
        <div class="store-account-entry__end">
            @if (filled($amount ?? null))
                <strong class="store-account-entry__amount">{{ $amount }}</strong>
            @endif
            @if (filled($endText ?? null))
                <span class="store-account-entry__note">{{ $endText }}</span>
            @endif
            @if (filled($url ?? null))
                <a class="store-account-entry__action" href="{{ $url }}">
                    <x-ag.icon :name="$icon ?? 'chevron-right'" :size="16" />
                    <span class="visually-hidden">{{ $linkLabel }}</span>
                </a>
            @endif
        </div>
    @endif
</article>
