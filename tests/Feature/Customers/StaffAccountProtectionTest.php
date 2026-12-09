<?php

declare(strict_types=1);

use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Customer\DeleteSelectedCustomers;
use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Agovena\Privacy\AnonymizeCustomer;
use App\Livewire\Admin\Customers\Index as AdminCustomerIndex;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Models\Customer;
use App\Models\CustomerCreditEntry;
use App\Models\CustomerPropertyValue;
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

/**
 * Everything staff can change on a customer besides the account itself: contact details,
 * saved addresses and the store credit balance.
 *
 * @return array<string, mixed>
 */
function staffAccountCustomerData(Customer $customer): array
{
    $customer->refresh();

    return [
        'name' => $customer->name,
        'email' => $customer->email,
        'properties' => CustomerPropertyValue::query()->where('customer_id', $customer->id)->orderBy('definition_id')->pluck('value', 'definition_id')->all(),
        'addresses' => $customer->addresses()->orderBy('id')->get(['label', 'line1', 'city', 'postal_code', 'company'])->toArray(),
        'credit_entries' => CustomerCreditEntry::query()->where('customer_id', $customer->id)->count(),
        'credit_balance' => app(CustomerCreditLedger::class)->balance($customer),
    ];
}

dataset('protected customer data actions', [
    'save contact details' => [fn ($component) => $component
        ->set('propertyValues.phone', '+31 20 000 0000')
        ->set('propertyValues.company_name', 'Qa Fix O1 BV')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Qa Street 1')
        ->set('propertyValues.city', 'Amsterdam')
        ->set('propertyValues.state', 'Qa State')
        ->set('propertyValues.zip', '1000 AA')
        ->call('saveProperties')],
    'credit the store balance' => [fn ($component) => $component
        ->set('entry_type', 'credit')->set('amount', 5000)->set('reason', 'Qa fix o1 goodwill')->call('adjustCredit')],
    'debit the store balance' => [fn ($component) => $component
        ->set('entry_type', 'debit')->set('amount', 100)->set('reason', 'Qa fix o1 correction')->call('adjustCredit')],
]);

it('refuses contact details and store credit changes on an owner account for a non-owner', function (Closure $action): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    app(CustomerCreditLedger::class)->credit($customer, 1000, 'Qa fix o1 opening balance');
    $before = staffAccountCustomerData($customer);
    $manager = staffAccountManager();

    $action(Livewire::actingAs($manager)->test(AdminCustomerShow::class, ['customer' => $customer]))->assertHasErrors('customer');

    expect(staffAccountCustomerData($customer))->toBe($before);
})->with('protected customer data actions');

it('refuses contact details and store credit changes on a staff account with more permissions than the actor', function (Closure $action): void {
    $senior = staffAccountWithRole('qa-fix-o1-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();
    app(CustomerCreditLedger::class)->credit($customer, 1000, 'Qa fix o1 opening balance');
    $before = staffAccountCustomerData($customer);
    $manager = staffAccountManager();

    $action(Livewire::actingAs($manager)->test(AdminCustomerShow::class, ['customer' => $customer]))->assertHasErrors('customer');

    expect(staffAccountCustomerData($customer))->toBe($before);
})->with('protected customer data actions');

it('does not ask a non-owner for a password before refusing a store credit change on an owner account', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $manager = $this->createStaff(['email' => 'qa-fix-o1-unconfirmed@example.com'], ['customers.view', 'customers.manage']);

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('amount', 100)->set('reason', 'Qa fix o1 unconfirmed')
        ->call('adjustCredit')
        ->assertHasErrors('customer')
        ->assertSet('showingPasswordConfirmation', false);
});

it('lets an owner change contact details and store credit of a staff account', function (): void {
    $owner = staffAccountOwner();
    staffAccountConfirmedPassword($owner);
    $senior = staffAccountWithRole('qa-fix-o1-senior', ['customers.view', 'customers.manage', 'settings.update']);
    $customer = $senior->ensureCustomer();

    Livewire::actingAs($owner)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('propertyValues.phone', '+31 20 111 1111')
        ->set('propertyValues.company_name', 'Qa Fix O1 BV')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Qa Street 2')
        ->set('propertyValues.city', 'Utrecht')
        ->set('propertyValues.state', 'Qa State')
        ->set('propertyValues.zip', '3500 AA')
        ->call('saveProperties')
        ->assertHasNoErrors()
        ->set('entry_type', 'credit')->set('amount', 2500)->set('reason', 'Qa fix o1 goodwill')
        ->call('adjustCredit')
        ->assertHasNoErrors();

    expect(app(CustomerPropertyService::class)->valuesMap($customer)['phone'] ?? null)->toBe('+31 20 111 1111')
        ->and(app(CustomerCreditLedger::class)->balance($customer))->toBe(2500);
});

