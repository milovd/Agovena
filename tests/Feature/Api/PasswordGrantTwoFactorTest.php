<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function sec1CurrentTotp(User $user): string
{
    return (new Google2FA)->getCurrentOtp((string) $user->two_factor_secret);
}

test('the password grant refuses an account with two-factor when no code is sent', function () {
    $staff = $this->createStaff([], ['customers.view', 'discounts.manage']);

    $this->postJson('/api/v1/auth/tokens', [
        'email' => $staff->email,
        'password' => 'password',
        'name' => 'Script',
        'abilities' => ['customers.view', 'discounts.manage'],
    ])->assertForbidden()->assertJsonPath('code', 'two_factor_required');

    expect($staff->tokens()->count())->toBe(0);
});

test('the password grant refuses a wrong two-factor code', function () {
    $staff = $this->createStaff([], ['customers.view']);

    $this->postJson('/api/v1/auth/tokens', [
        'email' => $staff->email,
        'password' => 'password',
        'name' => 'Script',
        'abilities' => ['customers.view'],
        'two_factor_code' => sec1CurrentTotp($staff) === '000000' ? '111111' : '000000',
    ])->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');

    expect($staff->tokens()->count())->toBe(0);
});

test('the password grant issues a token with a valid two-factor code', function () {
    $staff = $this->createStaff([], ['customers.view']);

    $this->postJson('/api/v1/auth/tokens', [
        'email' => $staff->email,
        'password' => 'password',
        'name' => 'Script',
        'abilities' => ['customers.view'],
        'two_factor_code' => sec1CurrentTotp($staff),
    ])->assertCreated();

    expect($staff->tokens()->count())->toBe(1);
});

test('customers without two-factor still get a token from the password alone', function () {
    $customer = Customer::factory()->create();

    $this->postJson('/api/v1/auth/tokens', ['email' => $customer->email, 'password' => 'password', 'name' => 'App'])
        ->assertCreated();
});

test('the management API refuses a browser session of staff without two-factor', function () {
    $staff = $this->createStaff([], ['products.view'], withTwoFactor: false);

    $this->actingAs($staff)
        ->getJson('/api/v1/admin/products')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');
});

test('the management API refuses a browser session without Admin access', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->getJson('/api/v1/admin/products')
        ->assertForbidden();
});

test('the management API still accepts a browser session of staff with two-factor', function () {
    $staff = $this->createStaff([], ['products.view']);

    $this->actingAs($staff)->getJson('/api/v1/admin/products')->assertOk();
});

test('an extra Authorization header does not turn a browser session into a token request', function () {
    $staff = $this->createStaff([], ['products.view'], withTwoFactor: false);

    $this->actingAs($staff)
        ->withHeader('Authorization', 'Bearer not-a-real-token')
        ->getJson('/api/v1/admin/products')
        ->assertForbidden()
        ->assertJsonPath('code', 'two_factor_required');
});

test('a bearer token issued in Admin keeps working without a browser session', function () {
    $staff = $this->createStaff([], ['products.view'], withTwoFactor: false);
    $token = $staff->createToken('Integration', ['products.view'])->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/admin/products')->assertOk();
});
