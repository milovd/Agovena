<?php

declare(strict_types=1);

use App\Agovena\Money\CurrencyCatalog;
use App\Agovena\Storefront\StorefrontPreferences;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

function qaCurrency(string $code, bool $active = true): Currency
{
    return Currency::query()->updateOrCreate(['code' => $code], [
        'name' => 'QA '.$code,
        'prefix' => $code.' ',
        'suffix' => '',
        'precision' => 2,
        'exchange_rate' => '1.50000000',
        'is_active' => $active,
    ]);
}

/** @return list<string> */
function currencyQueries(Closure $work): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, '"currencies"')) {
            $queries[] = $query->sql;
        }
    });

    $work();

    return $queries;
}

test('resolving the display currency for many prices queries the currencies table once', function (): void {
    qaCurrency('EUR');
    $preferences = app(StorefrontPreferences::class);
    $preferences->currencyCode();

    $queries = currencyQueries(function () use ($preferences): void {
        for ($i = 0; $i < 12; $i++) {
            expect($preferences->currencyCode())->toBe('EUR');
        }
    });

    expect($queries)->toBe([]);
});

test('deactivating a currency is visible to the next check in the same request', function (): void {
    $usd = qaCurrency('USD');
    $preferences = app(StorefrontPreferences::class);

    expect($preferences->isActiveCurrency('USD'))->toBeTrue()
        ->and($preferences->availableCurrencies()->pluck('code')->all())->toContain('USD');

    $usd->update(['is_active' => false]);

    expect($preferences->isActiveCurrency('USD'))->toBeFalse()
        ->and($preferences->availableCurrencies()->pluck('code')->all())->not->toContain('USD');
});

test('adding and deleting a currency is visible to the next check in the same request', function (): void {
    $preferences = app(StorefrontPreferences::class);
    expect($preferences->isActiveCurrency('CHF'))->toBeFalse();

    $chf = qaCurrency('CHF');
    expect($preferences->isActiveCurrency('CHF'))->toBeTrue();

    $chf->delete();
    expect($preferences->isActiveCurrency('CHF'))->toBeFalse();
});

test('a new request scope checks the currencies table again', function (): void {
    qaCurrency('GBP');
    $preferences = app(StorefrontPreferences::class);
    expect($preferences->isActiveCurrency('GBP'))->toBeTrue();

    // Another process deactivates the currency without going through this request's models.
    DB::table('currencies')->where('code', 'GBP')->update(['is_active' => false]);
    expect($preferences->isActiveCurrency('GBP'))->toBeTrue();

    app()->forgetScopedInstances();

    expect($preferences->isActiveCurrency('GBP'))->toBeFalse();
});

test('the currency catalog reads the cache store once per code and request', function (): void {
    qaCurrency('SEK');
    $catalog = app(CurrencyCatalog::class);
    $catalog->find('SEK');

    $reads = 0;
    Event::listen([CacheHit::class, CacheMissed::class], function (object $event) use (&$reads): void {
        if ($event->key === 'agovena.currency.SEK') {
            $reads++;
        }
    });

    for ($i = 0; $i < 6; $i++) {
        expect($catalog->find('sek')?->code)->toBe('SEK');
    }

    expect($reads)->toBe(0);
});

test('the currency catalog shows a changed currency right after forget', function (): void {
    $sek = qaCurrency('SEK');
    $catalog = app(CurrencyCatalog::class);
    expect($catalog->find('SEK')?->prefix)->toBe('SEK ');

    DB::table('currencies')->where('code', 'SEK')->update(['prefix' => 'kr ']);
    $catalog->forget('SEK');

    expect($catalog->find('SEK')?->prefix)->toBe('kr ');
    expect($sek->exists)->toBeTrue();
});

test('a storefront page checks the active currency at most once however many prices it shows', function (): void {
    qaCurrency('EUR');
    Product::factory()->active()->count(4)->create();

    $queries = currencyQueries(fn () => $this->get('/')->assertOk());

    $exists = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'select exists'));

    expect(count($exists))->toBeLessThanOrEqual(1);
});
