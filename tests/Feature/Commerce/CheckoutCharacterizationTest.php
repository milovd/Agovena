<?php

declare(strict_types=1);

/*
 * Characterisation of the storefront checkout component: the paths the other checkout tests do
 * not pin (payment provider choice and its outcome, account balance, coupon and tax totals,
 * renewal mode for provisioned subscriptions, legacy shipping method ids, saving the billing
 * address). Written before CheckoutPage was split up, so the split has to keep these results.
 */

use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Checkout\CheckoutPaymentChoice;
use App\Agovena\Checkout\CheckoutStep;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Payments\Contracts\PaymentGateway;
use App\Agovena\Payments\HealthResult;
use App\Agovena\Payments\PaymentGatewayCapabilities;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Payments\PaymentInitiation;
use App\Agovena\Payments\PaymentInitiationResult;
use App\Agovena\Payments\RefundRequest;
use App\Agovena\Payments\RefundResult;
use App\Agovena\Payments\WebhookPayload;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Agovena\Physical\Models\ShippingMethod;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Http\Request;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FakeWebhookGateway;

function characterisedProduct(int $price, array $capabilities = []): Product
{
    $product = Product::factory()->active()->create(['price_amount' => $price]);
    foreach ($capabilities as $key => $config) {
        app(ProductCapabilityManager::class)->enable($product, $key, $config);
    }
    app(CartService::class)->add($product->id, 1);

    return $product;
}

function characterisedDetails(Testable $checkout, string $country = 'NL'): Testable
{
    return $checkout->set('customer_name', 'Ada Buyer')
        ->set('customer_email', 'ada@example.com')
        ->set('billing_name', 'Ada Buyer')
        ->set('billing_line1', 'Keizersgracht 1')
        ->set('billing_city', 'Amsterdam')
        ->set('billing_postal_code', '1015 CJ')
        ->set('billing_country', $country);
}

function characterisedCustomer(int $credit = 0): User
{
    $user = User::factory()->create(['name' => 'Carla Customer', 'email' => 'carla@example.com']);
    if ($credit > 0) {
        $customer = Customer::query()->where('user_id', $user->id)->firstOrFail();
        app(CustomerCreditLedger::class)->credit($customer, $credit, 'Characterisation credit');
    }

    return $user;
}

function characterisedSubscriptionProduct(): Product
{
    installAndEnableModules(['subscriptions', 'provisioning']);
    app(SyncRegisteredPermissions::class)(force: true);

    return characterisedProduct(4000, [
        'subscribable' => ['interval' => 'month', 'interval_count' => 1, 'trial_days' => 0],
        'provisionable' => ['provider_key' => 'manual'],
    ]);
}

function declinedGateway(): PaymentGateway
{
    return new class implements PaymentGateway
    {
        public function id(): string
        {
            return 'qa-declined';
        }

        public function label(): string
        {
            return 'Declined gateway';
        }

        public function capabilities(): PaymentGatewayCapabilities
        {
            return new PaymentGatewayCapabilities(refunds: false, partialRefunds: false, recurring: false, webhooks: false, redirect: false);
        }

        public function initiate(PaymentInitiation $request): PaymentInitiationResult
        {
            return PaymentInitiationResult::failed('declined');
        }

        public function mapStatus(string $providerStatus): PaymentStatus
        {
            return PaymentStatus::Pending;
        }

        public function verifyWebhook(Request $request): bool
        {
            return false;
        }

        public function parseWebhook(Request $request): WebhookPayload
        {
            return new WebhookPayload(null, null, PaymentStatus::Pending, []);
        }

        public function refund(RefundRequest $request): RefundResult
        {
            return RefundResult::fail('not supported');
        }

        public function health(): HealthResult
        {
            return HealthResult::ok('ok');
        }
    };
}

test('a guest checkout defaults to the first available payment method', function () {
    characterisedProduct(1200);

    Livewire::test(CheckoutPage::class)
        ->assertSet('payment_method', 'manual')
        ->assertSet('apply_credit', false)
        ->assertSet('step', CheckoutStep::Details->value)
        ->assertViewHas('creditBalance', 0)
        ->assertViewHas('customerLoggedIn', false);
});

