<?php

declare(strict_types=1);

use App\Agovena\Customer\ChangeCustomerPassword;
use App\Agovena\Customer\SetCustomerPassword;
use App\Livewire\Customer\Account\Profile;
use App\Livewire\Customer\Account\Security;
use App\Livewire\Customer\Auth\ResetPassword;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Cookie;

/*
 * Sessions of a user must end when their password changes, whatever session driver the
 * store runs on (file and redis keep no user_id column that could be deleted). Most tests
 * here run on the file driver and talk to the app with real session cookies.
 */

beforeEach(function (): void {
    $this->sessionDirectory = sys_get_temp_dir().'/agovena-session-test-'.Str::random(8);
    File::ensureDirectoryExists($this->sessionDirectory);
    config(['session.driver' => 'file', 'session.files' => $this->sessionDirectory]);
    sessionTestResetState();
});

afterEach(function (): void {
    File::deleteDirectory($this->sessionDirectory);
});

/** Forget what one request left behind in the long-lived test application. */
function sessionTestResetState(): void
{
    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

function sessionTestGuard(): SessionGuard
{
    $guard = Auth::guard('web');
    assert($guard instanceof SessionGuard);

    return $guard;
}

/**
 * Writes a signed-in session for the user to the configured session store, as another
 * browser that logged in earlier would have, and returns its id.
 */
function sessionTestSignedIn(User $user, string $csrfToken = 'session-test-token'): string
{
    $guard = sessionTestGuard();
    $store = new Store((string) config('session.cookie'), app('session')->driver()->getHandler(), null, (string) config('session.serialization', 'php'));
    $store->start();
    $store->put([
        '_token' => $csrfToken,
        $guard->getName() => $user->getAuthIdentifier(),
        'password_hash_web' => $guard->hashPasswordForCookie((string) $user->getAuthPassword()),
    ]);
    $store->save();
    sessionTestResetState();

    return $store->getId();
}

function sessionTestCookieValue(Cookie $cookie): string
{
    return CookieValuePrefix::remove((string) decrypt((string) $cookie->getValue(), false));
}

/** The wire:snapshot of the profile component, read from the real account page. */
function sessionTestProfileSnapshot(string $sessionId): string
{
    $page = test()->withCookie(config('session.cookie'), $sessionId)->get(route('customer.profile'))->assertOk();
    sessionTestResetState();
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);
    foreach ($matches[1] as $encoded) {
        $decoded = html_entity_decode($encoded, ENT_QUOTES);
        if (str_contains($decoded, '"name":"customer.account.profile"')) {
            return $decoded;
        }
    }

    throw new RuntimeException('The profile component snapshot was not found.');
}

function sessionTestUpdateUri(): string
{
    return '/'.ltrim((string) app('router')->getRoutes()->getByName('default-livewire.update')?->uri(), '/');
}

function sessionTestCustomer(): Customer
{
    $customer = Customer::factory()->create();
    $customer->user?->forceFill(['email_verified_at' => now()])->save();

    return $customer->fresh() ?? $customer;
}

