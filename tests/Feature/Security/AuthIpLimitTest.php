<?php

declare(strict_types=1);

use App\Agovena\Security\TrustedProxyList;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Customer\Auth\ForgotPassword;
use App\Livewire\Customer\Auth\Login;
use App\Livewire\Customer\Auth\Register;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\LivewireClientAddress;

/**
 * One address that tries many different email addresses (credential stuffing, mass password
 * reset or sign-up mail) hits a limit of its own, next to the limits per email and address.
 * The address is the client address after TRUSTED_PROXIES, and an IPv6 /64 counts as one.
 */
beforeEach(function (): void {
    Notification::fake();
});

afterEach(function (): void {
    config(['agovena.security.trusted_proxies' => null]);
    TrustedProxyList::apply();
});

function ipLimitLogin(string $ip, string $email, string $password): Testable
{
    return LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(Login::class)
        ->set('email', $email)
        ->set('password', $password)
        ->call('login'));
}

/** Wrong passwords for different email addresses from one address, each address tried once. */
function wrongLoginsForManyEmails(string $ip, int $count, string $prefix = 'stuffed'): void
{
    foreach (range(1, $count) as $attempt) {
        ipLimitLogin($ip, "{$prefix}{$attempt}@example.com", 'wrong-password')->assertHasErrors('email');
        auth()->logout();
    }
}

test('the defaults are generous and come from the environment', function () {
    expect(config('agovena.security.auth_ip_limits'))->toBe([
        'login_failures_per_hour' => 100,
        'password_resets_per_hour' => 20,
        'registrations_per_hour' => 10,
    ]);
});

test('one address that fails the sign-in for many email addresses is stopped', function () {
    config(['agovena.security.auth_ip_limits.login_failures_per_hour' => 3]);
    $user = User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);

    wrongLoginsForManyEmails('203.0.113.10', 3);

    ipLimitLogin('203.0.113.10', $user->email, 'Correct-Horse-Battery-1')
        ->assertHasErrors('email')
        ->assertSee('Too many login attempts.');
    expect(auth()->check())->toBeFalse();

    $lockout = AuditLog::query()->where('action', 'auth.lockout')->latest('id')->first();
    expect($lockout?->properties['limiters'] ?? null)->toContain('ip');

    ipLimitLogin('198.51.100.20', $user->email, 'Correct-Horse-Battery-1')->assertHasNoErrors();
    expect(auth()->id())->toBe($user->id);
});

test('the sign-in limit per address lifts after an hour', function () {
    config(['agovena.security.auth_ip_limits.login_failures_per_hour' => 3]);
    $user = User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);
    wrongLoginsForManyEmails('203.0.113.10', 3);

    $this->travel(61)->minutes();

    ipLimitLogin('203.0.113.10', $user->email, 'Correct-Horse-Battery-1')->assertHasNoErrors();
});

test('a sign-in limit of 0 switches the limit per address off', function () {
    config(['agovena.security.auth_ip_limits.login_failures_per_hour' => 0]);
    $user = User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);

    wrongLoginsForManyEmails('203.0.113.10', 6);

    ipLimitLogin('203.0.113.10', $user->email, 'Correct-Horse-Battery-1')->assertHasNoErrors();
});

test('addresses in one IPv6 /64 share the sign-in limit', function () {
    config(['agovena.security.auth_ip_limits.login_failures_per_hour' => 3]);
    $user = User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);

    foreach (range(1, 3) as $attempt) {
        ipLimitLogin("2001:db8:1:2::{$attempt}", "v6-{$attempt}@example.com", 'wrong-password')->assertHasErrors('email');
    }

    ipLimitLogin('2001:db8:1:2:ffff::9', $user->email, 'Correct-Horse-Battery-1')->assertHasErrors('email');
    ipLimitLogin('2001:db8:1:3::1', $user->email, 'Correct-Horse-Battery-1')->assertHasNoErrors();
});

