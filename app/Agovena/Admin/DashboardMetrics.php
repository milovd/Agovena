<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Money\CurrencyCatalog;
use App\Agovena\Orders\OrderListStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Support\MoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DashboardMetrics
{
    private const SUPPORT_TICKET_PREVIEW_LIMIT = 5;

    private const ACTIVE_USER_PREVIEW_LIMIT = 8;

    /**
     * @return array{
     *     kpis: list<array<string, mixed>>,
     *     revenueSeries: array{labels: list<string>, dates: list<string>, date_ends: list<string>, values: list<int>, currency: string, precision: int, bucket: string},
     *     orderSeries: array{labels: list<string>, dates: list<string>, date_ends: list<string>, values: list<int>, bucket: string},
     *     supportTicketCount: int,
     *     supportTickets: EloquentCollection<int, Ticket>,
     *     supportTicketsAvailable: bool,
     *     activeUserCount: int,
     *     activeUsers: list<array{id: int, name: string, email: string, last_activity: CarbonImmutable}>,
     *     activeUsersAvailable: bool,
     *     activeUsersHasMore: bool
     * }
     */
    public function build(string $chartRange = '14'): array
    {
        $period = KpiPeriod::for($chartRange);
        $now = CarbonImmutable::now();
        $user = auth()->user();
        $canViewTickets = $user?->can('tickets.view') ?? false;
        $canViewOrders = (bool) $user?->can('orders.view');
        $canViewCustomers = (bool) $user?->can('customers.view');

        $displayCurrency = MoneyFormatter::preferredDisplayCurrency();

        // One grouped query per series. Each reads from the start of the previous window so the
        // chart, the KPI totals and the previous-period comparison all come from the same rows.
        $since = $period->previousFrom;
        $revenueByDay = $this->paidRevenueByDay($since, $displayCurrency);
        $ordersByDay = $this->countsByDay(Order::query(), $since);
        $customersByDay = $this->countsByDay(Customer::query(), $since);

        $revenue = $this->fillDailySeries($period->from, $period->days, $revenueByDay, $displayCurrency);
        $orders = $this->fillDailySeries($period->from, $period->days, $ordersByDay, 'EUR');

        $kpis = KpiCards::make(
            $period,
            $this->windows($period, $revenueByDay),
            $this->windows($period, $ordersByDay),
            $this->windows($period, $customersByDay),
            AwaitingPayments::snapshot($now),
            $displayCurrency,
            [
                'revenue' => $canViewOrders ? route('admin.orders.index', ['status' => OrderListStatus::Paid->value]) : null,
                'orders' => $canViewOrders ? route('admin.orders.index') : null,
                'customers' => $canViewCustomers ? route('admin.customers.index') : null,
                'awaiting' => $canViewOrders ? route('admin.orders.index', ['status' => OrderListStatus::AwaitingPayment->value]) : null,
            ],
            $now,
        );

        $supportTickets = $canViewTickets
            ? Ticket::query()
                ->where('status', '!=', TicketStatus::Closed)
                ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 WHEN 'low' THEN 2 ELSE 3 END")
                ->orderByDesc('last_reply_at')
                ->limit(self::SUPPORT_TICKET_PREVIEW_LIMIT)
                ->get()
            : new EloquentCollection;
        $supportTicketCount = $canViewTickets
            ? Ticket::query()->where('status', '!=', TicketStatus::Closed)->count()
            : 0;
        $activeUserSnapshot = $this->activeUsers();

        return [
            'kpis' => $kpis,
            'revenueSeries' => [
                ...$this->bucketed(['labels' => $revenue['labels'], 'dates' => $revenue['dates'], 'values' => $revenue['values']], $period->days),
                'currency' => $revenue['currency'],
                'precision' => app(CurrencyCatalog::class)->find($displayCurrency)?->normalizedPrecision() ?? 2,
            ],
            'orderSeries' => $this->bucketed(['labels' => $orders['labels'], 'dates' => $orders['dates'], 'values' => $orders['values']], $period->days),
            'supportTicketCount' => $supportTicketCount,
            'supportTickets' => $supportTickets,
            'supportTicketsAvailable' => $canViewTickets,
            'activeUserCount' => $activeUserSnapshot['count'],
            'activeUsers' => $activeUserSnapshot['users'],
            'activeUsersAvailable' => $activeUserSnapshot['available'],
            'activeUsersHasMore' => $activeUserSnapshot['hasMore'],
        ];
    }

    /**
     * The values of the current window and of the window it is compared with, one per day.
     *
     * @param  Collection<string, int>  $byDay
     * @return array{current: list<int>, previous: list<int>}
     */
    private function windows(KpiPeriod $period, Collection $byDay): array
    {
        return [
            'current' => $this->fillDailySeries($period->from, $period->days, $byDay, 'EUR')['values'],
            'previous' => $this->fillDailySeries($period->previousFrom, $period->previousDays, $byDay, 'EUR')['values'],
        ];
    }

    /**
     * @return array{
     *     count: int,
     *     users: list<array{id: int, name: string, email: string, last_activity: CarbonImmutable}>,
     *     available: bool,
     *     hasMore: bool
     * }
     */
    private function activeUsers(): array
    {
        if (config('session.driver') !== 'database') {
            return ['count' => 0, 'users' => [], 'available' => false, 'hasMore' => false];
        }

        try {
            $table = (string) config('session.table', 'sessions');
            $connection = DB::connection(config('session.connection'));
            if (! $connection->getSchemaBuilder()->hasTable($table)) {
                return ['count' => 0, 'users' => [], 'available' => false, 'hasMore' => false];
            }

            $cutoff = now()->subMinutes(max(1, (int) config('session.lifetime', 120)))->getTimestamp();
            // Users with a session inside the lifetime window. The table name comes from config,
            // so every reference goes through the query builder, which quotes and prefixes it.
            $hasActiveSession = static fn (QueryBuilder $sessions): QueryBuilder => $sessions
                ->from($table)
                ->whereColumn("{$table}.user_id", 'users.id')
                ->where("{$table}.last_activity", '>=', $cutoff);
            $count = $connection->table('users')->whereExists($hasActiveSession)->count();
            $rows = $connection->table('users')
                ->select(['users.id', 'users.name', 'users.email'])
                ->selectSub(
                    $hasActiveSession($connection->query())
                        ->select("{$table}.last_activity")
                        ->orderByDesc("{$table}.last_activity")
                        ->limit(1),
                    'last_activity',
                )
                ->whereExists($hasActiveSession)
                ->orderByDesc('last_activity')
                ->limit(self::ACTIVE_USER_PREVIEW_LIMIT + 1)
                ->get();
            $hasMore = $rows->count() > self::ACTIVE_USER_PREVIEW_LIMIT;

            return [
                'count' => (int) $count,
                'users' => array_values($rows->take(self::ACTIVE_USER_PREVIEW_LIMIT)->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'email' => (string) $row->email,
                    'last_activity' => CarbonImmutable::createFromTimestamp((int) $row->last_activity),
                ])->all()),
                'available' => true,
                'hasMore' => $hasMore,
            ];
        } catch (Throwable) {
            return ['count' => 0, 'users' => [], 'available' => false, 'hasMore' => false];
        }
    }

    /**
     * Paid revenue per day in minor units of the display currency, from `$since` on.
     *
     * @return Collection<string, int>
     */
    private function paidRevenueByDay(CarbonImmutable $since, string $displayCurrency): Collection
    {
        $rows = Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $since)
            ->selectRaw($this->isSqlite()
                ? "strftime('%Y-%m-%d', paid_at) as day, currency, COALESCE(SUM(amount), 0) as total"
                : 'DATE(paid_at) as day, currency, COALESCE(SUM(amount), 0) as total')
            ->groupBy('day', 'currency')
            ->get();

        $byDay = collect();
        foreach ($rows as $row) {
            $day = (string) $row->getAttribute('day');
            $converted = DisplayCurrencyTotals::sum(
                collect([(string) $row->getAttribute('currency') => (int) $row->getAttribute('total')]),
                $displayCurrency,
            );
            $byDay[$day] = (int) ($byDay[$day] ?? 0) + $converted;
        }

        return $byDay;
    }

    /**
     * Rows per day from `$since` on, for a model with a created_at column.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>  $query
     * @return Collection<string, int>
     */
    private function countsByDay(EloquentBuilder $query, CarbonImmutable $since): Collection
    {
        return $query
            ->where('created_at', '>=', $since)
            ->selectRaw($this->isSqlite()
                ? "strftime('%Y-%m-%d', created_at) as day, COUNT(*) as total"
                : 'DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $total): int => (int) $total);
    }

    private function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    /**
     * Groups a daily series into seven day buckets, counted from the first day, when the range is long.
     * Every point keeps its first and last day so the chart and the data table can name the period.
     *
     * @param  array{labels: list<string>, dates: list<string>, values: list<int>}  $series
     * @return array{labels: list<string>, dates: list<string>, date_ends: list<string>, values: list<int>, bucket: string}
     */
    private function bucketed(array $series, int $days): array
    {
        $dates = $series['dates'];
        if ($days <= KpiPeriod::DAILY_POINT_LIMIT) {
            return ['labels' => $series['labels'], 'dates' => $dates, 'date_ends' => $dates, 'values' => $series['values'], 'bucket' => 'day'];
        }

        $labels = [];
        $starts = [];
        $ends = [];
        $values = [];
        foreach (array_chunk(array_keys($series['values']), 7) as $week) {
            $first = $week[0];
            $last = $week[array_key_last($week)];
            $labels[] = $series['labels'][$first];
            $starts[] = $dates[$first];
            $ends[] = $dates[$last];
            $values[] = array_sum(array_map(fn (int $index): int => $series['values'][$index], $week));
        }

        return ['labels' => $labels, 'dates' => $starts, 'date_ends' => $ends, 'values' => $values, 'bucket' => 'week'];
    }

    /**
     * @param  Collection<string, int>  $rows
     * @return array{labels: list<string>, dates: list<string>, values: list<int>, currency: string}
     */
    private function fillDailySeries(CarbonImmutable $from, int $days, Collection $rows, string $currency): array
    {
        $labels = [];
        $dates = [];
        $values = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->addDays($i);
            $key = $day->toDateString();
            $labels[] = $day->format('M j');
            $dates[] = $key;
            $values[] = (int) ($rows[$key] ?? 0);
        }

        return [
            'labels' => $labels,
            'dates' => $dates,
            'values' => $values,
            'currency' => $currency,
        ];
    }
}
