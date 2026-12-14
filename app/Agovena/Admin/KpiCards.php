<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Support\MoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the four fixed KPI cards of the Admin dashboard from series that are already loaded:
 * Paid revenue, Orders, New customers and Awaiting payment. Pure data in, plain arrays out, so
 * the period, trend and empty-state rules can be tested without a browser.
 *
 * @phpstan-type Trend array{kind: 'up'|'down'|'flat'|'new'|'none', text: string}
 * @phpstan-type Point array{label: string, value: int}
 */
final class KpiCards
{
    /** Above this many per bucket a stack of dots turns into one dot at height. */
    public const DOT_STACK_LIMIT = 7;

    /**
     * @param  array{current: list<int>, previous: list<int>}  $revenue  minor units per day
     * @param  array{current: list<int>, previous: list<int>}  $orders  per day
     * @param  array{current: list<int>, previous: list<int>}  $customers  per day
     * @param  array{orders: int, amountByCurrency: Collection<string, int>, buckets: array{under_day: int, one_to_three: int, over_three: int}, oldest: ?CarbonImmutable}  $awaiting
     * @param  array{revenue: ?string, orders: ?string, customers: ?string, awaiting: ?string}  $links
     * @return list<array<string, mixed>>
     */
    public static function make(
        KpiPeriod $period,
        array $revenue,
        array $orders,
        array $customers,
        array $awaiting,
        string $displayCurrency,
        array $links,
        CarbonImmutable $now,
    ): array {
        return [
            self::revenue($period, $revenue, $displayCurrency, $links['revenue']),
            self::orders($period, $orders, $links['orders']),
            self::customers($period, $customers, $links['customers']),
            self::awaiting($awaiting, $displayCurrency, $links['awaiting'], $now),
        ];
    }

    /**
     * @param  array{current: list<int>, previous: list<int>}  $daily
     * @return array<string, mixed>
     */
    private static function revenue(KpiPeriod $period, array $daily, string $displayCurrency, ?string $href): array
    {
        $total = array_sum($daily['current']);
        $previousTotal = array_sum($daily['previous']);
        $trend = KpiTrend::between($total, $previousTotal);
        $empty = $trend['kind'] === 'none';
        $value = MoneyFormatter::format($total, $displayCurrency);

        $summary = (string) __('admin.dashboard.kpi.summary.revenue', [
            'range' => $period->currentLabel,
            'value' => $value,
            'change' => self::change($trend, $period->comparison, 'revenue'),
        ]);
        if (! $empty) {
            $summary .= ' '.__('admin.dashboard.kpi.summary.revenue_previous', [
                'range' => $period->previousLabel,
                'value' => MoneyFormatter::format($previousTotal, $displayCurrency),
            ]);
        }

        return [
            'id' => 'revenue',
            'label' => (string) __('admin.dashboard.stats.paid_revenue'),
            'value' => $value,
            'href' => $href,
            'trend' => $trend,
            'comparison' => $period->comparison,
            'empty' => $empty,
            'emptyText' => (string) __('admin.dashboard.kpi.empty.revenue'),
            'series' => self::bucketValues($period, $daily['current']),
            'previousSeries' => self::bucketValues($period, $daily['previous']),
            'bucket' => $period->weekly() ? 'week' : 'day',
            'firstLabel' => $period->from->format('M j'),
            'lastLabel' => $period->from->addDays($period->days - 1)->format('M j'),
            'previousLabel' => $period->previousLabel,
            'summary' => $summary,
        ];
    }

    /**
     * @param  array{current: list<int>, previous: list<int>}  $daily
     * @return array<string, mixed>
     */
    private static function orders(KpiPeriod $period, array $daily, ?string $href): array
    {
        $total = array_sum($daily['current']);
        $trend = KpiTrend::between($total, array_sum($daily['previous']));
        $empty = $trend['kind'] === 'none';
        $points = self::points($period, $daily['current']);

        $busiest = null;
        foreach ($points as $point) {
            if ($point['value'] > ($busiest['count'] ?? 0)) {
                $busiest = ['label' => $point['label'], 'count' => $point['value']];
            }
        }

        $summary = (string) trans_choice('admin.dashboard.kpi.summary.orders', $total, [
            'count' => number_format($total),
            'range' => $period->currentLabel,
            'change' => self::change($trend, $period->comparison, 'orders'),
        ]);
        if ($busiest !== null) {
            $summary .= ' '.trans_choice('admin.dashboard.kpi.summary.busiest', $busiest['count'], [
                'day' => $busiest['label'],
                'count' => number_format($busiest['count']),
            ]);
            $summary .= ' '.self::perBucket($points, $period);
        }

        return [
            'id' => 'orders',
            'label' => (string) __('admin.dashboard.stats.orders'),
            'value' => number_format($total),
            'href' => $href,
            'trend' => $trend,
            'comparison' => $period->comparison,
            'empty' => $empty,
            'emptyText' => (string) __('admin.dashboard.kpi.empty.orders'),
            'series' => array_column($points, 'value'),
            'bucket' => $period->weekly() ? 'week' : 'day',
            'busiest' => $busiest,
            'busiestText' => $busiest === null ? null : (string) trans_choice($period->weekly() ? 'admin.dashboard.kpi.busiest_week' : 'admin.dashboard.kpi.busiest', $busiest['count'], [
                'day' => $busiest['label'],
                'count' => number_format($busiest['count']),
            ]),
            'firstLabel' => $period->from->format('M j'),
            'lastLabel' => $period->from->addDays($period->days - 1)->format('M j'),
            'summary' => $summary,
        ];
    }

