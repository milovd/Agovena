<?php

declare(strict_types=1);

use App\Agovena\Admin\AwaitingPayments;
use App\Agovena\Admin\DashboardMetrics;
use App\Agovena\Admin\KpiCards;
use App\Agovena\Admin\KpiVisuals;
use App\Agovena\Money\CurrencyCatalog;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Admin\Dashboard;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

/** Every staff account has a customer profile; date it long ago so only the test's own rows count. */
function kpiStaff(array $attributes = [], ?array $permissions = null): User
{
    $staff = test()->createStaff($attributes, $permissions);
    DB::table('customers')->update(['created_at' => '2020-01-01 00:00:00']);

    return $staff;
}

function kpiCards(string $range = '14'): array
{
    return collect(app(DashboardMetrics::class)->build($range)['kpis'])->keyBy('id')->all();
}

function kpiOrder(string $createdAt, array $attributes = []): Order
{
    $order = Order::factory()->create($attributes);
    DB::table('orders')->where('id', $order->id)->update(['created_at' => $createdAt]);

    return $order;
}

function kpiPaid(int $amount, string $paidAt, string $currency = 'EUR'): Payment
{
    $order = Order::factory()->create(['status' => OrderStatus::Paid, 'currency' => $currency]);

    return Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => $amount,
        'currency' => $currency,
        'status' => PaymentStatus::Paid,
        'paid_at' => $paidAt,
    ]);
}

function kpiPending(string $createdAt, int $amount = 1000, ?Order $order = null, string $currency = 'EUR'): Payment
{
    $order ??= Order::factory()->create(['status' => OrderStatus::Pending, 'currency' => $currency]);
    $payment = Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => $amount,
        'currency' => $currency,
        'status' => PaymentStatus::Pending,
    ]);
    DB::table('payments')->where('id', $payment->id)->update(['created_at' => $createdAt]);

    return $payment;
}

function kpiCustomer(string $createdAt): Customer
{
    $customer = Customer::factory()->create();
    DB::table('customers')->where('id', $customer->id)->update(['created_at' => $createdAt]);

    return $customer;
}

function kpiSetCurrencies(array $rates, string $display): void
{
    foreach ($rates as $code => [$prefix, $rate]) {
        Currency::query()->updateOrCreate(['code' => $code], [
            'name' => $code, 'prefix' => $prefix, 'suffix' => '',
            'precision' => 2, 'exchange_rate' => $rate, 'is_active' => true,
        ]);
        app(CurrencyCatalog::class)->forget($code);
    }
    app(StorefrontPreferences::class)->setCurrency($display);
}

test('the row has exactly four fixed cards in a fixed order', function () {
    kpiStaff();

    expect(array_column(app(DashboardMetrics::class)->build()['kpis'], 'id'))
        ->toBe(['revenue', 'orders', 'customers', 'awaiting']);
});

test('orders count the window and compare with the previous window of the same length', function () {
    kpiStaff();
    // 14 days: Dec 1 to 14 now, Nov 17 to 30 before.
    kpiOrder('2026-12-14 09:00:00');
    kpiOrder('2026-12-13 09:00:00');
    kpiOrder('2026-12-01 00:30:00');
    kpiOrder('2026-11-30 23:00:00');
    kpiOrder('2026-11-17 08:00:00');
    kpiOrder('2026-11-16 23:59:00'); // outside both windows

    $orders = kpiCards()['orders'];

    expect($orders['value'])->toBe('3')
        ->and($orders['trend'])->toBe(['kind' => 'up', 'text' => '+50.0%'])
        ->and($orders['comparison'])->toBe('vs previous 14 days')
        ->and($orders['series'])->toHaveCount(14)
        ->and(array_sum($orders['series']))->toBe(3)
        ->and($orders['series'][13])->toBe(1);
});

test('orders from before the previous window count in neither window', function () {
    kpiStaff();
    kpiOrder('2026-10-01 10:00:00');

    $orders = kpiCards()['orders'];

    expect($orders['value'])->toBe('0')
        ->and($orders['trend']['kind'])->toBe('none');
});

test('orders name the busiest day from the series and the earliest day on a tie', function () {
    kpiStaff();
    kpiOrder('2026-12-05 10:00:00');
    kpiOrder('2026-12-05 11:00:00');
    kpiOrder('2026-12-09 10:00:00');
    kpiOrder('2026-12-09 11:00:00');
    kpiOrder('2026-12-12 11:00:00');

    $orders = kpiCards()['orders'];

    expect($orders['busiest'])->toBe(['label' => 'Dec 5', 'count' => 2]);
});

