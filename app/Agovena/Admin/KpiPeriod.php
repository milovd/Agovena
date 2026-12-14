<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use Carbon\CarbonImmutable;

/**
 * The window the dashboard KPI row counts and the window it is compared with. The row follows
 * the chart range, so both stay in step: a fixed range is compared with the same number of days
 * directly before it, "This month" with the same days of the previous month.
 */
final readonly class KpiPeriod
{
    /** Ranges longer than this are grouped per week so bars and lines stay readable. */
    public const DAILY_POINT_LIMIT = 31;

    public function __construct(
        public CarbonImmutable $from,
        public int $days,
        public CarbonImmutable $previousFrom,
        public int $previousDays,
        public string $comparison,
        public string $currentLabel,
        public string $previousLabel,
    ) {}

    public static function for(string $range, ?CarbonImmutable $today = null): self
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();

        if ($range === 'month') {
            $from = $today->startOfMonth();
            $days = (int) $from->diffInDays($today) + 1;
            $previousFrom = $from->subMonthNoOverflow();
            $previousDays = min($days, $previousFrom->daysInMonth);
            $previousLabel = self::rangeLabel($previousFrom, $previousDays);

            return new self(
                $from,
                $days,
                $previousFrom,
                $previousDays,
                (string) __('admin.dashboard.kpi.vs_range', ['range' => $previousLabel]),
                self::rangeLabel($from, $days),
                $previousLabel,
            );
        }

        $days = match ($range) {
            '7' => 7,
            '90' => 90,
            default => 14,
        };
        $from = $today->subDays($days - 1);
        $previousFrom = $from->subDays($days);

        return new self(
            $from,
            $days,
            $previousFrom,
            $days,
            (string) __('admin.dashboard.kpi.vs_previous', ['days' => $days]),
            self::rangeLabel($from, $days),
            self::rangeLabel($previousFrom, $days),
        );
    }

    /** True when the series is grouped per week instead of per day. */
    public function weekly(): bool
    {
        return $this->days > self::DAILY_POINT_LIMIT;
    }

    public static function rangeLabel(CarbonImmutable $from, int $days): string
    {
        if ($days <= 1) {
            return $from->format('M j');
        }

        $to = $from->addDays($days - 1);

        return (string) __('admin.dashboard.kpi.range', [
            'from' => $from->format('M j'),
            'to' => $to->month === $from->month ? $to->format('j') : $to->format('M j'),
        ]);
    }
}
