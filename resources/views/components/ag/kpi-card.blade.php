@props(['card'])
@php
    $kind = $card['id'];
    $id = 'dashboard-kpi-'.$kind;
    $trend = $card['trend'];
    $href = $card['href'];
    $late = $card['late'] ?? false;
    $height = \App\Agovena\Admin\KpiVisuals::HEIGHT;
    $trendIcons = ['up' => 'arrow-up-right', 'down' => 'arrow-down-right', 'flat' => 'minus'];
@endphp
<li {{ $attributes->class(['ag-kpi', 'ag-kpi--'.$kind, 'ag-kpi--late' => $late, 'ag-kpi--linked' => $href !== null]) }} data-kpi="{{ $kind }}">
    <div class="ag-kpi__head">
        @if ($late)
            <span class="ag-kpi__attention" aria-hidden="true"></span>
        @endif
        <p class="ag-kpi__label">
            @if ($href)
                {{-- The link's ::after covers the card, so the whole card is the click target and nothing interactive is nested. --}}
                <a class="ag-kpi__link" href="{{ $href }}" aria-describedby="{{ $id }}-summary">{{ $card['label'] }}</a>
            @else
                {{ $card['label'] }}
            @endif
        </p>
        @if ($href)
            <x-ag.icon name="arrow-up-right" :size="16" class="ag-kpi__go" />
        @endif
    </div>

    <p class="ag-kpi__value" data-kpi-value>{{ $card['value'] }}</p>

    <p class="ag-kpi__compare">
        @if ($kind === 'awaiting' && ! $card['empty'])
            <span class="ag-kpi__amount">{{ $card['amount'] }}</span>
            <span class="ag-kpi__vs">{{ __('admin.dashboard.kpi.open_now') }}</span>
        @elseif ($card['empty'] || $trend['kind'] === 'none')
            <span class="ag-kpi__vs">{{ $card['emptyText'] }}</span>
        @else
            @if ($trend['kind'] === 'new')
                <span class="ag-kpi__trend ag-kpi__trend--new">{{ $trend['text'] }}</span>
            @else
                <span class="ag-kpi__trend ag-kpi__trend--{{ $trend['kind'] }}">
                    <x-ag.icon :name="$trendIcons[$trend['kind']]" :size="14" />
                    <span>{{ $trend['text'] }}</span>
                </span>
            @endif
            <span class="ag-kpi__vs">{{ $card['comparison'] }}</span>
        @endif
    </p>

    <div class="ag-kpi__visual">
        @if ($kind === 'revenue')
            @php
                $line = $card['empty'] ? null : \App\Agovena\Admin\KpiVisuals::revenueLine($card['series'], $card['previousSeries']);
            @endphp
            <div class="ag-kpi__plot">
                <svg class="ag-kpi__svg" viewBox="0 0 100 {{ $height }}" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    @if ($line === null)
                        <line class="ag-kpi__baseline" x1="0" x2="100" y1="{{ $height - 1 }}" y2="{{ $height - 1 }}" vector-effect="non-scaling-stroke" />
                    @else
                        <defs>
                            <linearGradient id="{{ $id }}-area" x1="0" y1="0" x2="0" y2="1">
                                <stop class="ag-kpi__stop ag-kpi__stop--top" offset="0" />
                                <stop class="ag-kpi__stop ag-kpi__stop--bottom" offset="1" />
                            </linearGradient>
                        </defs>
                        @if ($line['previous'] !== '')
                            <path class="ag-kpi__previous" d="{{ $line['previous'] }}" vector-effect="non-scaling-stroke" />
                        @endif
                        <path class="ag-kpi__area" d="{{ $line['area'] }}" fill="url(#{{ $id }}-area)" />
                        @if ($line['line'] !== '')
                            <path class="ag-kpi__line" d="{{ $line['line'] }}" vector-effect="non-scaling-stroke" />
                        @endif
                        <path class="ag-kpi__line ag-kpi__line--today" d="{{ $line['today'] }}" vector-effect="non-scaling-stroke" />
                    @endif
                </svg>
                @if ($line !== null)
                    <svg class="ag-kpi__svg ag-kpi__svg--overlay" aria-hidden="true" focusable="false">
                        <circle class="ag-kpi__end" cx="{{ round($line['end']['x'], 2) }}%" cy="{{ round($line['end']['y'], 2) }}" r="4" />
                    </svg>
                @endif
            </div>
            <div class="ag-kpi__caption" aria-hidden="true">
                <span>{{ $card['firstLabel'] }}</span>
                @unless ($card['empty'])
                    <span class="ag-kpi__caption-mid"><span class="ag-kpi__dash"></span>{{ $card['previousLabel'] }}</span>
                @endunless
                <span>{{ $card['lastLabel'] }}</span>
            </div>
        @elseif ($kind === 'orders')
            <svg class="ag-kpi__svg" viewBox="0 0 100 {{ $height }}" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                @foreach (\App\Agovena\Admin\KpiVisuals::bars($card['series']) as $bar)
                    <rect @class(['ag-kpi__bar', 'ag-kpi__bar--zero' => $bar['zero'], 'ag-kpi__bar--today' => $bar['today'] && ! $bar['zero']]) x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $bar['height'] }}" />
                @endforeach
            </svg>
            <div class="ag-kpi__caption" aria-hidden="true">
                <span>{{ $card['firstLabel'] }}</span>
                @if ($card['busiestText'])
                    <span class="ag-kpi__caption-mid">{{ $card['busiestText'] }}</span>
                @endif
                <span>{{ $card['lastLabel'] }}</span>
            </div>
        @elseif ($kind === 'customers')
            @php($dots = \App\Agovena\Admin\KpiVisuals::dots($card['series'], $card['stacked']))
            <svg class="ag-kpi__svg ag-kpi__svg--dots" aria-hidden="true" focusable="false">
                @foreach ($dots['zeros'] as $x)
                    <circle class="ag-kpi__dot ag-kpi__dot--zero" cx="{{ $x }}%" cy="{{ $height - 1.5 }}" r="1.5" />
                @endforeach
                @foreach ($dots['stems'] as $stem)
                    <line class="ag-kpi__stem" x1="{{ $stem['x'] }}%" x2="{{ $stem['x'] }}%" y1="{{ $stem['y1'] }}" y2="{{ $stem['y2'] }}" />
                @endforeach
                @foreach ($dots['dots'] as $dot)
                    <circle @class(['ag-kpi__dot', 'ag-kpi__dot--today' => $dot['today']]) cx="{{ $dot['x'] }}%" cy="{{ $dot['y'] }}" r="3" />
                @endforeach
            </svg>
            <div class="ag-kpi__caption" aria-hidden="true">
                <span>{{ $card['firstLabel'] }}</span>
                @unless ($card['empty'])
                    <span class="ag-kpi__caption-mid">
                        <span class="ag-kpi__key-dot"></span>
                        {{ $card['stacked'] ? __('admin.dashboard.kpi.one_customer') : __($card['bucket'] === 'week' ? 'admin.dashboard.kpi.per_week' : 'admin.dashboard.kpi.per_day') }}
                    </span>
                @endunless
                <span>{{ $card['lastLabel'] }}</span>
            </div>
        @else
            @php($shares = \App\Agovena\Admin\KpiVisuals::ageShares($card['buckets']))
            <svg class="ag-kpi__age-bar" aria-hidden="true" focusable="false">
                @if ($shares === [])
                    <rect class="ag-kpi__age ag-kpi__age--none" x="0" y="0" width="100%" height="8" />
                @else
                    @php($offset = 0.0)
                    @foreach ($shares as $bucket => $share)
                        <rect class="ag-kpi__age ag-kpi__age--{{ $bucket }}" x="{{ $offset }}%" y="0" width="{{ $share }}%" height="8" />
                        @php($offset += $share)
                    @endforeach
                @endif
            </svg>
            <ul class="ag-kpi__ages" aria-hidden="true">
                @foreach (['under_day', 'one_to_three', 'over_three'] as $bucket)
                    <li class="ag-kpi__age-row ag-kpi__age-row--{{ $bucket }}" @if ($card['buckets'][$bucket] === 0) data-zero @endif>
                        <span class="ag-kpi__age-dot"></span>
                        <span class="ag-kpi__age-label">{{ __('admin.dashboard.kpi.age.'.$bucket) }}</span>
                        <span class="ag-kpi__age-count">{{ number_format($card['buckets'][$bucket]) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($card['buckets']['over_three'] > 0)
                <p class="ag-kpi__late-note" aria-hidden="true">{{ __('admin.dashboard.kpi.over_three_note', ['count' => number_format($card['buckets']['over_three'])]) }}</p>
            @endif
        @endif
    </div>

    <p id="{{ $id }}-summary" class="visually-hidden" data-kpi-summary>{{ $card['summary'] }}</p>
</li>
