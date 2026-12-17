<?php

declare(strict_types=1);

/*
 * The units the storefront checkout component delegates to, tested on their own.
 */

use App\Agovena\Checkout\AddressAutocomplete\ResolvedAddress;
use App\Agovena\Checkout\CheckoutAddressFields;
use App\Agovena\Checkout\CheckoutGuards;
use App\Agovena\Checkout\CheckoutPaymentChoice;
use App\Agovena\Checkout\CheckoutProgress;
use App\Agovena\Checkout\CheckoutShippingQuotes;
use App\Agovena\Checkout\CheckoutStep;
use App\Agovena\Checkout\CheckoutTotalsCalculator;
use App\Agovena\Checkout\ShippingQuote;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Money\Money;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Customer;
use App\Models\DiscountCode;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;

test('completed steps are recorded once and a delivery change reopens delivery and everything after it', function () {
    $completed = CheckoutProgress::markCompleted([], CheckoutStep::Details);
    $completed = CheckoutProgress::markCompleted($completed, CheckoutStep::Details);
    $completed = CheckoutProgress::markCompleted($completed, CheckoutStep::Delivery);
    $completed = CheckoutProgress::markCompleted($completed, CheckoutStep::Payment);

    expect($completed)->toBe(['details', 'delivery', 'payment'])
        ->and(CheckoutProgress::invalidateFrom($completed, CheckoutStep::Delivery))->toBe(['details'])
        ->and(CheckoutProgress::invalidateFrom($completed, CheckoutStep::Details))->toBe(['delivery'])
        ->and(CheckoutProgress::invalidateFrom(['details', 'configuration', 'payment'], CheckoutStep::Configuration))->toBe(['details']);
});

test('the selected shipping quote follows the key, then the method id, then the first quote', function () {
    $standard = new ShippingQuote(1, 'Standard', Money::of(495, 'EUR'));
    $express = new ShippingQuote(2, 'Express', Money::of(995, 'EUR'));
    $carrier = new ShippingQuote(2, 'Carrier', Money::of(1295, 'EUR'), 'postnl', 'standard');
    $quotes = [$standard, $carrier, $express];

    expect(CheckoutShippingQuotes::select($quotes, 'carrier:postnl:standard', 1))->toBe($carrier)
        ->and(CheckoutShippingQuotes::select($quotes, 'method:9', 2))->toBe($express)
        ->and(CheckoutShippingQuotes::select($quotes, '', null))->toBe($standard)
        ->and(CheckoutShippingQuotes::select($quotes, '', 9))->toBe($standard)
        ->and(CheckoutShippingQuotes::select([], 'method:1', 1))->toBeNull();
});

test('autocompleted addresses keep a typed line 2 when the suggestion has none', function () {
    $resolved = new ResolvedAddress('Damrak 5', null, 'Amsterdam', null, '1012 LG', 'nl');

    expect(CheckoutAddressFields::billingFromResolved($resolved))->toBe([
        'billing_line1' => 'Damrak 5',
        'billing_city' => 'Amsterdam',
        'billing_region' => '',
        'billing_postal_code' => '1012 LG',
        'billing_country' => 'NL',
    ])->and(CheckoutAddressFields::shippingFromResolved(new ResolvedAddress('Damrak 5', 'Unit 2', 'Amsterdam', 'NH', '1012 LG', 'NL')))->toBe([
        'shipping_same_as_billing' => false,
        'shipping_line1' => 'Damrak 5',
        'shipping_line2' => 'Unit 2',
        'shipping_city' => 'Amsterdam',
        'shipping_region' => 'NH',
        'shipping_postal_code' => '1012 LG',
        'shipping_country' => 'NL',
    ]);
});

test('the shipping destination falls back to the billing address field by field', function () {
    $billing = ['billing_country' => 'nl', 'billing_postal_code' => '1015 CJ', 'billing_city' => 'Amsterdam', 'billing_line1' => 'Keizersgracht 1'];

    $same = CheckoutAddressFields::destination([...$billing, 'shipping_same_as_billing' => true, 'shipping_country' => 'BE']);
    $separate = CheckoutAddressFields::destination([...$billing, 'shipping_same_as_billing' => false, 'shipping_country' => 'be', 'shipping_city' => 'Gent', 'shipping_postal_code' => '', 'shipping_line1' => '']);

    expect([$same->country, $same->postalCode, $same->city, $same->line1])->toBe(['NL', '1015 CJ', 'Amsterdam', 'Keizersgracht 1'])
        ->and([$separate->country, $separate->postalCode, $separate->city, $separate->line1])->toBe(['BE', '1015 CJ', 'Gent', 'Keizersgracht 1']);
});

