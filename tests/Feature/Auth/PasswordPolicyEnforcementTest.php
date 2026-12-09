<?php

declare(strict_types=1);

use App\Agovena\Api\OpenApiDocument;
use App\Agovena\Auth\ConfirmsRecentPassword;
use App\Agovena\Customer\ChangeCustomerPassword;
use App\Agovena\Customer\SetCustomerPassword;
use App\Agovena\Installation\InstallAgovena;
use App\Agovena\Installation\InstallationException;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Installation\InstallRequest;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\Customers\Index as AdminCustomerIndex;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Customer\Account\Profile;
use App\Livewire\Customer\Auth\Login;
use App\Livewire\Customer\Auth\Register;
use App\Livewire\Customer\Auth\ResetPassword;
use App\Livewire\Installer\Wizard;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

const QA_SEC2_STRONG_PASSWORD = 'Agovena-Pass-2026!';
const QA_SEC2_WEAK_PASSWORD = 'password123';

function qaSec2AsConfirmedStaff(User $staff): void
{
    test()->withSession([
        ConfirmsRecentPassword::SESSION_KEY => time(),
        ConfirmsRecentPassword::SESSION_USER_KEY => $staff->id,
    ]);
}

test('registration rejects a password that misses the policy', function () {
    app(SettingsRepository::class)->set('store', 'customer_registration', 'optional');

    Livewire::test(Register::class)
        ->set('name', 'QA Sec2 Weak')
        ->set('email', 'qa-sec2-weak@example.com')
        ->set('password', QA_SEC2_WEAK_PASSWORD)
        ->set('password_confirmation', QA_SEC2_WEAK_PASSWORD)
        ->call('register')
        ->assertHasErrors(['password']);

    expect(User::query()->where('email', 'qa-sec2-weak@example.com')->exists())->toBeFalse();
});

test('registration accepts a password that meets the policy', function () {
    app(SettingsRepository::class)->set('store', 'customer_registration', 'optional');

    Livewire::test(Register::class)
        ->set('name', 'QA Sec2 Strong')
        ->set('email', 'qa-sec2-strong@example.com')
        ->set('password', QA_SEC2_STRONG_PASSWORD)
        ->set('password_confirmation', QA_SEC2_STRONG_PASSWORD)
        ->set('propertyValues.phone', '+31 20 123 4567')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Customer Street 1')
        ->set('propertyValues.city', 'Amsterdam')
        ->set('propertyValues.state', 'Noord-Holland')
        ->set('propertyValues.zip', '1000 AA')
        ->call('register')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'qa-sec2-strong@example.com')->exists())->toBeTrue();
});

test('password reset rejects a password that misses the policy', function () {
    $customer = Customer::factory()->create(['email' => 'qa-sec2-reset@example.com']);
    $user = $customer->user;
    $token = Password::broker('users')->createToken($user);
    $before = $user->password;

    Livewire::test(ResetPassword::class, ['token' => $token])
        ->set('email', 'qa-sec2-reset@example.com')
        ->set('password', QA_SEC2_WEAK_PASSWORD)
        ->set('password_confirmation', QA_SEC2_WEAK_PASSWORD)
        ->call('resetPassword')
        ->assertHasErrors(['password']);

    expect($user->fresh()->password)->toBe($before);
});

test('changing the password in the account rejects a password that misses the policy', function () {
    $customer = Customer::factory()->create(['password' => 'legacy-pass']);
    $before = $customer->user->password;

    Livewire::actingAs($customer->user)
        ->test(Profile::class)
        ->set('current_password', 'legacy-pass')
        ->set('password', QA_SEC2_WEAK_PASSWORD)
        ->set('password_confirmation', QA_SEC2_WEAK_PASSWORD)
        ->call('changePassword')
        ->assertHasErrors(['password']);

    expect($customer->user->fresh()->password)->toBe($before);
});

test('the change password action refuses a password that misses the policy', function () {
    $customer = Customer::factory()->create(['password' => 'legacy-pass']);

    expect(fn () => app(ChangeCustomerPassword::class)->handle($customer, 'legacy-pass', QA_SEC2_WEAK_PASSWORD))
        ->toThrow(ValidationException::class);
    expect(Hash::check('legacy-pass', $customer->user->fresh()->password))->toBeTrue();
});

test('the set password action refuses a password that misses the policy', function () {
    $customer = Customer::factory()->create(['password' => 'legacy-pass']);

    expect(fn () => app(SetCustomerPassword::class)->handle($customer, QA_SEC2_WEAK_PASSWORD))
        ->toThrow(ValidationException::class);
    expect(Hash::check('legacy-pass', $customer->user->fresh()->password))->toBeTrue();

    app(SetCustomerPassword::class)->handle($customer, QA_SEC2_STRONG_PASSWORD);
    expect(Hash::check(QA_SEC2_STRONG_PASSWORD, $customer->user->fresh()->password))->toBeTrue();
});

test('Admin setting a customer password rejects a password that misses the policy', function () {
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    qaSec2AsConfirmedStaff($staff);
    $customer = Customer::factory()->create(['password' => 'legacy-pass']);

    Livewire::actingAs($staff)
        ->test(AdminCustomerShow::class, ['customer' => $customer])
        ->set('password', QA_SEC2_WEAK_PASSWORD)
        ->set('password_confirmation', QA_SEC2_WEAK_PASSWORD)
        ->call('changePassword')
        ->assertHasErrors(['password']);

    expect(Hash::check('legacy-pass', $customer->user->fresh()->password))->toBeTrue();
});

