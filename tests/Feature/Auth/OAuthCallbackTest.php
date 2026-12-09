<?php

declare(strict_types=1);

use App\Agovena\Auth\OAuth\OAuthIdentityService;
use App\Agovena\Auth\OAuth\OAuthStateStore;
use App\Agovena\Auth\TotpTwoFactor;
use App\Models\OAuthIdentity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

function configureDiscordOAuth(): void
{
    config()->set('services.oauth.discord', [
        'enabled' => true,
        'client_id' => 'discord-client-id',
        'client_secret' => 'discord-client-secret',
    ]);
}

it('shows only explicitly enabled OAuth providers on the login page', function (): void {
    configureDiscordOAuth();
    config()->set('services.oauth.google.enabled', false);

    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertSee(route('oauth.redirect', ['provider' => 'discord']), false)
        ->assertDontSee(route('oauth.redirect', ['provider' => 'google']), false);
});

it('exchanges a Discord code and creates a verified OAuth user', function (): void {
    configureDiscordOAuth();
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'discord-user-1',
            'email' => 'discord@example.test',
            'username' => 'Discord User',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/account/security', 'browser-session-a');
    $result = app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-a');

    expect($result->redirect)->toBe('/account/security')
        ->and(Auth::user())->toBeInstanceOf(User::class)
        ->and(OAuthIdentity::query()->where('provider', 'discord')->where('subject', 'discord-user-1')->exists())->toBeTrue();
});

it('links a Discord identity to the authenticated user and rejects state replay', function (): void {
    configureDiscordOAuth();
    $user = User::factory()->create(['email' => 'owner@example.test']);
    Auth::login($user);
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'discord-user-2',
            'email' => 'owner@example.test',
            'username' => 'Owner',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/account/security', 'browser-session-a');
    app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-a');

    expect(OAuthIdentity::query()->where('user_id', $user->id)->where('subject', 'discord-user-2')->exists())->toBeTrue()
        ->and(fn () => app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-a'))
        ->toThrow(ValidationException::class);
});

it('rejects a callback delivered into a different browser session', function (): void {
    configureDiscordOAuth();
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'discord-session-bound-user',
            'email' => 'attacker@example.test',
            'username' => 'Attacker',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/account/security', 'attacker-session');

    expect(fn () => app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'victim-session'))
        ->toThrow(ValidationException::class);
    expect(OAuthIdentity::query()->where('subject', 'discord-session-bound-user')->exists())->toBeFalse();
});

it('does not switch an authenticated session to another identity owner', function (): void {
    configureDiscordOAuth();
    $currentUser = User::factory()->create(['email' => 'current@example.test']);
    $identityOwner = User::factory()->create(['email' => 'owner@example.test']);
    OAuthIdentity::query()->create([
        'user_id' => $identityOwner->id,
        'provider' => 'discord',
        'subject' => 'owned-by-another-user',
        'email' => 'owner@example.test',
        'name' => 'Owner',
    ]);
    Auth::login($currentUser);
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'owned-by-another-user',
            'email' => 'owner@example.test',
            'username' => 'Owner',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/account/security', 'browser-session-a');

    expect(fn () => app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-a'))
        ->toThrow(ValidationException::class);
    expect(Auth::id())->toBe($currentUser->id);
});

// An OAuth login only proves control of the provider account; it replaces the password,
// not the second factor, so a two-factor account still has to pass the challenge.
it('sends a two-factor account to the challenge instead of logging it in', function (): void {
    configureDiscordOAuth();
    $user = User::factory()->create(['email' => 'staff@example.test']);
    $user->forceFill([
        'two_factor_secret' => app(TotpTwoFactor::class)->generateSecret(),
        'two_factor_confirmed_at' => now(),
    ])->save();
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'discord-user-2fa',
            'email' => 'staff@example.test',
            'username' => 'Staff',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/admin', 'browser-session-2fa');
    $result = app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-2fa');

    expect(Auth::check())->toBeFalse()
        ->and($result->redirect)->toBe(route('two-factor.challenge'))
        ->and(session(TotpTwoFactor::SESSION_PENDING_ID))->toBe($user->id)
        ->and(session(TotpTwoFactor::SESSION_PENDING_INTENDED))->toBe('/admin');
});

it('marks an OAuth login of a staff account without two-factor as privileged', function (): void {
    configureDiscordOAuth();
    $user = $this->createStaff(['email' => 'nofactor@example.test'], withTwoFactor: false);
    Http::fake([
        'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'discord-access-token'], 200),
        'https://discord.com/api/users/@me' => Http::response([
            'id' => 'discord-user-staff',
            'email' => 'nofactor@example.test',
            'username' => 'Staff',
            'verified' => true,
        ], 200),
    ]);

    $state = app(OAuthStateStore::class)->issue('discord', '/admin', 'browser-session-staff');
    app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-staff');

    expect(Auth::id())->toBe($user->id)
        ->and(session(TotpTwoFactor::SESSION_PRIVILEGED_AT_LOGIN))->toBeTrue();
});