test('a session from before a password change is logged out on the file session driver', function () {
    $user = sessionTestCustomer()->user;
    $other = sessionTestSignedIn($user);

    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertOk();
    sessionTestResetState();

    $user->forceFill(['password' => 'Another-Password-42!'])->save();

    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('Livewire update requests also log out a session from before a password change', function () {
    $user = sessionTestCustomer()->user;
    $other = sessionTestSignedIn($user);
    $payload = ['components' => [['snapshot' => sessionTestProfileSnapshot($other), 'updates' => [], 'calls' => []]]];
    $headers = ['X-Livewire' => '1', 'X-CSRF-TOKEN' => 'session-test-token'];

    $this->withCookie(config('session.cookie'), $other)->withCredentials()->postJson(sessionTestUpdateUri(), $payload, $headers)->assertOk();
    sessionTestResetState();

    $user->forceFill(['password' => 'Another-Password-42!'])->save();

    // The Livewire client follows the redirect to the login page.
    $this->withCookie(config('session.cookie'), $other)->withCredentials()->postJson(sessionTestUpdateUri(), $payload, $headers)
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

test('changing your own password keeps the current session and logs out the others', function () {
    $user = sessionTestCustomer()->user;
    $current = sessionTestSignedIn($user);
    $other = sessionTestSignedIn($user);

    $snapshot = sessionTestProfileSnapshot($current);

    $response = $this->withCookie(config('session.cookie'), $current)->withCredentials()->postJson(sessionTestUpdateUri(), [
        '_token' => 'session-test-token',
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [
                'current_password' => 'password',
                'password' => 'Brand-New-Password-73!',
                'password_confirmation' => 'Brand-New-Password-73!',
            ],
            'calls' => [['path' => '', 'method' => 'changePassword', 'params' => []]],
        ]],
    ], ['X-Livewire' => '1', 'X-CSRF-TOKEN' => 'session-test-token'])->assertOk();

    $sessionCookie = collect($response->headers->getCookies())->first(fn (Cookie $cookie): bool => $cookie->getName() === config('session.cookie'));
    expect($sessionCookie)->not->toBeNull();
    $renewed = sessionTestCookieValue($sessionCookie);
    expect($renewed)->not->toBe($current)
        ->and(Hash::check('Brand-New-Password-73!', (string) $user->fresh()?->password))->toBeTrue();
    sessionTestResetState();

    $this->withCookie(config('session.cookie'), $renewed)->get(route('customer.account'))->assertOk();
    sessionTestResetState();

    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertRedirect(route('login'));
});

test('changing your own password rotates the remember token', function () {
    $user = sessionTestCustomer()->user;
    $user->forceFill(['remember_token' => 'remembered-before-change'])->save();

    app(ChangeCustomerPassword::class)->handle($user->customer, 'password', 'Brand-New-Password-73!');

    expect($user->fresh()?->remember_token)->not->toBe('remembered-before-change')
        ->and($user->fresh()?->remember_token)->not->toBeEmpty();
});

test('a remember-me cookie from before a password change no longer signs in', function () {
    $user = sessionTestCustomer()->user;
    $user->forceFill(['remember_token' => Str::random(60)])->save();
    $guard = sessionTestGuard();
    $recaller = $user->id.'|'.$user->remember_token.'|'.$guard->hashPasswordForCookie((string) $user->password);

    $this->withCookie($guard->getRecallerName(), $recaller)->get(route('customer.account'))->assertOk();
    sessionTestResetState();
    $this->flushSession();

    app(ChangeCustomerPassword::class)->handle($user->customer, 'password', 'Brand-New-Password-73!');

    $this->withCookie($guard->getRecallerName(), $recaller)->get(route('customer.account'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a password reset logs out every existing session', function () {
    $user = sessionTestCustomer()->user;
    $user->forceFill(['remember_token' => 'remembered-before-reset'])->save();
    $other = sessionTestSignedIn($user);
    $token = Password::broker('users')->createToken($user);

    Livewire::test(ResetPassword::class, ['token' => $token])
        ->set('email', $user->email)
        ->set('password', 'Reset-Password-Value-58!')
        ->set('password_confirmation', 'Reset-Password-Value-58!')
        ->call('resetPassword')
        ->assertHasNoErrors();
    sessionTestResetState();

    expect($user->fresh()?->remember_token)->not->toBe('remembered-before-reset');
    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertRedirect(route('login'));
});

test('staff setting a password logs out every session of that user', function () {
    $customer = sessionTestCustomer();
    $other = sessionTestSignedIn($customer->user);

    app(SetCustomerPassword::class)->handle($customer, 'Staff-Chosen-Password-64!');
    sessionTestResetState();

    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertRedirect(route('login'));
});

test('log out other devices works on the file session driver and keeps the current session', function () {
    $user = sessionTestCustomer()->user;
    $other = sessionTestSignedIn($user);
    sessionTestGuard()->login($user);

    Livewire::test(Security::class)
        ->assertSeeHtml('wire:submit="logoutOtherDevices"')
        ->set('logoutPassword', 'password')
        ->call('logoutOtherDevices')
        ->assertHasNoErrors()
        ->assertSet('logoutPassword', '');

    $fresh = $user->fresh();
    expect(Hash::check('password', (string) $fresh?->password))->toBeTrue()
        ->and(session('password_hash_web'))->toBe(sessionTestGuard()->hashPasswordForCookie((string) $fresh?->password));
    sessionTestResetState();

    $this->withCookie(config('session.cookie'), $other)->get(route('customer.account'))->assertRedirect(route('login'));
});

test('log out other devices needs the right password and is throttled', function () {
    $user = sessionTestCustomer()->user;
    $hash = (string) $user->password;
    sessionTestGuard()->login($user);
    $component = Livewire::test(Security::class);

    $component->call('logoutOtherDevices')->assertHasErrors(['logoutPassword' => 'required']);

    foreach (range(1, 5) as $attempt) {
        $component->set('logoutPassword', 'wrong-'.$attempt)->call('logoutOtherDevices')->assertHasErrors('logoutPassword');
    }
    $component->set('logoutPassword', 'password')->call('logoutOtherDevices')->assertHasErrors('logoutPassword');

    expect((string) $user->fresh()?->password)->toBe($hash);
});

test('changing your own password still deletes the other database session rows', function () {
    config(['session.driver' => 'database']);
    sessionTestResetState();
    $customer = sessionTestCustomer();
    $user = $customer->user;
    DB::table('sessions')->insert([
        'id' => 'other-database-session',
        'user_id' => $user->id,
        'ip_address' => '203.0.113.20',
        'user_agent' => 'Firefox/120.0',
        'payload' => base64_encode('payload'),
        'last_activity' => now()->getTimestamp(),
    ]);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('current_password', 'password')
        ->set('password', 'Brand-New-Password-73!')
        ->set('password_confirmation', 'Brand-New-Password-73!')
        ->call('changePassword')
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('id', 'other-database-session')->exists())->toBeFalse();
});

test('log out other devices also deletes the other database session rows', function () {
    config(['session.driver' => 'database']);
    sessionTestResetState();
    $user = sessionTestCustomer()->user;
    DB::table('sessions')->insert([
        'id' => 'other-device-database-session',
        'user_id' => $user->id,
        'ip_address' => '203.0.113.21',
        'user_agent' => 'Firefox/120.0',
        'payload' => base64_encode('payload'),
        'last_activity' => now()->getTimestamp(),
    ]);
    sessionTestGuard()->login($user);

    Livewire::test(Security::class)
        ->set('logoutPassword', 'password')
        ->call('logoutOtherDevices')
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('id', 'other-device-database-session')->exists())->toBeFalse();
});
