<?php

declare(strict_types=1);

use Agovena\Modules\DigitalDelivery\Http\Livewire\Admin\CustomerSecrets;
use Agovena\Modules\DigitalDelivery\Http\Livewire\Admin\SecretsIndex;
use Agovena\Modules\DigitalDelivery\Models\DigitalSecretDelivery;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function (): void {
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);
});

function passwordGateSecret(Customer $customer, string $plain): DigitalSecretDelivery
{
    $delivery = new DigitalSecretDelivery([
        'order_id' => Order::factory()->create(['customer_id' => $customer->id])->id,
        'product_id' => Product::factory()->active()->create(['name' => 'Licence product'])->id,
        'customer_id' => $customer->id,
        'customer_email' => $customer->email,
        'source' => DigitalSecretDelivery::SOURCE_MANUAL,
        'status' => DigitalSecretDelivery::STATUS_DELIVERED,
    ]);
    $delivery->setPlainValue($plain);
    $delivery->save();

    return $delivery;
}

/*
 * Digital Delivery 1.1.3 asks for the password before revealing or revoking a secret and
 * locks the revealed id. Released Modules before 1.1.3 do neither and are skipped here;
 * operators get the gate by updating the Module.
 */
const DIGITAL_DELIVERY_PASSWORD_GATE_VERSION = '1.1.3';

test('revealing a delivered secret asks for the password and keeps the value hidden without it', function (): void {
    skipWhenModuleOlderThan('digital-delivery', DIGITAL_DELIVERY_PASSWORD_GATE_VERSION, 'the recent password on secret reveal and revoke');
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0001');

    Livewire::actingAs($this->createStaff())
        ->test(CustomerSecrets::class, ['customer' => $customer])
        ->call('reveal', $delivery->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'reveal')
        ->assertSet('revealedId', null)
        ->assertSee(__('admin.security.confirm_password_title'))
        ->assertDontSee('SECRET-PW-GATE-0001');
});

test('confirming the password reveals the secret', function (): void {
    skipWhenModuleOlderThan('digital-delivery', DIGITAL_DELIVERY_PASSWORD_GATE_VERSION, 'the recent password on secret reveal and revoke');
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0002');

    Livewire::actingAs($this->createStaff())
        ->test(CustomerSecrets::class, ['customer' => $customer])
        ->call('reveal', $delivery->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSet('revealedId', $delivery->id)
        ->assertSee('SECRET-PW-GATE-0002');
});

test('the revealed secret cannot be chosen by changing Livewire state', function (): void {
    skipWhenModuleOlderThan('digital-delivery', DIGITAL_DELIVERY_PASSWORD_GATE_VERSION, 'the recent password on secret reveal and revoke');
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0003');

    Livewire::actingAs($this->createStaff())
        ->test(CustomerSecrets::class, ['customer' => $customer])
        ->set('revealedId', $delivery->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('revoking a delivered secret asks for the password and keeps customer access without it', function (): void {
    skipWhenModuleOlderThan('digital-delivery', DIGITAL_DELIVERY_PASSWORD_GATE_VERSION, 'the recent password on secret reveal and revoke');
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0004');

    Livewire::actingAs($this->createStaff())
        ->test(SecretsIndex::class)
        ->call('revoke', $delivery->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->assertSet('pendingPasswordAction', 'revoke')
        ->assertSee(__('admin.security.confirm_password_title'));

    expect($delivery->fresh()->isDelivered())->toBeTrue()
        ->and($delivery->fresh()->revoked_at)->toBeNull();
});

test('confirming the password resumes revoking the secret', function (): void {
    skipWhenModuleOlderThan('digital-delivery', DIGITAL_DELIVERY_PASSWORD_GATE_VERSION, 'the recent password on secret reveal and revoke');
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0005');

    Livewire::actingAs($this->createStaff())
        ->test(SecretsIndex::class)
        ->call('revoke', $delivery->id)
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSet('showingPasswordConfirmation', false)
        ->assertSee(__('digital-delivery::admin.revoked'));

    expect($delivery->fresh()->isRevoked())->toBeTrue();
});

test('view-only staff are refused before the secret password prompt', function (string $component, string $action): void {
    $customer = Customer::factory()->create();
    $delivery = passwordGateSecret($customer, 'SECRET-PW-GATE-0006');
    $params = $component === CustomerSecrets::class ? ['customer' => $customer] : [];

    Livewire::actingAs($this->createStaff(permissions: ['digital_delivery.view']))
        ->test($component, $params)
        ->call($action, $delivery->id)
        ->assertForbidden();

    expect($delivery->fresh()->isDelivered())->toBeTrue();
})->with([
    'reveal' => [CustomerSecrets::class, 'reveal'],
    'revoke' => [SecretsIndex::class, 'revoke'],
]);
