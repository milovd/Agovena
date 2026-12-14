@php
    $supportTicketCount = $supportTicketCount ?? 0;
    $supportTickets = $supportTickets ?? collect();
    $supportTicketsAvailable = $supportTicketsAvailable ?? false;
    $activeUserCount = $activeUserCount ?? 0;
    $activeUsers = $activeUsers ?? [];
    $activeUsersAvailable = $activeUsersAvailable ?? false;
    $activeUsersHasMore = $activeUsersHasMore ?? false;
@endphp

<section class="admin-dashboard" aria-label="{{ __('admin.dashboard.aria') }}">
    <x-ag.page-header :heading="__('admin.dashboard.heading')" :lede="__('admin.dashboard.lede')" />

    @if ($gettingStarted !== [])
        @php
            $gettingStartedTotal = count($gettingStarted);
            $gettingStartedDone = collect($gettingStarted)->where('done', true)->count();
        @endphp
        <section
            class="ag-checklist"
            x-data="agDisclosure"
            :class="{ 'ag-checklist--open': open }"
            aria-labelledby="getting-started-heading"
        >
            <header class="ag-checklist__header">
                <button
                    type="button"
                    class="ag-checklist__toggle"
                    @click="toggle()"
                    :aria-expanded="open.toString()"
                    aria-controls="getting-started-items"
                >
                    <span class="ag-checklist__toggle-icon" aria-hidden="true">
                        <x-ag.icon name="chevron-down" :size="16" />
                    </span>
                    <x-ag.icon-tile name="file-text" tone="blue" />
                    <span class="ag-checklist__toggle-text">
                        <span id="getting-started-heading" class="ag-checklist__title">{{ __('admin.dashboard.getting_started.title') }}</span>
                        <span class="ag-checklist__progress">{{ __('admin.dashboard.getting_started.progress', ['done' => $gettingStartedDone, 'total' => $gettingStartedTotal]) }}</span>
                    </span>
                </button>
                @can('settings.update')
                    <button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" wire:click="dismissGettingStarted">
                        {{ __('admin.dashboard.getting_started.dismiss') }}
                    </button>
                @endcan
            </header>
            <ul id="getting-started-items" class="ag-checklist__items" role="list" x-show="open" x-cloak>
                @foreach ($gettingStarted as $item)
                    <li class="ag-checklist__item @if ($item->done) ag-checklist__item--done @endif" wire:key="getting-started-{{ $item->id }}">
                        <span class="ag-checklist__status" aria-hidden="true">
                            <x-ag.icon :name="$item->done ? 'check' : 'circle'" :size="17" />
                        </span>
                        <span class="ag-checklist__content">
                            {{-- One link per row: its ::after covers the whole row, so the row is the click target and nothing interactive is nested. --}}
                            <a class="ag-checklist__link" href="{{ $item->href }}" @if ($item->descriptionKey) aria-describedby="getting-started-{{ $item->id }}-description" @endif>
                                <span class="ag-checklist__item-title">{{ __($item->labelKey) }}</span>
                                @if ($item->done)
                                    <span class="visually-hidden">({{ __('admin.dashboard.getting_started.done') }})</span>
                                @endif
                            </a>
                            @if ($item->descriptionKey)
                                <span id="getting-started-{{ $item->id }}-description" class="ag-checklist__description">{{ __($item->descriptionKey) }}</span>
                            @endif
                        </span>
                        <span class="ag-checklist__go" aria-hidden="true">
                            <x-ag.icon name="chevron-right" :size="17" />
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @php
        $metricAppearance = [
            'revenue' => ['icon' => 'coins', 'tone' => 'emerald'],
            'orders' => ['icon' => 'shopping-bag', 'tone' => 'blue'],
            'customers' => ['icon' => 'users', 'tone' => 'violet'],
            'aov' => ['icon' => 'banknote', 'tone' => 'amber'],
            'products' => ['icon' => 'package', 'tone' => 'indigo'],
            'services' => ['icon' => 'server', 'tone' => 'cyan'],
        ];
    @endphp
    <div class="ag-metrics" role="list">
        @foreach ($metrics as $metric)
            <x-ag.metric-card
                wire:key="metric-{{ $metric['id'] }}"
                :label="$metric['label']"
                :value="$metric['value']"
                :hint="$metric['hint']"
                :href="$metric['href']"
                :link-label="__('admin.dashboard.view_details')"
                :icon="$metricAppearance[$metric['id']]['icon'] ?? 'package'"
                :tone="$metricAppearance[$metric['id']]['tone'] ?? 'blue'"
            />
        @endforeach
    </div>

    <div class="ag-dashboard-grid">
        <div class="ag-dashboard-stack">
            <section
                class="ag-chart-card"
                wire:key="dashboard-chart-{{ $chartRange }}-{{ $chartType }}"
                aria-labelledby="dashboard-chart-title"
                x-data="agChart"
                data-chart-config="{{ json_encode([
                    'type' => $chartType,
                    'variant' => 'interactive',
                    'showLegend' => false,
                    'animate' => false,
                    'dualAxis' => true,
                    'currency' => $revenueSeries['currency'],
                    'currencyPrecision' => $revenueSeries['precision'],
                    'labels' => $revenueSeries['labels'],
                    'dates' => $revenueSeries['dates'] ?? [],
                    'dateEnds' => ($revenueSeries['bucket'] ?? 'day') === 'week' ? $revenueSeries['date_ends'] : [],
                    'axisLabels' => [
                        'revenue' => __('admin.dashboard.charts.revenue_axis'),
                        'orders' => __('admin.dashboard.charts.orders_axis'),
                    ],
                    'datasets' => [
                        [
                            'type' => $chartType,
                            'label' => __('admin.dashboard.charts.revenue'),
                            'data' => $revenueSeries['values'],
                            'yAxisID' => 'y',
                            'borderColor' => 'var(--ag-color-chart-1)',
                            'backgroundColor' => 'var(--ag-color-chart-1)',
                            'barBackgroundColor' => 'var(--ag-color-chart-1)',
                            'barBorderColor' => 'var(--ag-color-chart-1)',
                            'pointBackgroundColor' => 'var(--ag-color-chart-1)',
                            'fill' => false,
                            'tension' => 0,
                            'borderWidth' => 2.5,
                            'pointMarkerRadius' => 3,
                            'pointHoverRadius' => 5,
                            'pointHitRadius' => 10,
                            'pointHoverBackgroundColor' => 'var(--ag-color-chart-1)',
                        ],
                        [
                            'type' => $chartType,
                            'label' => __('admin.dashboard.charts.orders'),
                            'data' => $orderSeries['values'],
                            'yAxisID' => 'y1',
                            'borderColor' => 'var(--ag-color-chart-4)',
                            'backgroundColor' => 'var(--ag-color-chart-4)',
                            'barBackgroundColor' => 'var(--ag-color-chart-4)',
                            'barBorderColor' => 'var(--ag-color-chart-4)',
                            'pointBackgroundColor' => 'var(--ag-color-chart-4)',
                            'fill' => false,
                            'tension' => 0,
                            'borderWidth' => 2.5,
                            'pointMarkerRadius' => 3,
                            'pointHoverRadius' => 5,
                            'pointHitRadius' => 10,
                            'pointHoverBackgroundColor' => 'var(--ag-color-chart-4)',
                        ],
                    ],
                ]) }}"
            >
                <header class="ag-chart-card__header">
                    <div class="ag-chart-card__heading">
                        <x-ag.icon name="layout-dashboard" :size="18" />
                        <div>
                            <p class="ag-chart-card__eyebrow">{{ __('admin.dashboard.charts.eyebrow') }}</p>
                            <h2 id="dashboard-chart-title" class="ag-chart-card__title">{{ __('admin.dashboard.charts.overview') }}</h2>
                            <p class="ag-chart-card__lede">{{ __('admin.dashboard.charts.overview_lede') }}</p>
                        </div>
                    </div>
                    <div class="ag-chart-card__toolbar">
                        <div class="ag-chart-control">
                            <span id="dashboard-chart-range-label" class="ag-chart-control__label">{{ __('admin.dashboard.charts.range_label') }}</span>
                            <div class="ag-tabs" role="group" aria-labelledby="dashboard-chart-range-label">
                                @foreach ($chartRanges as $range => $label)
                                    <button
                                        type="button"
                                        class="ag-tabs__tab @if ((string) $chartRange === (string) $range) ag-tabs__tab--active @endif"
                                        aria-pressed="{{ (string) $chartRange === (string) $range ? 'true' : 'false' }}"
                                        wire:click="setChartRange('{{ $range }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="setChartRange"
                                    >
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <div class="ag-chart-control">
                            <label class="ag-chart-control__label" for="dashboard-chart-type">{{ __('admin.dashboard.charts.type_label') }}</label>
                            <select
                                id="dashboard-chart-type"
                                class="ag-select"
                                wire:model.live="chartType"
                                wire:loading.attr="disabled"
                            >
                                @foreach ($chartTypes as $type => $label)
                                    <option value="{{ $type }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </header>
                @if (array_sum($revenueSeries['values']) === 0 && array_sum($orderSeries['values']) === 0)
                    <div class="ag-empty" role="status">
                        <p class="ag-empty__title">{{ __('admin.dashboard.charts.empty_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.dashboard.charts.empty_overview') }}</p>
                    </div>
                @else
                    @php
                        $chartMoneyFormatter = new \App\Support\LocalizedCurrencyFormatter(app()->getLocale(), $revenueSeries['currency'], $revenueSeries['precision']);
                    @endphp
                    <ul class="ag-chart-card__legend" role="list">
                        <li class="ag-chart-card__legend-item">
                            <span class="ag-chart-card__legend-dot ag-chart-card__legend-dot--chart-1" aria-hidden="true"></span>
                            {{ __('admin.dashboard.charts.revenue') }}
                        </li>
                        <li class="ag-chart-card__legend-item">
                            <span class="ag-chart-card__legend-dot ag-chart-card__legend-dot--chart-4" aria-hidden="true"></span>
                            {{ __('admin.dashboard.charts.orders') }}
                        </li>
                    </ul>
                    <div class="ag-chart-card__canvas ag-chart-card__canvas--legend">
                        <div class="ag-chart-card__plot" wire:ignore>
                            <canvas x-ref="canvas" role="img" aria-label="{{ __('admin.dashboard.charts.overview') }}"></canvas>
                            <div class="ag-skeleton ag-chart-card__skeleton ag-chart-card__skeleton--boot" aria-hidden="true"></div>
                        </div>
                        <div
                            class="ag-skeleton ag-chart-card__skeleton ag-chart-card__skeleton--loading"
                            wire:loading.delay
                            wire:target="setChartRange"
                            role="status"
                        >
                            <span class="visually-hidden">{{ __('common.loading') }}</span>
                        </div>
                        {{-- A table ignores height: 1px and grows with its rows; the hidden block contains it. --}}
                        <div class="visually-hidden">
                        <table id="dashboard-chart-data">
                            <caption>{{ __('admin.dashboard.charts.overview') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('admin.dashboard.charts.range_label') }}</th>
                                    <th scope="col">{{ __('admin.dashboard.charts.revenue') }}</th>
                                    <th scope="col">{{ __('admin.dashboard.charts.orders') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($revenueSeries['dates'] as $index => $date)
                                    <tr>
                                        <th scope="row">
                                            {{ \Carbon\CarbonImmutable::parse($date)->locale(app()->getLocale())->isoFormat('LL') }}@if (($revenueSeries['bucket'] ?? 'day') === 'week' && $revenueSeries['date_ends'][$index] !== $date) - {{ \Carbon\CarbonImmutable::parse($revenueSeries['date_ends'][$index])->locale(app()->getLocale())->isoFormat('LL') }}@endif
                                        </th>
                                        <td>{{ $chartMoneyFormatter->format($revenueSeries['values'][$index]) }}</td>
                                        <td>{{ number_format($orderSeries['values'][$index], 0, ',', app()->getLocale() === 'nl' ? '.' : ',') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        </div>
                    </div>
                @endif
            </section>
        </div>

        <div class="ag-dashboard-stack">
            <section class="admin-panel ag-dashboard-widget" aria-labelledby="support-heading">
                <header class="ag-dashboard-widget__header">
                    <div>
                        <h2 id="support-heading" class="admin-panel__title ag-dashboard-widget__title">
                            <x-ag.icon name="ticket" :size="18" />
                            <span>{{ __('admin.dashboard.support.title') }}
                            @if ($supportTicketsAvailable)
                                ({{ number_format($supportTicketCount) }})
                            @endif</span>
                        </h2>
                        <p class="ag-dashboard-widget__lede">{{ __('admin.dashboard.support.lede') }}</p>
                    </div>
                    @if ($supportTicketsAvailable)
                        <a class="ag-dashboard-widget__link" href="{{ route('admin.tickets.index') }}">
                            {{ __('admin.dashboard.view_details') }}
                        </a>
                    @endif
                </header>

                @if (! $supportTicketsAvailable)
                    <div class="ag-empty--soft" role="status">
                        <p class="ag-empty__title">{{ __('admin.dashboard.support.unavailable_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.dashboard.support.unavailable_text') }}</p>
                    </div>
                @elseif ($supportTickets->isEmpty())
                    <div class="ag-empty--soft ag-dashboard-widget__empty" role="status">
                        <x-ag.icon name="ticket" :size="20" class="ag-empty__icon" />
                        <p class="ag-empty__title">{{ __('admin.dashboard.support.empty_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.dashboard.support.empty_text') }}</p>
                    </div>
                @else
                    <ul class="ag-dashboard-list" role="list">
                        @foreach ($supportTickets as $ticket)
                            <li class="ag-dashboard-list__item" wire:key="dashboard-ticket-{{ $ticket->id }}">
                                <div class="ag-dashboard-list__copy">
                                    <a class="ag-dashboard-list__title" href="{{ route('admin.tickets.show', $ticket) }}">
                                        {{ $ticket->subject }}
                                    </a>
                                    <span class="ag-dashboard-list__meta">
                                        {{ $ticket->number }} · {{ __('admin.tickets.priority.'.$ticket->priority->value) }} ·
                                        {{ ($ticket->last_reply_at ?? $ticket->created_at)->diffForHumans() }}
                                    </span>
                                </div>
                                <span @class([
                                    'ag-badge',
                                    'ag-badge--success' => $ticket->status->value === 'answered',
                                    'ag-badge--warning' => $ticket->status->value === 'pending',
                                    'ag-badge--info' => $ticket->status->value === 'open',
                                ])>{{ __('admin.tickets.status.'.$ticket->status->value) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="admin-panel ag-dashboard-widget" aria-labelledby="active-users-heading">
                <header class="ag-dashboard-widget__header">
                    <div>
                        <h2 id="active-users-heading" class="admin-panel__title ag-dashboard-widget__title">
                            <x-ag.icon name="users" :size="18" />
                            <span>{{ __('admin.dashboard.active_users.title') }}
                            @if ($activeUsersAvailable)
                                ({{ number_format($activeUserCount) }})
                            @endif</span>
                        </h2>
                        <p class="ag-dashboard-widget__lede">{{ __('admin.dashboard.active_users.lede') }}</p>
                    </div>
                </header>

                @if (! $activeUsersAvailable)
                    <div class="ag-empty--soft" role="status">
                        <p class="ag-empty__title">{{ __('admin.dashboard.active_users.unavailable_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.dashboard.active_users.unavailable_text') }}</p>
                    </div>
                @elseif ($activeUsers === [])
                    <div class="ag-empty--soft" role="status">
                        <p class="ag-empty__title">{{ __('admin.dashboard.active_users.empty_title') }}</p>
                        <p class="ag-empty__text">{{ __('admin.dashboard.active_users.empty_text') }}</p>
                    </div>
                @else
                    <ul class="ag-dashboard-list" role="list">
                        @foreach ($activeUsers as $activeUser)
                            <li class="ag-dashboard-list__item" wire:key="dashboard-active-user-{{ $activeUser['id'] }}">
                                <div class="ag-dashboard-list__copy">
                                    <strong class="ag-dashboard-list__title">{{ $activeUser['name'] }}</strong>
                                    <span class="ag-dashboard-list__meta">{{ $activeUser['email'] }}</span>
                                </div>
                                <time class="ag-dashboard-list__time" datetime="{{ $activeUser['last_activity']->toIso8601String() }}">
                                    {{ $activeUser['last_activity']->diffForHumans() }}
                                </time>
                            </li>
                        @endforeach
                    </ul>
                    @if ($activeUsersHasMore)
                        <p class="ag-dashboard-widget__more">
                            {{ __('admin.dashboard.active_users.more', ['shown' => count($activeUsers), 'total' => $activeUserCount]) }}
                        </p>
                    @endif
                @endif
            </section>
        </div>
    </div>
</section>
