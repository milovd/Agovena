<?php

declare(strict_types=1);

use App\Agovena\Auth\OAuth\OAuthIdentityService;
use App\Agovena\Auth\OAuth\OAuthStateStore;
use App\Agovena\Auth\TotpTwoFactor;
use App\Livewire\Admin\Audit\Index;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Customer\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\CreatesStaff;
use Tests\Support\LivewireClientAddress;

uses(CreatesStaff::class);

beforeEach(function (): void {
    Notification::fake();
});

function auditedLogin(string $email, string $password, string $ip = '203.0.113.40'): Testable
{
    return LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(Login::class)
        ->set('email', $email)
        ->set('password', $password)
        ->call('login'));
}

function auditedChallenge(User $user, string $code, string $ip = '203.0.113.40'): Testable
{
    test()->withSession([TotpTwoFactor::SESSION_PENDING_ID => $user->id]);

    return LivewireClientAddress::as($ip, static fn (): Testable => Livewire::test(TwoFactorChallenge::class)
        ->set('code', $code)
        ->call('authenticate'));
}

function auditWrongTotp(User $user): string
{
    $google2fa = new Google2FA;
    do {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while ($google2fa->verifyKey((string) $user->two_factor_secret, $code, 2));

    return $code;
}

test('a password login is recorded with the user as actor', function () {
    $user = User::factory()->create(['email' => 'buyer@example.com', 'password' => 'Correct-Horse-Battery-1']);

    auditedLogin('buyer@example.com', 'Correct-Horse-Battery-1')->assertHasNoErrors();

    $entry = AuditLog::query()->where('action', 'auth.login')->sole();
    expect($entry->actor_id)->toBe($user->customer?->id ?? $user->id)
        ->and($entry->actor_type)->toBe('customer')
        ->and($entry->subject_id)->toBe($user->id)
        ->and($entry->properties['method'])->toBe('password')
        ->and($entry->outcome)->toBe('success')
        ->and($entry->ip)->toBe('203.0.113.40');
});

test('a failed login is recorded without actor, password or full email', function () {
    $user = User::factory()->create(['email' => 'buyer@example.com', 'password' => 'Correct-Horse-Battery-1']);

    auditedLogin('buyer@example.com', 'Wrong-Guess-123')->assertHasErrors('email');

    $entry = AuditLog::query()->where('action', 'auth.login_failed')->sole();
    $stored = json_encode($entry->getAttributes());
    expect($entry->actor_type)->toBe('system')
        ->and($entry->actor_id)->toBeNull()
        ->and($entry->subject_id)->toBe($user->id)
        ->and($entry->outcome)->toBe('failure')
        ->and($entry->category)->toBe('auth')
        ->and($entry->ip)->toBe('203.0.113.40')
        ->and($entry->properties['login_hint'])->toBe('b***@example.com')
        ->and($entry->properties['login_hash'])->toHaveLength(64)
        ->and($entry->properties['channel'])->toBe('web')
        ->and($stored)->not->toContain('Wrong-Guess-123')
        ->and($stored)->not->toContain('buyer@example.com');
});

test('a failed login for an unknown email is recorded without creating a user', function () {
    auditedLogin('ghost@example.com', 'Wrong-Guess-123')->assertHasErrors('email');

    $entry = AuditLog::query()->where('action', 'auth.login_failed')->sole();
    expect($entry->subject_id)->toBeNull()
        ->and($entry->properties['login_hint'])->toBe('g***@example.com')
        ->and(User::query()->where('email', 'ghost@example.com')->exists())->toBeFalse();
});

test('the failure that trips a login limit is recorded as a lockout once', function () {
    User::factory()->create(['email' => 'buyer@example.com', 'password' => 'Correct-Horse-Battery-1']);

    foreach (range(1, 6) as $attempt) {
        auditedLogin('buyer@example.com', 'Wrong-Guess-123')->assertHasErrors('email');
    }

    $lockout = AuditLog::query()->where('action', 'auth.lockout')->sole();
    expect($lockout->properties['limiters'])->toBe(['burst'])
        ->and($lockout->properties['channel'])->toBe('web')
        ->and($lockout->outcome)->toBe('denied')
        ->and(AuditLog::query()->where('action', 'auth.login_failed')->count())->toBe(5);
});

test('a login completed with a two-factor code is recorded once with that method', function () {
    $staff = $this->createStaff();

    auditedChallenge($staff, (new Google2FA)->getCurrentOtp((string) $staff->two_factor_secret))->assertHasNoErrors();

    $entry = AuditLog::query()->where('action', 'auth.login')->sole();
    expect($entry->actor_type)->toBe('staff')
        ->and($entry->actor_id)->toBe($staff->id)
        ->and($entry->properties['method'])->toBe('two_factor')
        ->and($entry->properties['factor'])->toBe('totp');
});

test('a password login that continues to two-factor is not yet recorded as a login', function () {
    $staff = $this->createStaff(['email' => 'owner-audit@example.test', 'password' => 'password']);

    auditedLogin('owner-audit@example.test', 'password')->assertRedirect(route('two-factor.challenge'));

    expect(AuditLog::query()->where('action', 'auth.login')->exists())->toBeFalse();
});

test('tripping the two-factor limit for an account is recorded', function () {
    $staff = $this->createStaff();

    foreach (range(1, 10) as $attempt) {
        auditedChallenge($staff, auditWrongTotp($staff), '203.0.113.'.$attempt)->assertHasErrors('code');
    }

    $entry = AuditLog::query()->where('action', 'auth.two_factor_failed_limit')->sole();
    expect($entry->subject_id)->toBe($staff->id)
        ->and($entry->actor_id)->toBeNull()
        ->and($entry->severity)->toBe('critical');
});

test('a failed api password grant is recorded', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.41'])->postJson('/api/v1/auth/tokens', [
        'email' => 'ghost@example.com',
        'password' => 'Wrong-Guess-123',
        'name' => 'Script',
    ])->assertUnprocessable();

    $entry = AuditLog::query()->where('action', 'auth.login_failed')->sole();
    expect($entry->properties['channel'])->toBe('api')
        ->and($entry->ip)->toBe('203.0.113.41');
});

test('an oauth login is recorded with the provider', function () {
    config()->set('services.oauth.discord', [
        'enabled' => true,
        'client_id' => 'discord-client-id',
        'client_secret' => 'discord-client-secret',
    ]);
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
    app(OAuthIdentityService::class)->handleCallback('discord', $state, 'authorization-code', 'browser-session-a');

    $entry = AuditLog::query()->where('action', 'auth.login')->sole();
    expect($entry->properties['method'])->toBe('oauth')
        ->and($entry->properties['provider'])->toBe('discord');
});

test('the admin audit log lists and opens login entries without an actor', function () {
    auditedLogin('ghost@example.com', 'Wrong-Guess-123');
    $entry = AuditLog::query()->where('action', 'auth.login_failed')->sole();

    $staff = $this->createStaff();
    $this->actingAs($staff);

    Livewire::test(Index::class)
        ->set('category', 'auth')
        ->assertSee('auth.login_failed');

    $this->get(route('admin.audit.show', $entry))
        ->assertOk()
        ->assertSee('auth.login_failed')
        ->assertSee('g***@example.com');
});