test('Admin creating a staff account rejects a password that misses the policy', function () {
    $owner = $this->createStaff();
    qaSec2AsConfirmedStaff($owner);
    Role::findOrCreate('support', User::GUARD)->syncPermissions(['tickets.view']);

    Livewire::actingAs($owner)
        ->test(AdminCustomerIndex::class)
        ->call('createUser')
        ->set('userName', 'QA Sec2 Staff')
        ->set('userEmail', 'qa-sec2-staff@example.com')
        ->set('userPassword', QA_SEC2_WEAK_PASSWORD)
        ->set('userRole', 'support')
        ->call('saveUser')
        ->assertHasErrors(['userPassword']);

    expect(User::query()->where('email', 'qa-sec2-staff@example.com')->exists())->toBeFalse();
});

test('the installer owner step rejects a password that misses the policy', function () {
    app(InstallationState::class)->reset();

    Livewire::test(Wizard::class)
        ->call('next')
        ->assertSet('step', 'owner')
        ->set('ownerName', 'QA Sec2 Owner')
        ->set('ownerEmail', 'qa-sec2-owner@example.com')
        ->set('ownerPassword', QA_SEC2_WEAK_PASSWORD)
        ->set('ownerPasswordConfirmation', QA_SEC2_WEAK_PASSWORD)
        ->call('next')
        ->assertHasErrors(['ownerPassword'])
        ->assertSet('step', 'owner');
});

test('the install action refuses an owner password that misses the policy', function () {
    app(InstallationState::class)->reset();

    expect(fn () => app(InstallAgovena::class)(new InstallRequest(
        ownerName: 'QA Sec2 Owner',
        ownerEmail: 'qa-sec2-owner@example.com',
        ownerPassword: QA_SEC2_WEAK_PASSWORD,
        siteName: 'QA Shop',
        locale: 'en',
        timezone: 'UTC',
        currencyCode: 'EUR',
        themeId: 'default',
    )))->toThrow(InstallationException::class);

    expect(app(InstallationState::class)->notInstalled())->toBeTrue();
});

test('the install command refuses an owner password that misses the policy', function () {
    app(InstallationState::class)->reset();

    $this->artisan('agovena:install', [
        '--no-interaction' => true,
        '--name' => 'QA Sec2 Owner',
        '--email' => 'qa-sec2-owner@example.com',
        '--password' => QA_SEC2_WEAK_PASSWORD,
        '--site-name' => 'QA Shop',
        '--locale' => 'en',
        '--timezone' => 'UTC',
        '--currency' => 'EUR',
        '--theme' => 'default',
    ])->expectsOutputToContain('uppercase')->assertFailed();

    expect(User::query()->where('email', 'qa-sec2-owner@example.com')->exists())->toBeFalse();
});

test('the create owner command refuses a password that misses the policy', function () {
    $this->artisan('agovena:create-owner', [
        'email' => 'qa-sec2-owner@example.com',
        '--name' => 'QA Sec2 Owner',
        '--password' => QA_SEC2_WEAK_PASSWORD,
    ])->assertFailed();

    expect(User::query()->where('email', 'qa-sec2-owner@example.com')->exists())->toBeFalse();
});

test('the create owner command accepts a password that meets the policy', function () {
    $this->artisan('agovena:create-owner', [
        'email' => 'qa-sec2-owner@example.com',
        '--name' => 'QA Sec2 Owner',
        '--password' => QA_SEC2_STRONG_PASSWORD,
    ])->assertSuccessful();

    expect(User::query()->where('email', 'qa-sec2-owner@example.com')->exists())->toBeTrue();
});

test('the management API refuses a staff password that misses the policy', function () {
    $owner = $this->createStaff();
    $token = $owner->createToken('Staff', ['users.view', 'users.create'])->plainTextToken;
    Role::findOrCreate('support', User::GUARD)->syncPermissions(['tickets.view']);

    $this->asToken($token)->postJson('/api/v1/admin/users', [
        'name' => 'QA Sec2 Api Staff',
        'email' => 'qa-sec2-api-staff@example.com',
        'password' => QA_SEC2_WEAK_PASSWORD,
        'role' => 'support',
    ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
});

test('the management API refuses a customer password that misses the policy', function () {
    $staff = $this->createStaff([], ['customers.view', 'customers.manage']);
    $token = $staff->createToken('Customers', ['*'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/customers', [
        'name' => 'QA Sec2 Api Customer',
        'email' => 'qa-sec2-api-customer@example.com',
        'password' => QA_SEC2_WEAK_PASSWORD,
    ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
});

test('the API reference describes the password policy where the API sets a password', function () {
    $paths = (new OpenApiDocument)->toArray()['paths'];
    $policy = 'at least 10 characters with an uppercase letter, a lowercase letter, a number and a special character';

    $staff = $paths['/admin/users']['post']['requestBody']['content']['application/json']['schema']['properties']['password']['description'];
    $customer = $paths['/admin/customers']['post']['requestBody']['content']['application/json']['schema']['properties']['password']['description'];

    expect($staff)->toContain($policy)
        ->and($customer)->toContain($policy);
});

test('signing in with an existing password that predates the policy still works', function () {
    Customer::factory()->create([
        'email' => 'qa-sec2-legacy@example.com',
        'password' => 'legacy-pass',
    ]);

    Livewire::test(Login::class)
        ->set('email', 'qa-sec2-legacy@example.com')
        ->set('password', 'legacy-pass')
        ->call('login')
        ->assertHasNoErrors();

    $this->assertAuthenticated();
});