test('a redirecting payment provider sends the customer to the provider after the order is placed', function () {
    app(PaymentGatewayRegistry::class)->register(new FakeWebhookGateway);
    characterisedProduct(1500);

    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->set('payment_method', 'fake-webhook')
        ->call('continueStep')
        ->assertSee(__('storefront.checkout.continue_to_provider', ['provider' => 'Fake webhook gateway']))
        ->call('placeOrder');

    $order = Order::query()->with('payment.attempts')->sole();
    $checkout->assertRedirect('https://example.test/pay/'.$order->payment->id);
    expect($order->payment->method)->toBe('fake-webhook')
        ->and($order->payment->attempts->sole()->status)->toBe(PaymentAttemptStatus::Processing);
});

test('a payment start the provider refuses lands on the payment status page', function () {
    app(PaymentGatewayRegistry::class)->register(declinedGateway());
    characterisedProduct(1500);

    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->set('payment_method', 'qa-declined')
        ->call('continueStep')
        ->assertSee(__('storefront.checkout.place_order'))
        ->call('placeOrder');

    $order = Order::query()->with('payment.attempts')->sole();
    expect($order->payment->attempts->sole()->status)->toBe(PaymentAttemptStatus::Failed);
    $checkout->assertRedirectContains('/orders/'.$order->id.'/payment?access=');
});

test('an order with an amount due and no payment gateway is refused', function () {
    app(PaymentGatewayRegistry::class)->clear();
    config(['agovena.payments.allow_development_instant_pay' => false]);
    characterisedProduct(1500);

    characterisedDetails(Livewire::test(CheckoutPage::class))
        ->assertSet('payment_method', 'account_balance')
        ->call('continueStep')
        ->set('payment_method', 'manual')
        ->call('placeOrder')
        ->assertHasErrors(['payment_method' => __('storefront.errors.payment_gateway_required')])
        ->assertNoRedirect();

    expect(Order::query()->count())->toBe(0);
});

test('a free order is placed without a payment method and confirmed at once', function () {
    characterisedProduct(0);

    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->call('continueStep')
        ->assertSee(__('storefront.checkout.place_order'))
        ->set('payment_method', '')
        ->call('placeOrder');

    $order = Order::query()->with('payment')->sole();
    expect($order->payment->status)->toBe(PaymentStatus::Paid)
        ->and($order->payment->method)->toBe('account_balance');
    $checkout->assertRedirectContains('/orders/'.$order->id.'/confirmation?access=');
});

test('a customer whose balance covers the order pays with it and lands on the confirmation', function () {
    $user = characterisedCustomer(credit: 5000);
    $customer = Customer::query()->where('user_id', $user->id)->firstOrFail();
    CustomerAddress::query()->create(['customer_id' => $customer->id, 'label' => 'Home', 'name' => 'Carla Customer', 'line1' => 'Coolsingel 40', 'city' => 'Rotterdam', 'postal_code' => '3011 AD', 'country' => 'NL', 'is_default_billing' => true]);
    characterisedProduct(1200);

    $checkout = Livewire::actingAs($user)->test(CheckoutPage::class)
        ->assertSet('payment_method', 'account_balance')
        ->assertSet('apply_credit', true)
        ->assertSet('billing_line1', 'Coolsingel 40')
        ->assertSet('billing_country', 'NL')
        ->call('continueStep')
        ->assertSet('step', CheckoutStep::Payment->value)
        ->assertSee(__('storefront.checkout.place_order'))
        ->assertViewHas('creditTotal', fn ($credit) => $credit?->amount === 1200)
        ->assertViewHas('amountDue', fn ($due) => $due?->amount === 0)
        ->call('placeOrder');

    $order = Order::query()->with('payment')->sole();
    expect($order->credit_amount)->toBe(1200)
        ->and($order->payment->status)->toBe(PaymentStatus::Paid);
    $checkout->assertRedirectContains('/orders/'.$order->id.'/confirmation?access=');
});

test('a partial balance can be combined with a payment method but not used alone', function () {
    $user = characterisedCustomer(credit: 500);
    characterisedProduct(1200);

    $checkout = characterisedDetails(Livewire::actingAs($user)->test(CheckoutPage::class))
        ->assertSet('payment_method', 'account_balance')
        ->call('continueStep')
        ->assertSee(__('storefront.checkout.pay_with_account_balance'))
        ->call('placeOrder')
        ->assertHasErrors(['payment_method' => __('storefront.errors.account_balance_insufficient')]);

    $checkout->set('payment_method', 'manual')
        ->assertSet('apply_credit', true)
        ->assertViewHas('creditTotal', fn ($credit) => $credit?->amount === 500)
        ->assertViewHas('amountDue', fn ($due) => $due?->amount === 700)
        ->call('placeOrder');

    $order = Order::query()->with('payment')->sole();
    expect($order->credit_amount)->toBe(500)
        ->and($order->total_amount)->toBe(1200)
        ->and($order->payment->amount)->toBe(700)
        ->and($order->payment->status)->toBe(PaymentStatus::Pending);
    $checkout->assertRedirectContains('/orders/'.$order->id.'/payment?access=');
});

