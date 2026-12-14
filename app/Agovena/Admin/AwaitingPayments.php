<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is open to collect right now, independent of the dashboard period. Counted per order
 * (two open payments on one order are one order that is waiting), aged by the oldest open
 * payment of each order. One grouped query, whatever the number of open payments.
 */
final class AwaitingPayments
{
    /**
     * @return array{
     *     orders: int,
     *     amountByCurrency: Collection<string, int>,
     *     buckets: array{under_day: int, one_to_three: int, over_three: int},
     *     oldest: ?CarbonImmutable
     * }
     */
    public static function snapshot(CarbonImmutable $now): array
    {
        $dayAgo = $now->subDay();
        $threeDaysAgo = $now->subDays(3);

        $openPerOrder = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', PaymentStatus::Pending->value)
            ->where('orders.status', OrderStatus::Pending->value)
            ->groupBy('payments.order_id', 'payments.currency')
            ->selectRaw('payments.order_id as order_id, payments.currency as currency, SUM(payments.amount) as amount, MIN(payments.created_at) as oldest');

        $rows = DB::query()
            ->fromSub($openPerOrder, 'open_orders')
            ->selectRaw(
                'currency, COUNT(*) as orders, SUM(amount) as amount, MIN(oldest) as oldest,'
                .' SUM(CASE WHEN oldest > ? THEN 1 ELSE 0 END) as under_day,'
                .' SUM(CASE WHEN oldest <= ? AND oldest >= ? THEN 1 ELSE 0 END) as one_to_three,'
                .' SUM(CASE WHEN oldest < ? THEN 1 ELSE 0 END) as over_three',
                [$dayAgo, $dayAgo, $threeDaysAgo, $threeDaysAgo],
            )
            ->groupBy('currency')
            ->get();

        $oldest = null;
        foreach ($rows as $row) {
            if ($row->oldest !== null) {
                $candidate = CarbonImmutable::parse((string) $row->oldest);
                $oldest = $oldest === null || $candidate->lessThan($oldest) ? $candidate : $oldest;
            }
        }

        return [
            'orders' => (int) $rows->sum('orders'),
            'amountByCurrency' => $rows->pluck('amount', 'currency')->map(fn (mixed $amount): int => (int) $amount),
            'buckets' => [
                'under_day' => (int) $rows->sum('under_day'),
                'one_to_three' => (int) $rows->sum('one_to_three'),
                'over_three' => (int) $rows->sum('over_three'),
            ],
            'oldest' => $oldest,
        ];
    }
}
