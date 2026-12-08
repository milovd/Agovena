<?php

declare(strict_types=1);

use App\Agovena\Cart\CartService;
use App\Agovena\Referrals\ReferralService;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Storefront\CheckoutPage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReferralAttribution;
use Livewire\Livewire;

function checkoutAsGuestWithReferralCookie(mixed $cookie): void
{
    $product = Product::factory()->active()->create(['price_amount' => 1500, 'currency' => 'EUR']);
    app(CartService::class)->add($product->id, 1);

    Livewire::withCookies([ReferralService::TRACKING_COOKIE => $cookie])
        ->test(CheckoutPage::class)
        ->set('customer_name', 'Ada Guest')
        ->set('customer_email', 'ada.referral@example.test')
        ->set('billing_name', 'Ada Guest')
        ->set('billing_line1', 'Keizersgracht 1')
        ->set('billing_city', 'Amsterdam')
        ->set('billing_postal_code', '1015 CJ')
        ->set('billing_country', 'NL')
        ->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect();
}

it('places the order without a referral when the tracking cookie is an array', function (): void {
    checkoutAsGuestWithReferralCookie(['visit_id' => '1', 'code' => 'ANY']);

    $order = Order::query()->latest('id')->firstOrFail();

    expect($order->customer_email)->toBe('ada.referral@example.test')
        ->and(ReferralAttribution::query()->count())->toBe(0);
});

it('still attributes the order when the tracking cookie is a valid string', function (): void {
    $referrer = Customer::factory()->create();
    app(SettingsRepository::class)->set('store', 'referrals_enabled', true);
    $service = app(ReferralService::class);
    $code = $service->createCode($referrer, 'COOKIE-REF');
    $visit = $service->recordVisit($code->code, hash('sha256', 'browser-cookie'));

    checkoutAsGuestWithReferralCookie($service->cookieValue($visit));

    $order = Order::query()->latest('id')->firstOrFail();

    expect(ReferralAttribution::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('treats any non-string tracking cookie as no referral', function (): void {
    $service = app(ReferralService::class);

    expect($service->visitFromCookie(['visit_id' => 1]))->toBeNull()
        ->and($service->visitFromCookie(null))->toBeNull()
        ->and($service->visitFromCookie(''))->toBeNull();
});
