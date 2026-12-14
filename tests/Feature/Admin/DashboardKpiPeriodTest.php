<?php

declare(strict_types=1);

use App\Agovena\Admin\KpiPeriod;
use App\Agovena\Admin\KpiTrend;
use Carbon\CarbonImmutable;

/**
 * The KPI row follows the dashboard chartRange. These rules decide which days each card
 * counts and what it is compared with.
 */
function kpiToday(string $date = '2026-12-14'): CarbonImmutable
{
    return CarbonImmutable::parse($date)->startOfDay();
}

test('fixed ranges compare with the same number of days directly before the window', function (string $range, int $days) {
    $period = KpiPeriod::for($range, kpiToday());

    expect($period->days)->toBe($days)
        ->and($period->from->toDateString())->toBe(kpiToday()->subDays($days - 1)->toDateString())
        ->and($period->previousDays)->toBe($days)
        ->and($period->previousFrom->toDateString())->toBe(kpiToday()->subDays(2 * $days - 1)->toDateString())
        ->and($period->previousFrom->addDays($period->previousDays)->toDateString())->toBe($period->from->toDateString())
        ->and($period->comparison)->toBe("vs previous {$days} days");
})->with([['7', 7], ['14', 14], ['90', 90]]);

test('an unknown range falls back to 14 days like the chart', function () {
    expect(KpiPeriod::for('bogus', kpiToday())->days)->toBe(14);
});

test('this month compares with the same days of the previous month', function () {
    $period = KpiPeriod::for('month', kpiToday('2026-12-14'));

    expect($period->from->toDateString())->toBe('2026-12-01')
        ->and($period->days)->toBe(14)
        ->and($period->previousFrom->toDateString())->toBe('2026-11-01')
        ->and($period->previousDays)->toBe(14)
        ->and($period->comparison)->toBe('vs Nov 1 to 14')
        ->and($period->previousLabel)->toBe('Nov 1 to 14')
        ->and($period->currentLabel)->toBe('Dec 1 to 14');
});

test('this month never compares with days the previous month does not have', function () {
    $period = KpiPeriod::for('month', kpiToday('2026-03-31'));

    expect($period->days)->toBe(31)
        ->and($period->previousFrom->toDateString())->toBe('2026-02-01')
        ->and($period->previousDays)->toBe(28)
        ->and($period->comparison)->toBe('vs Feb 1 to 28');
});

test('on the first of the month this month is a single day against a single day', function () {
    $period = KpiPeriod::for('month', kpiToday('2026-12-01'));

    expect($period->days)->toBe(1)
        ->and($period->previousDays)->toBe(1)
        ->and($period->comparison)->toBe('vs Nov 1');
});

test('a january month compares with december of the year before', function () {
    $period = KpiPeriod::for('month', kpiToday('2027-01-09'));

    expect($period->previousFrom->toDateString())->toBe('2026-12-01')
        ->and($period->comparison)->toBe('vs Dec 1 to 9');
});

test('trend rules: up, down, flat, new and empty', function () {
    expect(KpiTrend::between(118, 100))->toBe(['kind' => 'up', 'text' => '+18.0%'])
        ->and(KpiTrend::between(95, 100))->toBe(['kind' => 'down', 'text' => '-5.0%'])
        ->and(KpiTrend::between(100, 100))->toBe(['kind' => 'flat', 'text' => '0.0%'])
        ->and(KpiTrend::between(5, 0))->toBe(['kind' => 'new', 'text' => 'New'])
        ->and(KpiTrend::between(0, 0))->toBe(['kind' => 'none', 'text' => ''])
        ->and(KpiTrend::between(0, 40))->toBe(['kind' => 'down', 'text' => '-100.0%']);
});

test('trend percentages drop the decimal for big changes so the figure stays short', function () {
    expect(KpiTrend::between(1_240, 100)['text'])->toBe('+1,140%')
        ->and(KpiTrend::between(250, 100)['text'])->toBe('+150%')
        ->and(KpiTrend::between(1818, 1000)['text'])->toBe('+81.8%');
});
