<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Privacy\AnonymizeCustomer;
use App\Livewire\Admin\Customers\Index as AdminCustomerIndex;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

beforeEach(function (): void {
    // Syncs registered permissions and marks the installation as done.
    $this->createStaff(['email' => 'qa-fix-c1-bootstrap@example.com'], ['dashboard.view']);
});

function staffAccountConfirmedPassword(User $actor): void
{
    test()->withSession([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $actor->id,
    ]);
}

/**
 * A staff member with only customer management rights (no owner, no settings).
 */
function staffAccountManager(): User
{
    $manager = staffAccountWithRole('qa-fix-c1-manager', ['customers.view', 'customers.manage']);
    staffAccountConfirmedPassword($manager);

    return $manager;
}

/**
 * @param  list<string>  $permissions
 */
function staffAccountWithRole(string $role, array $permissions, bool $twoFactor = true): User
{
    $roleModel = Role::findOrCreate($role, User::GUARD);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, User::GUARD);
    }
    $roleModel->syncPermissions($permissions);

    $user = User::factory()->create(['email' => 'qa-fix-c1-'.$role.'-'.uniqid().'@example.com']);
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->syncRoles([$roleModel]);
    if ($twoFactor) {
        $user->forceFill([
            'two_factor_secret' => app(TotpTwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    return $user;
}

function staffAccountOwner(bool $twoFactor = true): User
{
    $owner = User::factory()->create(['email' => 'qa-fix-c1-owner-'.uniqid().'@example.com']);
    $owner->forceFill(['email_verified_at' => now()])->save();
    $owner->assignRole('owner');
    if ($twoFactor) {
        $owner->forceFill([
            'two_factor_secret' => app(TotpTwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    return $owner;
}

/**
 * @return array<string, mixed>
 */
function staffAccountSnapshot(User $user): array
{
    $user->refresh();
    $customer = $user->customer()->first();

    return [
        'name' => $user->name,
        'email' => $user->email,
        'password' => $user->password,
        'two_factor_confirmed_at' => (string) $user->two_factor_confirmed_at,
        'email_verified_at' => (string) $user->email_verified_at,
        'anonymized_at' => $user->anonymized_at,
        'customer_email' => $customer?->email,
        'customer_anonymized_at' => $customer?->anonymized_at,
    ];
}

dataset('protected account actions', [
    'save profile' => [fn ($component) => $component->set('email', 'qa-fix-c1-taken@example.com')->call('saveProfile')],
    'disable two factor' => [fn ($component) => $component->call('disableTwoFactor')],
    'mark email unverified' => [fn ($component) => $component->call('markEmailUnverified')],
    'anonymize' => [fn ($component) => $component->call('anonymize')],
    'full delete' => [fn ($component) => $component->call('fullDelete')],
]);

it('refuses customer actions on an owner account for a non-owner with customers.manage', function (Closure $action): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $before = staffAccountSnapshot($owner);
    $manager = staffAccountManager();

    $component = Livewire::actingAs($manager)->test(AdminCustomerShow::class, ['customer' => $customer]);
    $action($component)->assertHasErrors();

    expect(staffAccountSnapshot($owner))->toBe($before)
        ->and(User::query()->whereKey($owner->id)->exists())->toBeTrue();
})->with('protected account actions');

it('refuses customer actions on a staff account with more permissions than the actor', function (Closure $action): void {
    $senior = staffAccountWithRole('qa-fix-c1-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();
    $before = staffAccountSnapshot($senior);
    $manager = staffAccountManager();

    $component = Livewire::actingAs($manager)->test(AdminCustomerShow::class, ['customer' => $customer]);
    $action($component)->assertHasErrors();

    expect(staffAccountSnapshot($senior))->toBe($before);
})->with('protected account actions');

it('refuses a password change on an owner account without two factor for a non-owner', function (): void {
    $owner = staffAccountOwner(twoFactor: false);
    $customer = $owner->ensureCustomer();
    $before = staffAccountSnapshot($owner);
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('password', 'Qa-fix-C1-takeover-9!')
        ->set('password_confirmation', 'Qa-fix-C1-takeover-9!')
        ->call('changePassword')
        ->assertHasErrors('password');

    expect(staffAccountSnapshot($owner))->toBe($before);
});

it('refuses deleting an owner account from the customer list for a non-owner', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $before = staffAccountSnapshot($owner);
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerIndex::class)
        ->call('deleteCustomer', $customer->id)
        ->assertHasErrors('customer');

    expect(staffAccountSnapshot($owner))->toBe($before);
});

it('refuses anonymizing or deleting your own staff account through customer actions', function (): void {
    $manager = staffAccountManager();
    $customer = $manager->ensureCustomer();
    $before = staffAccountSnapshot($manager);

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->call('anonymize')
        ->assertHasErrors('customer');
    Livewire::actingAs($manager)
        ->test(AdminCustomerIndex::class)
        ->call('deleteCustomer', $customer->id)
        ->assertHasErrors('customer');

    expect(staffAccountSnapshot($manager))->toBe($before);
});

it('lets an owner change and anonymize a staff account', function (): void {
    $owner = staffAccountOwner();
    staffAccountConfirmedPassword($owner);
    $senior = staffAccountWithRole('qa-fix-c1-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();

    Livewire::actingAs($owner)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('email', 'qa-fix-c1-renamed@example.com')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->call('disableTwoFactor')
        ->assertHasNoErrors()
        ->call('anonymize')
        ->assertHasNoErrors();

    $senior->refresh();
    expect($senior->hasTwoFactorEnabled())->toBeFalse()
        ->and($senior->anonymized_at)->not->toBeNull();
});

it('lets a customer manager change a staff account with fewer permissions', function (): void {
    $junior = staffAccountWithRole('qa-fix-c1-junior', ['customers.view']);
    $customer = $junior->ensureCustomer();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('email', 'qa-fix-c1-junior-new@example.com')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->call('disableTwoFactor')
        ->assertHasNoErrors();

    $junior->refresh();
    expect($junior->email)->toBe('qa-fix-c1-junior-new@example.com')
        ->and($junior->hasTwoFactorEnabled())->toBeFalse();
});

it('keeps every account action available for ordinary customer accounts', function (): void {
    $customer = Customer::factory()->create(['email' => 'qa-fix-c1-shopper@example.com']);
    $customer->user?->forceFill(['email' => 'qa-fix-c1-shopper@example.com'])->save();
    $other = Customer::factory()->create();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('email', 'qa-fix-c1-shopper-new@example.com')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->set('password', 'Qa-fix-C1-shopper-9!')
        ->set('password_confirmation', 'Qa-fix-C1-shopper-9!')
        ->call('changePassword')
        ->assertHasNoErrors()
        ->call('markEmailUnverified')
        ->assertHasNoErrors()
        ->call('anonymize')
        ->assertHasNoErrors();
    Livewire::actingAs($manager)
        ->test(AdminCustomerIndex::class)
        ->call('deleteCustomer', $other->id)
        ->assertHasNoErrors();

    expect($customer->fresh()?->anonymized_at)->not->toBeNull()
        ->and($other->fresh()?->anonymized_at)->not->toBeNull();
});

it('hides account actions on a protected account and explains why', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->assertOk()
        ->assertSee(__('admin.customers.account_protected'), false)
        ->assertDontSeeHtml('wire:submit="saveProfile"')
        ->assertDontSeeHtml('wire:click="disableTwoFactor"')
        ->assertDontSeeHtml('wire:click="markEmailUnverified"')
        ->assertDontSeeHtml('wire:click="anonymize"');
    Livewire::actingAs($manager)
        ->test(AdminCustomerIndex::class)
        ->assertDontSeeHtml('wire:click="deleteCustomer('.$customer->id.')"')
        ->assertDontSeeHtml('wire:click="deleteCustomer('.$manager->ensureCustomer()->id.')"');
});

it('refuses anonymizing a protected account in the domain action itself', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $before = staffAccountSnapshot($owner);
    $manager = staffAccountManager();

    expect(fn () => app(AnonymizeCustomer::class)->handle($customer, $manager))
        ->toThrow(ValidationException::class);
    expect(staffAccountSnapshot($owner))->toBe($before);
});