test('a coupon lowers the total, an unknown code is refused and a removed coupon is not applied', function () {
    DiscountCode::query()->create(['code' => 'TENOFF', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
    characterisedProduct(2000);

    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->call('continueStep')
        ->set('coupon_code', 'NOPE')
        ->call('applyCoupon')
        ->assertHasErrors('discount_code')
        ->assertSet('applied_coupon_code', '')
        ->set('coupon_code', 'tenoff')
        ->call('applyCoupon')
        ->assertHasNoErrors('discount_code')
        ->assertSet('applied_coupon_code', 'TENOFF')
        ->assertSet('coupon_code', 'TENOFF')
        ->assertViewHas('discountTotal', fn ($discount) => $discount->amount === 200)
        ->assertViewHas('orderTotal', fn ($total) => $total->amount === 1800)
        ->call('removeCoupon')
        ->assertSet('applied_coupon_code', '')
        ->assertViewHas('discountTotal', fn ($discount) => $discount->amount === 0)
        ->set('coupon_code', 'TENOFF')
        ->call('applyCoupon')
        ->call('placeOrder');

    $order = Order::query()->sole();
    expect($order->discount_amount)->toBe(200)
        ->and($order->total_amount)->toBe(1800);
    $checkout->assertRedirectContains('/orders/'.$order->id.'/payment?access=');
});

test('checkout totals follow the billing country tax rate and the prices include tax setting', function () {
    app(SettingsRepository::class)->set('store', 'automatic_tax_rates', true);
    TaxRate::query()->create(['name' => 'DE custom', 'rate_bps' => 1000, 'country' => 'DE']);
    characterisedProduct(10000);

    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->call('continueStep')
        ->assertViewHas('pricesIncludeTax', false)
        ->assertViewHas('taxTotal', fn ($tax) => $tax->amount === 2100)
        ->assertViewHas('orderTotal', fn ($total) => $total->amount === 12100)
        ->set('billing_country', 'DE')
        ->assertViewHas('taxTotal', fn ($tax) => $tax->amount === 1000)
        ->assertViewHas('orderTotal', fn ($total) => $total->amount === 11000);

    app(SettingsRepository::class)->set('store', 'prices_include_tax', true);
    $checkout->set('billing_country', 'NL')
        ->assertViewHas('pricesIncludeTax', true)
        ->assertViewHas('taxTotal', fn ($tax) => $tax->amount === 1736)
        ->assertViewHas('orderTotal', fn ($total) => $total->amount === 10000);
});

test('a provisioned subscription asks for a renewal mode the payment method can honour', function () {
    characterisedSubscriptionProduct();

    // The default payment method here cannot charge again, so automatic renewal is offered as
    // unavailable and the choice starts on manual; the order goes through without an error.
    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->assertViewHas('requiresRenewalMode', true)
        ->assertViewHas('automaticRenewalAvailable', false)
        ->assertSet('renewal_mode', 'manual')
        ->call('continueStep')
        ->assertSee(__('storefront.checkout.renewal_automatic_unavailable'))
        ->assertDontSee('Mollie')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->sole();
    expect(collect($order->custom_properties_snapshot)->firstWhere('key', '_agovena_renewal_mode')['value'] ?? null)->toBe('manual');
});

test('automatic renewal is never accepted for a method that cannot charge again or for the account balance', function () {
    $payments = app(CheckoutPaymentChoice::class);

    expect($payments->refusesAutomaticRenewal('automatic', true, CheckoutPaymentChoice::ACCOUNT_BALANCE))->toBeTrue()
        ->and($payments->refusesAutomaticRenewal('automatic', false, 'no-such-gateway'))->toBeTrue()
        ->and($payments->refusesAutomaticRenewal('manual', true, CheckoutPaymentChoice::ACCOUNT_BALANCE))->toBeFalse()
        ->and(__('storefront.errors.automatic_renewal_unavailable'))->not->toContain('Mollie')
        ->and(__('storefront.checkout.renewal_automatic_help'))->not->toContain('Mollie');
});

test('the account balance renews manually', function () {
    $user = characterisedCustomer(credit: 9000);
    characterisedSubscriptionProduct();

    characterisedDetails(Livewire::actingAs($user)->test(CheckoutPage::class))
        ->assertSet('payment_method', 'account_balance')
        ->assertSet('renewal_mode', 'manual')
        ->set('step', CheckoutStep::Payment->value)
        ->call('placeOrder')
        ->assertHasNoErrors(['renewal_mode']);
});

test('a shipping method id without a quote key selects that method, and a new shipping country resets it to the first quote', function () {
    installAndEnableModule('shipping');
    app(SyncRegisteredPermissions::class)(force: true);
    $standard = ShippingMethod::query()->create(['name' => 'Standard', 'code' => 'qa-standard', 'type' => ShippingMethodType::Flat, 'config' => ['amount' => 495], 'currency' => 'EUR', 'is_active' => true, 'sort' => 1]);
    $express = ShippingMethod::query()->create(['name' => 'Express', 'code' => 'qa-express', 'type' => ShippingMethodType::Flat, 'config' => ['amount' => 995], 'currency' => 'EUR', 'is_active' => true, 'sort' => 2]);
    characterisedProduct(2500, ['physical' => [], 'shippable' => ['weight_grams' => 400]]);

    // One request that carries a method id but no quote key, as an older Theme form sends it.
    $checkout = characterisedDetails(Livewire::test(CheckoutPage::class))
        ->update(updates: ['shipping_quote_key' => '', 'shipping_method_id' => $express->id])
        ->assertSet('shipping_quote_key', 'method:'.$express->id)
        ->assertViewHas('shippingTotal', fn ($shipping) => $shipping->amount === 995)
        ->call('continueStep')
        ->assertSet('step', CheckoutStep::Delivery->value)
        ->set('shipping_same_as_billing', false)
        ->set('shipping_name', 'Bob Receiver')
        ->set('shipping_line1', 'Damrak 5')
        ->set('shipping_city', 'Amsterdam')
        ->set('shipping_postal_code', '1012 LG')
        ->set('shipping_country', 'BE')
        ->assertSet('shipping_quote_key', 'method:'.$standard->id)
        ->assertSet('shipping_method_id', $standard->id)
        ->call('continueStep')
        ->assertSet('step', CheckoutStep::Payment->value)
        ->call('placeOrder');

    $order = Order::query()->sole();
    expect($order->shipping_same_as_billing)->toBeFalse()
        ->and($order->shipping_name)->toBe('Bob Receiver')
        ->and($order->shipping_country)->toBe('BE')
        ->and($order->billing_country)->toBe('NL')
        ->and($order->shipping_amount)->toBe(495)
        ->and($order->total_amount)->toBe(2995);
    $checkout->assertRedirectContains('/orders/'.$order->id.'/payment?access=');
});

test('a signed in customer can save the billing address as the default while ordering', function () {
    $user = characterisedCustomer();
    $customer = Customer::query()->where('user_id', $user->id)->firstOrFail();
    $work = CustomerAddress::query()->create(['customer_id' => $customer->id, 'label' => 'Work', 'name' => 'Carla Work', 'line1' => 'Rue Neuve 1', 'city' => 'Brussels', 'postal_code' => '1000', 'country' => 'BE', 'is_default_billing' => false]);
    characterisedProduct(1200);

    Livewire::actingAs($user)->test(CheckoutPage::class)
        ->assertSet('billing_line1', 'Rue Neuve 1')
        ->call('applySavedAddress', 999999)
        ->assertSet('billing_line1', 'Rue Neuve 1')
        ->set('billing_line1', 'Grote Markt 7')
        ->call('applySavedAddress', $work->id)
        ->assertSet('billing_line1', 'Rue Neuve 1')
        ->assertSet('billing_name', 'Carla Work')
        ->call('continueStep')
        ->set('save_billing_address', true)
        ->call('placeOrder');

    $saved = CustomerAddress::query()->where('customer_id', $customer->id)->where('is_default_billing', true)->sole();
    expect($saved->label)->toBe(__('customer.addresses.checkout_saved_label'))
        ->and($saved->line1)->toBe('Rue Neuve 1')
        ->and(Order::query()->sole()->billing_country)->toBe('BE');
});