test('paid revenue sums the window in the display currency and keeps the previous series for the dashed line', function () {
    kpiStaff();
    kpiSetCurrencies(['EUR' => ['€', '1.00000000'], 'USD' => ['$', '2.00000000']], 'USD');
    kpiPaid(1000, '2026-12-14 10:00:00');            // EUR 10.00 becomes $20.00
    kpiPaid(500, '2026-12-14 11:00:00', 'USD');      // $5.00
    kpiPaid(2000, '2026-11-20 10:00:00');            // previous window, $40.00

    $revenue = kpiCards()['revenue'];

    expect($revenue['value'])->toBe('$25.00')
        ->and($revenue['series'])->toHaveCount(14)
        ->and($revenue['series'][13])->toBe(2500)
        ->and(array_sum($revenue['previousSeries']))->toBe(4000)
        ->and($revenue['previousSeries'])->toHaveCount(14)
        ->and($revenue['trend'])->toBe(['kind' => 'down', 'text' => '-37.5%']);
});

test('paid revenue ignores payments that are not paid', function () {
    kpiStaff();
    kpiPending('2026-12-14 08:00:00', 9999);
    kpiPaid(1500, '2026-12-13 10:00:00');

    expect(kpiCards()['revenue']['value'])->toBe('€15.00');
});

test('revenue and orders are new when the previous window was empty', function () {
    kpiStaff();
    kpiPaid(1500, '2026-12-13 10:00:00');
    kpiOrder('2026-12-13 10:00:00');

    $cards = kpiCards();

    expect($cards['revenue']['trend'])->toBe(['kind' => 'new', 'text' => 'New'])
        ->and($cards['orders']['trend'])->toBe(['kind' => 'new', 'text' => 'New']);
});

test('an empty store has empty trends, an empty-state line and zero values', function () {
    kpiStaff();
    $cards = kpiCards();

    foreach (['revenue', 'orders', 'customers'] as $id) {
        expect($cards[$id]['trend']['kind'])->toBe('none')
            ->and($cards[$id]['empty'])->toBeTrue();
    }
    expect($cards['orders']['value'])->toBe('0')
        ->and($cards['orders']['busiest'])->toBeNull()
        ->and($cards['revenue']['value'])->toBe('€0.00')
        ->and($cards['awaiting']['orders'])->toBe(0)
        ->and($cards['awaiting']['empty'])->toBeTrue();
});

test('this month compares with the same days of the previous month', function () {
    kpiStaff();
    kpiOrder('2026-12-02 10:00:00');
    kpiOrder('2026-12-10 10:00:00');
    kpiOrder('2026-11-03 10:00:00');
    kpiOrder('2026-11-14 10:00:00');
    kpiOrder('2026-11-15 10:00:00'); // after the same day last month: not counted
    kpiOrder('2026-11-28 10:00:00'); // idem

    $orders = kpiCards('month')['orders'];

    expect($orders['value'])->toBe('2')
        ->and($orders['trend'])->toBe(['kind' => 'flat', 'text' => '0.0%'])
        ->and($orders['comparison'])->toBe('vs Nov 1 to 14')
        ->and($orders['series'])->toHaveCount(14);
});

test('90 days uses weekly buckets for both windows like the chart', function () {
    kpiStaff();
    kpiOrder('2026-12-14 10:00:00');
    kpiOrder('2026-12-13 10:00:00');
    kpiOrder('2026-09-16 10:00:00');   // first day of the window
    kpiOrder('2026-06-20 10:00:00');   // previous window

    $orders = kpiCards('90')['orders'];

    expect($orders['bucket'])->toBe('week')
        ->and($orders['series'])->toHaveCount(13)
        ->and($orders['series'][0])->toBe(1)
        ->and(end($orders['series']))->toBe(2)
        ->and($orders['value'])->toBe('3')
        ->and($orders['trend'])->toBe(['kind' => 'up', 'text' => '+200%'])
        ->and($orders['comparison'])->toBe('vs previous 90 days');
});

