<?php

declare(strict_types=1);

use App\Agovena\Customer\ChangeCustomerPassword;
use App\Agovena\Customer\SetCustomerPassword;
use App\Agovena\Staff\CreateOwnerStaff;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Customer\Account\Profile;
use App\Livewire\Customer\Account\Security;
use App\Livewire\Customer\Auth\ResetPassword;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

/*
 * A new password ends every API token of the account, whichever way the password changed:
 * the user's own change, a reset link from the mail, a password set by staff or the owner
 * command on an existing email. A token copied from the account before the change must not
 * keep working with the old credentials.
 */

uses(CreatesStaff::class, ApiTokenRequests::class);

function tokenRevocationCustomer(): Customer
{
    $customer = Customer::factory()->create();
    $customer->user?->forceFill(['email_verified_at' => now()])->save();

    return $customer->fresh() ?? $customer;
}

function tokenRevocationUser(Customer $customer): User
{
    $user = $customer->user;
    assert($user instanceof User);

    return $user;
}

function tokenRevocationDatabaseSession(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.40',
        'user_agent' => 'Firefox/120.0',
        'payload' => base64_encode('payload'),
        'last_activity' => now()->getTimestamp(),
    ]);
}

test('a token issued before your own password change no longer reaches the API', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $token = $user->createToken('Integration', ['account.read'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/me')->assertOk();

    app(ChangeCustomerPassword::class)->handle($customer, 'password', 'Brand-New-Password-73!');

    $this->asToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0);
});

test('changing your own password on the profile page revokes every token of that account only', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $user->createToken('First', ['account.read']);
    $user->createToken('Second', ['orders.read']);
    $otherUser = tokenRevocationUser(tokenRevocationCustomer());
    $otherUser->createToken('Untouched', ['account.read']);

    Livewire::actingAs($user, 'web')
        ->test(Profile::class)
        ->set('current_password', 'password')
        ->set('password', 'Brand-New-Password-73!')
        ->set('password_confirmation', 'Brand-New-Password-73!')
        ->call('changePassword')
        ->assertHasNoErrors()
        ->assertSet('passwordStatus', 'Password updated. 2 API tokens of this account were revoked.')
        ->assertSee('Password updated. 2 API tokens of this account were revoked.');

    expect($user->tokens()->count())->toBe(0)
        ->and($otherUser->tokens()->count())->toBe(1);
});

test('a password change without tokens keeps the short confirmation', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);

    Livewire::actingAs($user, 'web')
        ->test(Profile::class)
        ->set('current_password', 'password')
        ->set('password', 'Brand-New-Password-73!')
        ->set('password_confirmation', 'Brand-New-Password-73!')
        ->call('changePassword')
        ->assertHasNoErrors()
        ->assertSee(__('customer.profile.password_changed'))
        ->assertSet('passwordStatus', __('customer.profile.password_changed'));
});

test('a refused password change keeps the tokens', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $user->createToken('Integration', ['account.read']);

    expect(fn () => app(ChangeCustomerPassword::class)->handle($customer, 'not-the-password', 'Brand-New-Password-73!'))
        ->toThrow(ValidationException::class);

    expect($user->tokens()->count())->toBe(1);
});

test('a password reset from the mail revokes every token and every database session', function () {
    config(['session.driver' => 'database']);
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $token = $user->createToken('Integration', ['account.read'])->plainTextToken;
    tokenRevocationDatabaseSession($user, 'session-before-reset');
    $resetToken = Password::broker('users')->createToken($user);

    Livewire::test(ResetPassword::class, ['token' => $resetToken])
        ->set('email', $user->email)
        ->set('password', 'Reset-Password-Value-58!')
        ->set('password_confirmation', 'Reset-Password-Value-58!')
        ->call('resetPassword')
        ->assertHasNoErrors();

    expect(PersonalAccessToken::findToken($token))->toBeNull()
        ->and(DB::table('sessions')->where('id', 'session-before-reset')->exists())->toBeFalse();
});

test('a reset with an invalid link keeps the tokens', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $user->createToken('Integration', ['account.read']);

    Livewire::test(ResetPassword::class, ['token' => 'not-a-valid-reset-token'])
        ->set('email', $user->email)
        ->set('password', 'Reset-Password-Value-58!')
        ->set('password_confirmation', 'Reset-Password-Value-58!')
        ->call('resetPassword')
        ->assertHasErrors('email');

    expect($user->tokens()->count())->toBe(1);
});

test('staff setting a password revokes every token of that account', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $token = $user->createToken('Integration', ['account.read'])->plainTextToken;
    $staff = $this->createStaff();
    $staffToken = $staff->createToken('Staff own token', ['*']);

    Livewire::actingAs($staff, 'web')
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('password', 'Staff-Chosen-Password-64!')
        ->set('password_confirmation', 'Staff-Chosen-Password-64!')
        ->call('changePassword')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors()
        ->assertSee(__('admin.customers.password_changed'));

    $this->asToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0)
        ->and(PersonalAccessToken::query()->whereKey($staffToken->accessToken->getKey())->exists())->toBeTrue();
});

test('the set-password action revokes tokens for every caller', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $user->createToken('Integration', ['account.read']);

    app(SetCustomerPassword::class)->handle($customer, 'Staff-Chosen-Password-64!');

    expect($user->tokens()->count())->toBe(0);
});

test('the owner command on an existing email revokes its tokens and sessions', function () {
    config(['session.driver' => 'database']);
    $owner = app(CreateOwnerStaff::class)('Owner', 'qa-r1-owner@example.com', 'First-Owner-Password-91!');
    $owner->createToken('Integration', ['*']);
    tokenRevocationDatabaseSession($owner, 'owner-session-before-reset');

    app(CreateOwnerStaff::class)('Owner', 'qa-r1-owner@example.com', 'Second-Owner-Password-92!');

    expect($owner->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'owner-session-before-reset')->exists())->toBeFalse();
});

test('logging out other devices keeps API tokens, they are managed on the tokens page', function () {
    $customer = tokenRevocationCustomer();
    $user = tokenRevocationUser($customer);
    $user->createToken('Integration', ['account.read']);

    Livewire::actingAs($user, 'web')
        ->test(Security::class)
        ->set('logoutPassword', 'password')
        ->call('logoutOtherDevices')
        ->assertHasNoErrors();

    expect($user->tokens()->count())->toBe(1);
});