test('only errors without a field on the payment step are listed as order errors', function () {
    $errors = new MessageBag([
        'payment_method' => ['Pick a method'],
        'cart' => ['Cart changed'],
        'digital_codes' => ['The code pool is empty', 'The code pool is empty'],
        'stock' => ['Out of stock'],
    ]);

    expect(CheckoutGuards::unattachedErrors($errors))->toBe(['The code pool is empty', 'Out of stock']);
});

test('a throttle refuses once any limiter is exhausted and counts nothing then', function () {
    $limits = ['qa-mnt1-a' => [2, 60], 'qa-mnt1-b' => [5, 60]];

    expect(CheckoutGuards::throttle($limits))->toBeNull()
        ->and(CheckoutGuards::throttle($limits))->toBeNull()
        ->and(CheckoutGuards::throttle($limits))->toContain('60')
        ->and(RateLimiter::attempts('qa-mnt1-b'))->toBe(2);
});

test('payment choice refuses an unpaid order without a gateway and a balance that does not cover it', function () {
    $payments = app(CheckoutPaymentChoice::class);

    expect($payments->refusal(false, 1500, []))->toBe(__('storefront.errors.payment_gateway_required'))
        ->and($payments->refusal(true, 700, []))->toBe(__('storefront.errors.account_balance_insufficient'))
        ->and($payments->refusal(false, 1500, ['manual']))->toBeNull()
        ->and($payments->refusal(false, 0, []))->toBeNull()
        ->and($payments->rules(false, 0, ['manual']))->toBe(['nullable', 'string'])
        ->and($payments->refusesAutomaticRenewal('automatic', false, 'manual'))->toBeTrue()
        ->and($payments->refusesAutomaticRenewal('automatic', true, 'manual'))->toBeTrue()
        ->and($payments->refusesAutomaticRenewal('manual', false, 'manual'))->toBeFalse()
        ->and($payments->forBillingCountry('account_balance', 'NL'))->toBe('account_balance')
        ->and($payments->forBillingCountry('qa-gone', 'NL'))->toBe('manual');
});

test('checkout totals apply the coupon, the tax rate and the balance in that order', function () {
    app(SettingsRepository::class)->set('store', 'automatic_tax_rates', true);
    DiscountCode::query()->create(['code' => 'TENOFF', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
    $customer = Customer::factory()->create();
    app(CustomerCreditLedger::class)->credit($customer, 500, 'Units test credit');
    $calculator = app(CheckoutTotalsCalculator::class);

    $totals = $calculator->calculate(Money::of(10000, 'EUR'), Money::of(495, 'EUR'), 'TENOFF', $customer->id, 'NL', true, 500);

    expect($totals->discountTotal?->amount)->toBe(1000)
        ->and($totals->taxTotal?->amount)->toBe(1890)
        ->and($totals->orderTotal?->amount)->toBe(11385)
        ->and($totals->creditTotal?->amount)->toBe(500)
        ->and($totals->amountDue?->amount)->toBe(10885)
        ->and($totals->pricesIncludeTax)->toBeFalse()
        ->and($calculator->calculate(null, null, '', null, '', true, 500)->amountDue)->toBeNull()
        ->and($calculator->creditBalance($customer, Money::of(100, 'EUR')))->toBe(500)
        ->and($calculator->creditBalance(null, Money::of(100, 'EUR')))->toBe(0)
        ->and($calculator->estimatedAmountDue(Money::of(1200, 'EUR'), $customer, true))->toBe(700)
        ->and($calculator->estimatedAmountDue(Money::of(1200, 'EUR'), $customer, false))->toBe(1200)
        ->and($calculator->estimatedAmountDue(null, $customer, true))->toBe(0);
});