test('new customers count customer accounts per day in both windows', function () {
    kpiStaff();
    kpiCustomer('2026-12-14 08:00:00');
    kpiCustomer('2026-12-14 09:00:00');
    kpiCustomer('2026-12-05 09:00:00');
    kpiCustomer('2026-11-20 09:00:00');
    kpiCustomer('2026-11-21 09:00:00');
    kpiCustomer('2026-11-22 09:00:00');
    kpiCustomer('2026-11-23 09:00:00');
    kpiCustomer('2026-10-01 09:00:00'); // before both windows

    $customers = kpiCards()['customers'];

    expect($customers['value'])->toBe('3')
        ->and($customers['series'])->toHaveCount(14)
        ->and($customers['series'][13])->toBe(2)
        ->and($customers['trend'])->toBe(['kind' => 'down', 'text' => '-25.0%'])
        ->and($customers['comparison'])->toBe('vs previous 14 days');
});

test('guest orders do not create new customers', function () {
    kpiStaff();
    Order::factory()->create(['customer_id' => null]);

    expect(kpiCards()['customers']['value'])->toBe('0');
});

test('awaiting payment counts orders, not payments, and ignores the selected period', function () {
    kpiStaff();
    $shared = Order::factory()->create(['status' => OrderStatus::Pending]);
    kpiPending('2026-12-14 06:00:00', 1000, $shared);
    kpiPending('2026-12-14 07:00:00', 500, $shared);       // second open payment on the same order
    kpiPending('2026-11-01 10:00:00', 2500);               // far outside every window, still open

    foreach (['7', '14', 'month', '90'] as $range) {
        $awaiting = kpiCards($range)['awaiting'];
        expect($awaiting['orders'])->toBe(2)
            ->and($awaiting['value'])->toBe('2')
            ->and($awaiting['amount'])->toBe('€40.00');
    }
});

test('awaiting payment skips paid, failed, expired and cancelled payments and cancelled orders', function () {
    kpiStaff();
    kpiPending('2026-12-14 06:00:00', 1000);
    foreach ([PaymentStatus::Paid, PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Cancelled] as $status) {
        $order = Order::factory()->create();
        Payment::factory()->create(['order_id' => $order->id, 'status' => $status]);
    }
    $cancelled = Order::factory()->create(['status' => OrderStatus::Cancelled]);
    Payment::factory()->create(['order_id' => $cancelled->id, 'status' => PaymentStatus::Pending]);

    expect(kpiCards()['awaiting']['orders'])->toBe(1);
});

test('awaiting payment age buckets use the oldest open payment of each order', function () {
    kpiStaff();
    kpiPending('2026-12-14 06:00:00');               // 6 hours: under 1 day
    kpiPending('2026-12-13 13:00:00');               // 23 hours: under 1 day
    kpiPending('2026-12-13 12:00:00');               // exactly 1 day: 1 to 3 days
    kpiPending('2026-12-12 00:00:00');               // 2.5 days: 1 to 3 days
    kpiPending('2026-12-11 12:00:00');               // exactly 3 days: 1 to 3 days
    kpiPending('2026-12-11 11:59:00');               // just over 3 days
    $twice = Order::factory()->create(['status' => OrderStatus::Pending]);
    kpiPending('2026-12-14 09:00:00', 100, $twice);
    kpiPending('2026-12-02 09:00:00', 100, $twice);  // the old one decides: over 3 days, counted once

    $awaiting = kpiCards()['awaiting'];

    expect($awaiting['orders'])->toBe(7)
        ->and($awaiting['buckets'])->toBe(['under_day' => 2, 'one_to_three' => 3, 'over_three' => 2])
        ->and(array_sum($awaiting['buckets']))->toBe($awaiting['orders'])
        ->and($awaiting['oldestDays'])->toBe(12)
        ->and($awaiting['late'])->toBeTrue();
});

test('awaiting payment is not late while the oldest open payment is three days or younger', function () {
    kpiStaff();
    kpiPending('2026-12-11 12:00:00');

    $awaiting = kpiCards()['awaiting'];

    expect($awaiting['late'])->toBeFalse()
        ->and($awaiting['oldestDays'])->toBe(3);
});

