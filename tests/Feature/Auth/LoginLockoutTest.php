<?php

declare(strict_types=1);

use App\Livewire\Customer\Auth\Login;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\LivewireClientAddress;

/**
 * One address must not be able to lock an account out of the login, while guesses spread
 * over many addresses still hit a ceiling for the account.
 */
function loginFrom(string $ip, string $email, string $password): Testable
{
    return LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(Login::class)
        ->set('email', $email)
        ->set('password', $password)
        ->call('login'));
}

/** Wrong passwords from one address, paced so the per-minute burst limit never trips. */
function wrongLoginsFrom(string $ip, string $email, int $count): void
{
    foreach (range(1, $count) as $attempt) {
        if ($attempt > 1 && ($attempt - 1) % 5 === 0) {
            test()->travel(61)->seconds();
        }
        loginFrom($ip, $email, 'wrong-password')->assertHasErrors('email');
        auth()->logout();
    }
    test()->travel(61)->seconds();
}

function lockoutUser(): User
{
    return User::factory()->create(['email' => 'owner@example.com', 'password' => 'Correct-Horse-Battery-1']);
}

test('ten wrong passwords from one address do not lock the account for another address', function () {
    $user = lockoutUser();

    wrongLoginsFrom('203.0.113.10', $user->email, 10);

    loginFrom('198.51.100.20', $user->email, 'Correct-Horse-Battery-1')
        ->assertHasNoErrors()
        ->assertRedirect();
    expect(auth()->id())->toBe($user->id);
});

test('the address that guessed ten times is refused even with the right password', function () {
    $user = lockoutUser();

    wrongLoginsFrom('203.0.113.10', $user->email, 10);

    loginFrom('203.0.113.10', $user->email, 'Correct-Horse-Battery-1')
        ->assertHasErrors('email')
        ->assertSee('Too many login attempts.');
    expect(auth()->check())->toBeFalse();
});

test('fifty wrong passwords spread over addresses lock the account everywhere', function () {
    $user = lockoutUser();

    foreach (range(1, 5) as $source) {
        wrongLoginsFrom('203.0.113.'.$source, $user->email, 10);
    }

    loginFrom('198.51.100.99', $user->email, 'Correct-Horse-Battery-1')
        ->assertHasErrors('email')
        ->assertSee('Too many login attempts.');
    expect(auth()->check())->toBeFalse();
});

test('the account ceiling also counts guesses for an address without an account', function () {
    foreach (range(1, 5) as $source) {
        wrongLoginsFrom('203.0.113.'.$source, 'nobody@example.com', 10);
    }

    loginFrom('198.51.100.99', 'nobody@example.com', 'anything')
        ->assertHasErrors('email')
        ->assertSee('Too many login attempts.');
});

function apiTokenFrom(string $ip, string $email, string $password): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/tokens', [
        'email' => $email,
        'password' => $password,
        'name' => 'Integration',
        'abilities' => ['account.read'],
    ]);
}

function wrongApiTokensFrom(string $ip, string $email, int $count): void
{
    foreach (range(1, $count) as $attempt) {
        if ($attempt > 1 && ($attempt - 1) % 5 === 0) {
            test()->travel(61)->seconds();
        }
        apiTokenFrom($ip, $email, 'wrong-password')->assertUnprocessable();
    }
    test()->travel(61)->seconds();
}

test('ten wrong passwords on the api from one address do not block the grant for another address', function () {
    $user = lockoutUser();

    wrongApiTokensFrom('203.0.113.10', $user->email, 10);

    apiTokenFrom('203.0.113.10', $user->email, 'Correct-Horse-Battery-1')->assertUnprocessable();
    apiTokenFrom('198.51.100.20', $user->email, 'Correct-Horse-Battery-1')->assertCreated();
});

test('fifty wrong passwords on the api spread over addresses block the grant everywhere', function () {
    $user = lockoutUser();

    foreach (range(1, 5) as $source) {
        wrongApiTokensFrom('203.0.113.'.$source, $user->email, 10);
    }

    apiTokenFrom('198.51.100.99', $user->email, 'Correct-Horse-Battery-1')->assertUnprocessable();
});

test('the api grant and the login share the account ceiling', function () {
    $user = lockoutUser();

    foreach (range(1, 3) as $source) {
        wrongApiTokensFrom('203.0.113.'.$source, $user->email, 10);
    }
    foreach (range(4, 5) as $source) {
        wrongLoginsFrom('203.0.113.'.$source, $user->email, 10);
    }

    loginFrom('198.51.100.99', $user->email, 'Correct-Horse-Battery-1')->assertHasErrors('email');
    apiTokenFrom('198.51.100.98', $user->email, 'Correct-Horse-Battery-1')->assertUnprocessable();
});
