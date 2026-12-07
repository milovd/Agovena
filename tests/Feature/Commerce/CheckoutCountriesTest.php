<?php

declare(strict_types=1);

use App\Agovena\Checkout\CheckoutCountries;
use App\Agovena\Customer\Properties\CountryList;

test('checkout countries include worldwide iso codes with localized labels', function () {
    app()->setLocale('en');

    $options = CheckoutCountries::options();

    expect($options)->toHaveKey('NL')
        ->and($options)->toHaveKey('JP')
        ->and($options)->toHaveKey('BR')
        ->and($options['NL'])->toBe('Netherlands')
        ->and($options['JP'])->toBe('Japan')
        ->and(CheckoutCountries::isValid('XX'))->toBeFalse()
        ->and(count($options))->toBeGreaterThan(100);
});

test('checkout country labels follow the app locale', function () {
    app()->setLocale('nl');

    expect(CheckoutCountries::options()['NL'])->toBe('Nederland');
});

test('the country list names every country once in English and Dutch', function (string $locale) {
    app()->setLocale($locale);

    $labels = array_values(CheckoutCountries::options());
    $duplicates = array_keys(array_filter(array_count_values($labels), fn (int $count): bool => $count > 1));

    expect($duplicates)->toBe([]);
})->with(['en', 'nl']);

test('the country list holds current ISO codes only, without retired or reserved codes', function () {
    $codes = CheckoutCountries::codes();

    foreach (['DD', 'FX', 'UK', 'SU', 'YU', 'ZR', 'AN', 'ZZ', 'EU', 'UN'] as $retired) {
        expect($codes)->not->toContain($retired);
    }

    expect($codes)->toContain('DE', 'GB', 'FR', 'RU', 'RS', 'CD', 'CW', 'MM', 'XK')
        ->and(count($codes))->toBe(250)
        ->and(count($codes))->toBe(count(array_unique($codes)));
});

test('a stored country code is shown as a name in the active locale and an unknown value is kept as is', function () {
    app()->setLocale('nl');

    expect(CheckoutCountries::label('BE'))->toBe('België')
        ->and(CheckoutCountries::label('be'))->toBe('België')
        ->and(CheckoutCountries::label('DE', 'en'))->toBe('Germany')
        ->and(CheckoutCountries::label('UK'))->toBe('Verenigd Koninkrijk')
        ->and(CheckoutCountries::label('Atlantis'))->toBe('Atlantis')
        ->and(CheckoutCountries::label(''))->toBe('')
        ->and(CheckoutCountries::label(null))->toBe('');
});

test('a retired country code resolves to its current code', function () {
    expect(CheckoutCountries::canonical('uk'))->toBe('GB')
        ->and(CheckoutCountries::canonical('DD'))->toBe('DE')
        ->and(CheckoutCountries::canonical('nl'))->toBe('NL')
        ->and(CheckoutCountries::canonical('Belgium'))->toBe('Belgium');
});

test('registration and account fields offer the same countries as checkout', function () {
    app()->setLocale('nl');

    expect(CountryList::options())->toBe(CheckoutCountries::options())
        ->and(CountryList::options()['BE'])->toBe('België')
        ->and(CountryList::codes())->toBe(CheckoutCountries::codes());
});