test('awaiting payment converts every currency to the display currency', function () {
    kpiStaff();
    kpiSetCurrencies(['EUR' => ['€', '1.00000000'], 'USD' => ['$', '2.00000000']], 'USD');
    kpiPending('2026-12-14 06:00:00', 1000);                    // $20.00
    kpiPending('2026-12-14 06:30:00', 500, null, 'USD');        // $5.00

    $awaiting = AwaitingPayments::snapshot(CarbonImmutable::now());

    expect($awaiting['amountByCurrency']->all())->toBe(['EUR' => 1000, 'USD' => 500])
        ->and(kpiCards()['awaiting']['amount'])->toBe('$25.00');
});

test('every card links to its list and only when the viewer may open it', function () {
    $owner = kpiStaff();
    $this->actingAs($owner);
    $links = collect(app(DashboardMetrics::class)->build()['kpis'])->pluck('href', 'id')->all();

    expect($links['revenue'])->toBe(route('admin.orders.index', ['status' => 'paid']))
        ->and($links['orders'])->toBe(route('admin.orders.index'))
        ->and($links['customers'])->toBe(route('admin.customers.index'))
        ->and($links['awaiting'])->toBe(route('admin.orders.index', ['status' => 'awaiting_payment']));

    $limited = kpiStaff([], ['dashboard.view']);
    $this->actingAs($limited);
    foreach (app(DashboardMetrics::class)->build()['kpis'] as $card) {
        expect($card['href'])->toBeNull();
    }
});

test('the dashboard renders the four cards, no icon tiles and no view-details link in the row', function () {
    $staff = kpiStaff();
    kpiOrder('2026-12-13 10:00:00');

    $html = Livewire::actingAs($staff)->test(Dashboard::class)->html();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($document);
    $has = static fn (string $class): string => 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';

    expect($xpath->query("//*[{$has('ag-kpis')}]/*[{$has('ag-kpi')}]"))->toHaveCount(4)
        ->and($xpath->query("//*[{$has('ag-kpi')}]//*[{$has('ag-icon-tile')}]"))->toHaveCount(0)
        ->and($xpath->query("//*[{$has('ag-kpi')}]//a"))->toHaveCount(4)
        ->and($xpath->query("//*[{$has('ag-kpi')}]//svg[@aria-hidden='true']"))->not->toHaveCount(0)
        ->and($html)->not->toContain('class="ag-metric"')
        ->and($html)->toContain('vs previous 14 days');
});

test('every mini visual has a text alternative inside its card', function () {
    $staff = kpiStaff();
    kpiOrder('2026-12-13 10:00:00');
    kpiCustomer('2026-12-13 10:00:00');
    kpiPaid(1000, '2026-12-13 10:00:00');
    kpiPending('2026-12-14 08:00:00');

    $html = Livewire::actingAs($staff)->test(Dashboard::class)->html();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($document);

    $cards = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ag-kpi ")]');
    expect($cards)->toHaveCount(4);
    foreach ($cards as $card) {
        $summary = $xpath->query('.//*[contains(@class, "visually-hidden")][@data-kpi-summary]', $card);
        expect($summary)->toHaveCount(1)
            ->and(trim($summary->item(0)->textContent))->not->toBe('');
    }
});

test('the dashboard row follows the chart range and says what it compares with', function () {
    $staff = kpiStaff();
    kpiOrder('2026-12-13 10:00:00');

    Livewire::actingAs($staff)->test(Dashboard::class)
        ->assertSee('vs previous 14 days')
        ->call('setChartRange', 'month')
        ->assertSee('vs Nov 1 to 14')
        ->call('setChartRange', '90')
        ->assertSee('vs previous 90 days');
});

test('the row costs four grouped queries and does not grow with the data', function () {
    $staff = kpiStaff();
    $count = function () use ($staff): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::actingAs($staff)->test(Dashboard::class);
        $log = collect(DB::getQueryLog());
        DB::disableQueryLog();

        return $log->filter(fn (array $q): bool => preg_match('/from ["`](payments|orders|customers|products)["`]/', $q['query']) === 1
            && ! str_contains($q['query'], 'exists'))->count();
    };

    $small = $count();
    foreach (range(1, 12) as $i) {
        kpiOrder('2026-12-'.sprintf('%02d', $i).' 10:00:00');
        kpiCustomer('2026-12-'.sprintf('%02d', $i).' 10:00:00');
        kpiPaid(1000 * $i, '2026-12-'.sprintf('%02d', $i).' 10:00:00');
        kpiPending('2026-12-'.sprintf('%02d', $i).' 06:00:00');
    }
    $large = $count();

    expect($small)->toBe(4)
        ->and($large)->toBe($small);
});