it('lets a customer manager change contact details and store credit of a staff account with fewer permissions', function (): void {
    $junior = staffAccountWithRole('qa-fix-o1-junior', ['customers.view']);
    $customer = $junior->ensureCustomer();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('propertyValues.phone', '+31 20 222 2222')
        ->set('propertyValues.company_name', 'Qa Fix O1 BV')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Qa Street 3')
        ->set('propertyValues.city', 'Utrecht')
        ->set('propertyValues.state', 'Qa State')
        ->set('propertyValues.zip', '3500 AA')
        ->call('saveProperties')
        ->assertHasNoErrors()
        ->set('amount', 700)->set('reason', 'Qa fix o1 goodwill')
        ->call('adjustCredit')
        ->assertHasNoErrors();

    expect(app(CustomerCreditLedger::class)->balance($customer))->toBe(700);
});

it('keeps contact details and store credit editable for ordinary customer accounts', function (): void {
    $customer = Customer::factory()->create();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('propertyValues.phone', '+31 20 333 3333')
        ->set('propertyValues.company_name', 'Qa Fix O1 BV')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Qa Street 4')
        ->set('propertyValues.city', 'Utrecht')
        ->set('propertyValues.state', 'Qa State')
        ->set('propertyValues.zip', '3500 AA')
        ->call('saveProperties')
        ->assertHasNoErrors()
        ->set('amount', 900)->set('reason', 'Qa fix o1 goodwill')
        ->call('adjustCredit')
        ->assertHasNoErrors();

    expect(app(CustomerCreditLedger::class)->balance($customer))->toBe(900);
});

it('shows contact details and store credit read-only on a protected account and explains why', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->assertOk()
        ->assertSee(__('admin.customers.contact_protected'), false)
        ->assertSee(__('admin.customers.credit_protected'), false)
        ->assertDontSeeHtml('wire:submit="saveProperties"')
        ->assertDontSeeHtml('wire:submit="adjustCredit"');
});

it('keeps contact details and store credit forms for ordinary customer accounts', function (): void {
    $customer = Customer::factory()->create();
    $manager = staffAccountManager();

    Livewire::actingAs($manager)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->assertSeeHtml('wire:submit="saveProperties"')
        ->assertSeeHtml('wire:submit="adjustCredit"')
        ->assertDontSee(__('admin.customers.contact_protected'), false)
        ->assertDontSee(__('admin.customers.credit_protected'), false);
});

it('refuses staff attributed store credit entries on a protected account in the ledger itself', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();
    $before = staffAccountCustomerData($customer);
    $manager = staffAccountManager();

    expect(fn () => app(CustomerCreditLedger::class)->credit($customer, 500, 'Qa fix o1 forged', staff: $manager))
        ->toThrow(ValidationException::class);
    expect(fn () => app(CustomerCreditLedger::class)->debit($customer, 1, 'Qa fix o1 forged', staff: $manager))
        ->toThrow(ValidationException::class);
    expect(staffAccountCustomerData($customer))->toBe($before);
});

it('keeps system credit entries without a staff member possible on a protected account', function (): void {
    $owner = staffAccountOwner();
    $customer = $owner->ensureCustomer();

    app(CustomerCreditLedger::class)->credit($customer, 500, 'Qa fix o1 referral reward');

    expect(app(CustomerCreditLedger::class)->balance($customer))->toBe(500);
});

it('keeps owner and staff accounts out of a bulk delete, including staff with direct permissions only', function (): void {
    $owner = staffAccountOwner();
    $ownerCustomer = $owner->ensureCustomer();
    $direct = User::factory()->create(['email' => 'qa-fix-o1-direct-'.uniqid().'@example.com']);
    $direct->forceFill(['email_verified_at' => now()])->save();
    $direct->givePermissionTo(Permission::findOrCreate('settings.update', User::GUARD));
    $directCustomer = $direct->ensureCustomer();
    $ordinary = Customer::factory()->create();
    $manager = staffAccountManager();

    $result = app(DeleteSelectedCustomers::class)->handle([$ownerCustomer->id, $directCustomer->id, $ordinary->id], $manager);

    expect($result['deleted'])->toBe(1)
        ->and($result['kept'])->toBe(2)
        ->and($ownerCustomer->fresh()?->anonymized_at)->toBeNull()
        ->and($directCustomer->fresh()?->anonymized_at)->toBeNull()
        ->and($ordinary->fresh()?->anonymized_at)->not->toBeNull();
});