test('the API password grant counts the client behind a trusted proxy, not the proxy', function () {
    config([
        'agovena.security.auth_ip_limits.login_failures_per_hour' => 3,
        'agovena.security.trusted_proxies' => '10.0.0.1',
    ]);
    TrustedProxyList::apply();
    User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);
    $grant = fn (string $client, string $email, string $password) => $this->withServerVariables([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => $client,
    ])->postJson('/api/v1/auth/tokens', ['email' => $email, 'password' => $password, 'name' => 'CLI', 'abilities' => ['account.read']]);

    foreach (range(1, 3) as $attempt) {
        $grant('203.0.113.7', "stuffed{$attempt}@example.com", 'wrong-password')->assertUnprocessable();
    }

    $grant('203.0.113.7', 'real@example.com', 'Correct-Horse-Battery-1')->assertUnprocessable();
    $grant('203.0.113.8', 'real@example.com', 'Correct-Horse-Battery-1')->assertCreated();
});

test('an untrusted proxy cannot spread guesses over forged client addresses', function () {
    config(['agovena.security.auth_ip_limits.login_failures_per_hour' => 3]);
    User::factory()->create(['email' => 'real@example.com', 'password' => 'Correct-Horse-Battery-1']);
    $grant = fn (string $forged, string $email, string $password) => $this->withServerVariables([
        'REMOTE_ADDR' => '198.51.100.50',
        'HTTP_X_FORWARDED_FOR' => $forged,
    ])->postJson('/api/v1/auth/tokens', ['email' => $email, 'password' => $password, 'name' => 'CLI', 'abilities' => ['account.read']]);

    foreach (range(1, 3) as $attempt) {
        $grant("203.0.113.{$attempt}", "stuffed{$attempt}@example.com", 'wrong-password')->assertUnprocessable();
    }

    $grant('203.0.113.99', 'real@example.com', 'Correct-Horse-Battery-1')->assertUnprocessable();
});

test('one address asking password resets for many email addresses is stopped per hour', function () {
    config(['agovena.security.auth_ip_limits.password_resets_per_hour' => 3]);
    $reset = fn (string $ip, string $email): Testable => LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(ForgotPassword::class)
        ->set('email', $email)
        ->call('sendResetLink'));

    foreach (range(1, 3) as $attempt) {
        $reset('203.0.113.10', "reset{$attempt}@example.com")->assertHasNoErrors();
        // Past the short burst limit, so only the hourly limit can refuse the next one.
        $this->travel(61)->seconds();
    }

    $reset('203.0.113.10', 'reset4@example.com')->assertHasErrors('email');
    $reset('198.51.100.20', 'reset4@example.com')->assertHasNoErrors();
});

test('the registration limit per address is configurable', function () {
    config(['agovena.security.auth_ip_limits.registrations_per_hour' => 2]);
    app(SettingsRepository::class)->set('store', 'customer_registration', 'optional');
    $register = fn (string $ip, string $email): Testable => LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(Register::class)
        ->set('name', 'Buyer')
        ->set('email', $email)
        ->set('password', 'Correct-Horse-Battery-1')
        ->set('password_confirmation', 'Correct-Horse-Battery-1')
        ->set('propertyValues.phone', '+31 20 123 4567')
        ->set('propertyValues.country', 'NL')
        ->set('propertyValues.address', 'Customer Street 1')
        ->set('propertyValues.city', 'Amsterdam')
        ->set('propertyValues.state', 'Noord-Holland')
        ->set('propertyValues.zip', '1000 AA')
        ->call('register'));

    foreach (range(1, 2) as $attempt) {
        $register('203.0.113.10', "buyer{$attempt}@example.com")->assertHasNoErrors();
        auth()->logout();
    }

    $register('203.0.113.10', 'buyer3@example.com')->assertHasErrors('email');
    $register('198.51.100.20', 'buyer3@example.com')->assertHasNoErrors();
    expect(User::query()->where('email', 'buyer3@example.com')->count())->toBe(1);
});