test('mini visual geometry stays inside the box and never produces NaN', function () {
    $line = KpiVisuals::revenueLine([0, 0, 0], [0, 0, 0]);
    expect($line['area'])->not->toContain('NAN')
        ->and($line['end']['y'])->toBeLessThanOrEqual(KpiVisuals::HEIGHT);

    // A one day window still draws a flat stretch instead of dividing by zero.
    $single = KpiVisuals::revenueLine([500], [200]);
    expect($single['line'])->toBe('')
        ->and($single['today'])->toStartWith('M0 ')
        ->and($single['today'])->not->toContain('NAN');

    $line = KpiVisuals::revenueLine([100, 400, 250, 300], [200, 100, 300, 50]);
    expect($line['line'])->toStartWith('M0 ')
        ->and($line['previous'])->toStartWith('M0 ')
        ->and($line['end']['x'])->toBe(97.0);
});

test('order bars scale to the busiest bucket, keep a visible zero and mark today', function () {
    $bars = KpiVisuals::bars([0, 5, 10]);

    expect($bars[2]['height'])->toBeGreaterThan($bars[1]['height'])
        ->and($bars[0])->toMatchArray(['zero' => true, 'height' => 2])
        ->and($bars[2]['today'])->toBeTrue()
        ->and($bars[0]['today'])->toBeFalse()
        ->and($bars[2]['y'] + $bars[2]['height'])->toBe(KpiVisuals::HEIGHT);
});

test('customer dots stack up to seven per day and switch to one dot at height above that', function () {
    $stacked = KpiVisuals::dots([3, 0, 7], true);
    expect($stacked['dots'])->toHaveCount(10)
        ->and($stacked['zeros'])->toHaveCount(1)
        ->and($stacked['stems'])->toBe([]);

    $tall = KpiVisuals::dots([3, 0, 8], false);
    expect($tall['dots'])->toHaveCount(2)
        ->and($tall['stems'])->toHaveCount(2);

    $cards = fn (array $series) => max([0, ...$series]) <= KpiCards::DOT_STACK_LIMIT;
    expect($cards([7, 1]))->toBeTrue()
        ->and($cards([8]))->toBeFalse();
});

test('age bar shares add up to the whole bar and skip empty buckets', function () {
    expect(KpiVisuals::ageShares(['under_day' => 0, 'one_to_three' => 0, 'over_three' => 0]))->toBe([])
        ->and(KpiVisuals::ageShares(['under_day' => 2, 'one_to_three' => 1, 'over_three' => 1]))
        ->toBe(['under_day' => 50.0, 'one_to_three' => 25.0, 'over_three' => 25.0])
        ->and(KpiVisuals::ageShares(['under_day' => 0, 'one_to_three' => 1, 'over_three' => 3]))
        ->toBe(['one_to_three' => 25.0, 'over_three' => 75.0]);
});

test('the late amber state shows only when an open order is over three days old', function () {
    $staff = kpiStaff();
    kpiPending('2026-12-13 12:00:00');
    $html = Livewire::actingAs($staff)->test(Dashboard::class)->html();
    expect($html)->not->toContain('ag-kpi--late');

    kpiPending('2026-12-01 12:00:00');
    $html = Livewire::actingAs($staff)->test(Dashboard::class)->html();
    expect($html)->toContain('ag-kpi--late')
        ->and($html)->toContain('1 over 3 days');
});

test('the row copy exists in English and Dutch with the same placeholders', function () {
    foreach (['en', 'nl'] as $locale) {
        $kpi = trans('admin.dashboard.kpi', [], $locale);
        expect($kpi)->toBeArray()->and($kpi['vs_previous'])->toContain(':days')
            ->and($kpi['summary']['awaiting'])->toContain(':oldest');
    }
    expect(array_keys(trans('admin.dashboard.kpi', [], 'nl')))->toBe(array_keys(trans('admin.dashboard.kpi', [], 'en')));
});

test('the busiest caption of weekly buckets stays short and names no day', function () {
    kpiStaff();
    kpiOrder('2026-12-14 10:00:00');
    kpiOrder('2026-12-13 10:00:00');

    $orders = kpiCards('90')['orders'];

    expect($orders['busiestText'])->toBe('Busiest week: 2 orders')
        ->and($orders['busiest']['label'])->toContain(' to ');
});
