<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

/**
 * Geometry for the mini visuals in the KPI cards. The SVGs are fluid in width and exactly
 * HEIGHT px tall, so x positions are percentages and y positions are pixels, and nothing here
 * needs a chart library.
 */
final class KpiVisuals
{
    public const HEIGHT = 56;

    /** Dot diameter and the gap between stacked dots. */
    private const DOT = 6;

    private const DOT_GAP = 2;

    /** Share of the width the line uses; the rest keeps the end dot inside the card. */
    private const LINE_WIDTH = 97.0;

    /**
     * Paths in a 100 by HEIGHT box (drawn with preserveAspectRatio none): the area and solid line
     * of this period, the last stretch (today is not over yet), and the previous period.
     *
     * @param  list<int>  $series
     * @param  list<int>  $previous
     * @return array{area: string, line: string, today: string, previous: string, end: array{x: float, y: float}}
     */
    public static function revenueLine(array $series, array $previous): array
    {
        $scale = max([1, ...$series, ...$previous]) * 1.08;
        $current = self::points($series, $scale);

        $previousPoints = $previous === [] ? [] : self::points($previous, $scale);

        $segments = self::segments($current);
        $last = array_pop($segments);
        $solid = $segments === [] ? '' : 'M'.self::fmt($current[0][0]).' '.self::fmt($current[0][1]).implode('', $segments);
        $todayStart = $current[count($current) - 2];
        $today = 'M'.self::fmt($todayStart[0]).' '.self::fmt($todayStart[1]).$last;
        $end = $current[count($current) - 1];
        $full = 'M'.self::fmt($current[0][0]).' '.self::fmt($current[0][1]).implode('', self::segments($current));

        return [
            'area' => $full.' L'.self::fmt($end[0]).' '.self::HEIGHT.' L'.self::fmt($current[0][0]).' '.self::HEIGHT.' Z',
            'line' => $solid,
            'today' => $today,
            'previous' => $previousPoints === [] ? '' : 'M'.self::fmt($previousPoints[0][0]).' '.self::fmt($previousPoints[0][1]).implode('', self::segments($previousPoints)),
            'end' => ['x' => $end[0], 'y' => $end[1]],
        ];
    }

    /**
     * @param  list<int>  $series
     * @return list<array{x: float, width: float, y: int, height: int, zero: bool, today: bool}>
     */
    public static function bars(array $series): array
    {
        $count = count($series);
        $max = max([0, ...$series]);
        $slot = 100 / max(1, $count);
        $bars = [];
        foreach ($series as $index => $value) {
            $height = $value === 0 || $max === 0 ? 2 : max(3, (int) round($value / ($max * 1.04) * self::HEIGHT));
            $bars[] = [
                'x' => round($index * $slot + $slot * 0.15, 3),
                'width' => round($slot * 0.7, 3),
                'y' => self::HEIGHT - $height,
                'height' => $height,
                'zero' => $value === 0,
                'today' => $index === $count - 1,
            ];
        }

        return $bars;
    }

    /**
     * One dot per customer, stacked, or one dot at height when a stack would not fit.
     *
     * @param  list<int>  $series
     * @return array{dots: list<array{x: float, y: float, today: bool}>, stems: list<array{x: float, y1: float, y2: float}>, zeros: list<float>}
     */
    public static function dots(array $series, bool $stacked): array
    {
        $count = count($series);
        $max = max([0, ...$series]);
        $dots = [];
        $stems = [];
        $zeros = [];
        foreach ($series as $index => $value) {
            $x = round(($index + 0.5) / max(1, $count) * 100, 3);
            $today = $index === $count - 1;
            if ($value === 0) {
                $zeros[] = $x;

                continue;
            }
            if ($stacked) {
                for ($k = 0; $k < $value; $k++) {
                    $dots[] = ['x' => $x, 'y' => self::HEIGHT - self::DOT / 2 - $k * (self::DOT + self::DOT_GAP), 'today' => $today];
                }

                continue;
            }
            $top = self::HEIGHT - self::DOT - ($value / $max) * (self::HEIGHT - self::DOT);
            $stems[] = ['x' => $x, 'y1' => round($top + self::DOT / 2, 2), 'y2' => (float) self::HEIGHT];
            $dots[] = ['x' => $x, 'y' => round($top + self::DOT / 2, 2), 'today' => $today];
        }

        return ['dots' => $dots, 'stems' => $stems, 'zeros' => $zeros];
    }

    /**
     * Segment widths of the age bar in percent; empty when nothing is open.
     *
     * @param  array{under_day: int, one_to_three: int, over_three: int}  $buckets
     * @return array<string, float>
     */
    public static function ageShares(array $buckets): array
    {
        $total = array_sum($buckets);
        if ($total === 0) {
            return [];
        }

        $shares = [];
        foreach ($buckets as $key => $count) {
            if ($count > 0) {
                $shares[$key] = round($count / $total * 100, 3);
            }
        }

        return $shares;
    }

    /**
     * @param  list<int>  $values
     * @return list<array{0: float, 1: float}>
     */
    private static function points(array $values, float $scale): array
    {
        // One point cannot draw a line: repeat it so a one day window still shows a flat stretch.
        if (count($values) === 1) {
            $values = [$values[0], $values[0]];
        }
        $count = count($values);
        $points = [];
        foreach ($values as $index => $value) {
            $points[] = [
                self::LINE_WIDTH * $index / ($count - 1),
                self::HEIGHT - 1 - $value / $scale * (self::HEIGHT - 4),
            ];
        }

        return $points;
    }

    /**
     * Monotone cubic segments (no overshoot between points), one " C..." string per pair.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<string>
     */
    private static function segments(array $points): array
    {
        $count = count($points);
        $slopes = [];
        for ($i = 0; $i < $count - 1; $i++) {
            $slopes[$i] = ($points[$i + 1][1] - $points[$i][1]) / ($points[$i + 1][0] - $points[$i][0]);
        }

        $tangents = [];
        for ($i = 0; $i < $count; $i++) {
            if ($i === 0) {
                $tangents[$i] = $slopes[0];
            } elseif ($i === $count - 1) {
                $tangents[$i] = $slopes[$i - 1];
            } else {
                $before = $slopes[$i - 1];
                $after = $slopes[$i];
                $tangents[$i] = $before * $after <= 0 ? 0.0 : 2 / (1 / $before + 1 / $after);
            }
        }

        $segments = [];
        for ($i = 0; $i < $count - 1; $i++) {
            $width = $points[$i + 1][0] - $points[$i][0];
            $segments[] = ' C'.self::fmt($points[$i][0] + $width / 3).' '.self::fmt($points[$i][1] + $tangents[$i] * $width / 3)
                .' '.self::fmt($points[$i + 1][0] - $width / 3).' '.self::fmt($points[$i + 1][1] - $tangents[$i + 1] * $width / 3)
                .' '.self::fmt($points[$i + 1][0]).' '.self::fmt($points[$i + 1][1]);
        }

        return $segments;
    }

    private static function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
