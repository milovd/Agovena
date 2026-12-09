<?php

declare(strict_types=1);

use Agovena\Modules\DigitalDelivery\DigitalSecretFulfillmentService;
use Agovena\Modules\DigitalDelivery\Models\DigitalSecretDelivery;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Customer\AddressData;
use App\Agovena\Customer\RegisterCustomer;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Payments\RecordManualPayment;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Product;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

// Module customer APIs (digital secrets, downloads, services, subscriptions, event tickets) still
// match guest purchases by email, so like the /account pages they need a verified address.
test('an unverified account with a guest buyer\'s email cannot read that buyer\'s digital secrets through the API', function () {
    $state = app(InstallationState::class);
    if ($state->notInstalled()) {
        $state->markInstalled();
    }
    app(SettingsRepository::class)->set('store', 'automatic_tax_rates', false);
    registerTestPendingPaymentGateway();
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);
    $staff = $this->createStaff();

    $product = Product::factory()->active()->create(['price_amount' => 1500]);
    app(ProductCapabilityManager::class)->enable($product, 'digital_secret', ['source' => 'pool']);
    $product = $product->fresh(['capabilities']);
    app(DigitalSecretFulfillmentService::class)->addPoolItems($product, ['KEY-VICTIM-9999']);

    app(CartService::class)->add($product->id, 1);
    $order = app(PlaceOrder::class)->handle([
        'customer_id' => null,
        'customer_name' => 'Guest Victim',
        'customer_email' => 'victim@example.test',
        'billing' => AddressData::fromArray([
            'name' => 'Guest Victim', 'line1' => 'Street 1', 'city' => 'Amsterdam',
            'postal_code' => '1000 AA', 'country' => 'NL',
        ]),
    ]);
    app(RecordManualPayment::class)->handle($order, $staff);
    $delivery = DigitalSecretDelivery::query()->where('order_id', $order->id)->firstOrFail();
    expect($delivery->customer_id)->toBeNull();

    // Same path as /register: user is created, email stays unverified.
    $attacker = app(RegisterCustomer::class)->handle([
        'name' => 'Attacker',
        'email' => 'victim@example.test',
        'password' => 'Attacker-Password-123!',
        'properties' => [],
    ]);
    expect($attacker->hasVerifiedEmail())->toBeFalse();
    auth()->logout();

    $token = $this->postJson('/api/v1/auth/tokens', [
        'email' => 'victim@example.test',
        'password' => 'Attacker-Password-123!',
        'name' => 'probe',
    ])->assertCreated()->json('token');

    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/digital-secrets')
        ->assertForbidden()
        ->assertJsonPath('code', 'email_unverified')
        ->assertDontSee('KEY-VICTIM-9999');

    // Once the address is verified the account may claim the guest purchase, like on /account.
    $attacker->forceFill(['email_verified_at' => now()])->save();
    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/digital-secrets')->assertOk();
});
