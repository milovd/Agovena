<?php

declare(strict_types=1);

use App\Agovena\Auth\TotpTwoFactor;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

/**
 * @param  list<string>  $permissions
 */
function apiStaffAccount(string $role, array $permissions): User
{
    $roleModel = Role::findOrCreate($role, User::GUARD);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, User::GUARD);
    }
    $roleModel->syncPermissions($permissions);
    $user = User::factory()->create(['email' => 'qa-fix-c1-api-'.$role.'-'.uniqid().'@example.com']);
    $user->forceFill([
        'email_verified_at' => now(),
        'two_factor_secret' => app(TotpTwoFactor::class)->generateSecret(),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $user->syncRoles([$roleModel]);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function apiStaffSnapshot(User $user): array
{
    $user->refresh();

    return [
        'name' => $user->name,
        'email' => $user->email,
        'password' => $user->password,
        'two_factor_confirmed_at' => (string) $user->two_factor_confirmed_at,
        'email_verified_at' => (string) $user->email_verified_at,
        'anonymized_at' => $user->anonymized_at,
        'customer_email' => $user->customer()->first()?->email,
    ];
}

test('management api refuses customer account actions on an owner for a customers.manage token of a non-owner', function () {
    Notification::fake();
    $owner = $this->createStaff(['email' => 'qa-fix-c1-api-owner@example.com']);
    $customer = $owner->ensureCustomer();
    $before = apiStaffSnapshot($owner);
    $manager = apiStaffAccount('qa-fix-c1-api-manager', ['customers.view', 'customers.manage']);
    $token = $manager->createToken('Customers', ['customers.manage'])->plainTextToken;
    $base = '/api/v1/admin/customers/'.$customer->id;

    $this->asToken($token)->patchJson($base, ['email' => 'qa-fix-c1-api-takeover@example.com'])
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson($base.'/two-factor/disable')
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson($base.'/email-verification', ['verified' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson($base.'/password-reset')
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson($base.'/anonymize')
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->deleteJson($base)
        ->assertUnprocessable()->assertJsonValidationErrors('customer');

    Notification::assertNothingSent();
    expect(apiStaffSnapshot($owner))->toBe($before);
});

test('management api refuses customer account actions on staff with more permissions than the token owner', function () {
    $senior = apiStaffAccount('qa-fix-c1-api-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();
    $before = apiStaffSnapshot($senior);
    $manager = apiStaffAccount('qa-fix-c1-api-manager', ['customers.view', 'customers.manage']);
    $token = $manager->createToken('Customers', ['customers.manage'])->plainTextToken;
    $base = '/api/v1/admin/customers/'.$customer->id;

    $this->asToken($token)->postJson($base.'/two-factor/disable')
        ->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->asToken($token)->postJson($base.'/anonymize')
        ->assertUnprocessable()->assertJsonValidationErrors('customer');

    expect(apiStaffSnapshot($senior))->toBe($before);
});

test('management api lets an owner token change and anonymize a staff account', function () {
    $owner = $this->createStaff(['email' => 'qa-fix-c1-api-owner@example.com']);
    $token = $owner->createToken('Customers', ['customers.manage'])->plainTextToken;
    $senior = apiStaffAccount('qa-fix-c1-api-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();
    $base = '/api/v1/admin/customers/'.$customer->id;

    $this->asToken($token)->postJson($base.'/two-factor/disable')
        ->assertOk()->assertJsonPath('data.two_factor_enabled', false);
    $this->asToken($token)->postJson($base.'/anonymize')->assertOk();

    expect($senior->fresh()?->anonymized_at)->not->toBeNull();
});
