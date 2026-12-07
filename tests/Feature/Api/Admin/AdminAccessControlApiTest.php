<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api lists staff users and creates one with a grantable role', function () {
    $owner = $this->createStaff();
    $token = $owner->createToken('Staff', ['users.view', 'users.create'])->plainTextToken;
    Role::findOrCreate('support', User::GUARD)->syncPermissions(['tickets.view']);
    $customerUser = User::factory()->create();

    $list = $this->asToken($token)->getJson('/api/v1/admin/users')->assertOk()->json('data');
    expect(array_column($list, 'id'))->toContain($owner->id)->not->toContain($customerUser->id)
        ->and($list[0])->not->toHaveKeys(['password', 'two_factor_secret', 'remember_token']);

    $created = $this->asToken($token)->postJson('/api/v1/admin/users', [
        'name' => 'Sam Support',
        'email' => 'sam@example.com',
        'password' => 'A-long-Passphrase-2026!',
        'role' => 'support',
    ])->assertCreated()
        ->assertJsonPath('data.email', 'sam@example.com')
        ->assertJsonPath('data.roles', ['support'])
        ->json('data');
    expect(User::query()->findOrFail($created['id'])->hasRole('support'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.created')->exists())->toBeTrue();

    $this->asToken($token)->getJson('/api/v1/admin/users?role=support')
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->asToken($token)->getJson('/api/v1/admin/users/'.$created['id'])->assertOk()->assertJsonPath('data.name', 'Sam Support');

    $this->asToken($token)->postJson('/api/v1/admin/users', ['name' => 'X', 'email' => 'sam@example.com', 'password' => 'short', 'role' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password', 'role']);
});

test('management api never lets staff grant a role with permissions they do not hold', function () {
    $manager = $this->createStaff([], ['users.view', 'users.create', 'users.update', 'tickets.view']);
    $token = $manager->createToken('Staff', ['users.create', 'users.update'])->plainTextToken;
    Role::findOrCreate('support', User::GUARD)->syncPermissions(['tickets.view']);
    Role::findOrCreate('finance', User::GUARD)->syncPermissions(['invoices.view', 'payments.refund']);
    $target = User::factory()->create();
    $target->assignRole('support');

    $this->asToken($token)->postJson('/api/v1/admin/users', [
        'name' => 'Escalation',
        'email' => 'escalate@example.com',
        'password' => 'A-long-Passphrase-2026!',
        'role' => 'finance',
    ])->assertUnprocessable()->assertJsonValidationErrors(['role']);

    $this->asToken($token)->patchJson('/api/v1/admin/users/'.$target->id, ['roles' => ['owner']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['roles.0']);

    $this->asToken($token)->patchJson('/api/v1/admin/users/'.$manager->id, ['roles' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['roles']);

    $this->asToken($token)->patchJson('/api/v1/admin/users/'.$target->id, ['roles' => []])
        ->assertOk()
        ->assertJsonPath('data.roles', []);
    expect($target->fresh()->roles)->toHaveCount(0);
});

test('management api manages roles within the staff member own permissions', function () {
    $owner = $this->createStaff();
    $token = $owner->createToken('Roles', ['roles.view', 'roles.create', 'roles.update', 'roles.delete'])->plainTextToken;

    $role = $this->asToken($token)->postJson('/api/v1/admin/roles', ['name' => 'warehouse', 'permissions' => ['orders.view', 'products.view']])
        ->assertCreated()
        ->assertJsonPath('data.name', 'warehouse')
        ->assertJsonPath('data.permissions', ['orders.view', 'products.view'])
        ->json('data');

    $this->asToken($token)->postJson('/api/v1/admin/roles', ['name' => 'Bad Name!', 'permissions' => ['not.a.permission']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'permissions.0']);

    $this->asToken($token)->patchJson('/api/v1/admin/roles/'.$role['id'], ['permissions' => ['orders.view']])
        ->assertOk()
        ->assertJsonPath('data.name', 'warehouse')
        ->assertJsonPath('data.permissions', ['orders.view']);

    $this->asToken($token)->getJson('/api/v1/admin/roles')->assertOk()->assertJsonFragment(['name' => 'warehouse', 'users_count' => 0]);
    $this->asToken($token)->getJson('/api/v1/admin/roles/'.$role['id'])->assertOk()->assertJsonPath('data.users_count', 0);

    $ownerRole = Role::findByName('owner', User::GUARD);
    $this->asToken($token)->patchJson('/api/v1/admin/roles/'.$ownerRole->id, ['name' => 'boss'])->assertForbidden();
    $this->asToken($token)->deleteJson('/api/v1/admin/roles/'.$ownerRole->id)->assertUnprocessable();

    $user = User::factory()->create();
    $user->assignRole('warehouse');
    $this->asToken($token)->deleteJson('/api/v1/admin/roles/'.$role['id'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
    $user->syncRoles([]);
    $this->asToken($token)->deleteJson('/api/v1/admin/roles/'.$role['id'])->assertOk();
    expect(Role::query()->where('name', 'warehouse')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'role.deleted')->exists())->toBeTrue();

    // A limited staff member cannot create a role that carries permissions they lack.
    $limited = $this->createStaff([], ['roles.create', 'orders.view']);
    $limitedToken = $limited->createToken('Limited', ['roles.create'])->plainTextToken;
    $this->asToken($limitedToken)->postJson('/api/v1/admin/roles', ['name' => 'sneaky', 'permissions' => ['orders.view', 'payments.refund']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['permissions']);
    expect(Role::query()->where('name', 'sneaky')->exists())->toBeFalse();
});