    /**
     * @param  array{current: list<int>, previous: list<int>}  $daily
     * @return array<string, mixed>
     */
    private static function customers(KpiPeriod $period, array $daily, ?string $href): array
    {
        $total = array_sum($daily['current']);
        $trend = KpiTrend::between($total, array_sum($daily['previous']));
        $empty = $trend['kind'] === 'none';
        $points = self::points($period, $daily['current']);
        $series = array_column($points, 'value');
        $stacked = max([0, ...$series]) <= self::DOT_STACK_LIMIT;

        $summary = (string) trans_choice('admin.dashboard.kpi.summary.customers', $total, [
            'count' => number_format($total),
            'range' => $period->currentLabel,
            'change' => self::change($trend, $period->comparison, 'customers'),
        ]);
        if ($total > 0) {
            $summary .= ' '.self::perBucket($points, $period);
        }

        return [
            'id' => 'customers',
            'label' => (string) __('admin.dashboard.kpi.labels.customers'),
            'value' => number_format($total),
            'href' => $href,
            'trend' => $trend,
            'comparison' => $period->comparison,
            'empty' => $empty,
            'emptyText' => (string) __('admin.dashboard.kpi.empty.customers'),
            'series' => $series,
            'bucket' => $period->weekly() ? 'week' : 'day',
            'stacked' => $stacked,
            'firstLabel' => $period->from->format('M j'),
            'lastLabel' => $period->from->addDays($period->days - 1)->format('M j'),
            'summary' => $summary,
        ];
    }

    /**
     * @param  array{orders: int, amountByCurrency: Collection<string, int>, buckets: array{under_day: int, one_to_three: int, over_three: int}, oldest: ?CarbonImmutable}  $snapshot
     * @return array<string, mixed>
     */
    private static function awaiting(array $snapshot, string $displayCurrency, ?string $href, CarbonImmutable $now): array
    {
        $orders = $snapshot['orders'];
        $amount = MoneyFormatter::format(DisplayCurrencyTotals::sum($snapshot['amountByCurrency'], $displayCurrency), $displayCurrency);
        $oldestDays = $snapshot['oldest'] === null ? 0 : (int) $snapshot['oldest']->diffInDays($now, true);
        $late = $snapshot['buckets']['over_three'] > 0;

        $summary = $orders === 0
            ? (string) __('admin.dashboard.kpi.empty.awaiting')
            : (string) trans_choice('admin.dashboard.kpi.summary.awaiting', $orders, [
                'count' => number_format($orders),
                'amount' => $amount,
                'under_day' => $snapshot['buckets']['under_day'],
                'one_to_three' => $snapshot['buckets']['one_to_three'],
                'over_three' => $snapshot['buckets']['over_three'],
                'oldest' => trans_choice('admin.dashboard.kpi.days', $oldestDays, ['count' => $oldestDays]),
            ]);

        return [
            'id' => 'awaiting',
            'label' => (string) __('admin.dashboard.kpi.labels.awaiting'),
            'value' => number_format($orders),
            'href' => $href,
            'trend' => ['kind' => 'none', 'text' => ''],
            'comparison' => null,
            'empty' => $orders === 0,
            'emptyText' => (string) __('admin.dashboard.kpi.empty.awaiting'),
            'orders' => $orders,
            'amount' => $amount,
            'buckets' => $snapshot['buckets'],
            'oldestDays' => $oldestDays,
            'late' => $late,
            'summary' => $summary,
        ];
    }

    /**
     * @param  Trend  $trend
     */
    private static function change(array $trend, string $comparison, string $card): string
    {
        return match ($trend['kind']) {
            'up' => (string) __('admin.dashboard.kpi.change.up', ['percent' => ltrim($trend['text'], '+'), 'comparison' => $comparison]),
            'down' => (string) __('admin.dashboard.kpi.change.down', ['percent' => ltrim($trend['text'], '-'), 'comparison' => $comparison]),
            'flat' => (string) __('admin.dashboard.kpi.change.flat', ['comparison' => $comparison]),
            'new' => (string) __('admin.dashboard.kpi.change.new'),
            default => (string) __('admin.dashboard.kpi.empty.'.$card),
        };
    }

    /**
     * Daily values grouped the way the chart groups them: per day, or per week from the first day.
     *
     * @param  list<int>  $daily
     * @return list<Point>
     */
    private static function points(KpiPeriod $period, array $daily): array
    {
        $size = $period->weekly() ? 7 : 1;
        $points = [];
        foreach (array_chunk($daily, $size) as $index => $chunk) {
            $first = $period->from->addDays($index * $size);
            $points[] = [
                'label' => $size === 1 ? $first->format('M j') : KpiPeriod::rangeLabel($first, count($chunk)),
                'value' => array_sum($chunk),
            ];
        }

        return $points;
    }

    /**
     * @param  list<int>  $daily
     * @return list<int>
     */
    private static function bucketValues(KpiPeriod $period, array $daily): array
    {
        $size = $period->weekly() ? 7 : 1;

        return array_map(array_sum(...), array_chunk($daily, $size));
    }

    /**
     * @param  list<Point>  $points
     */
    private static function perBucket(array $points, KpiPeriod $period): string
    {
        $parts = array_map(static fn (array $point): string => $point['label'].': '.number_format($point['value']), $points);

        return (string) __($period->weekly() ? 'admin.dashboard.kpi.summary.per_week' : 'admin.dashboard.kpi.summary.per_day', [
            'values' => implode(', ', $parts),
        ]);
    }
}
