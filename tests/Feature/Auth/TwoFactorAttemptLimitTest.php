<?php

declare(strict_types=1);

use App\Agovena\Auth\TotpTwoFactor;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Models\User;
use App\Notifications\TwoFactorAttemptsLimited;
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

function totpLimitValidCode(User $user): string
{
    return (new Google2FA)->getCurrentOtp((string) $user->two_factor_secret);
}

function totpLimitWrongCode(User $user): string
{
    $google2fa = new Google2FA;
    do {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while ($google2fa->verifyKey((string) $user->two_factor_secret, $code, 2));

    return $code;
}

function totpLimitChallenge(User $user, string $ip, string $code, bool $recovery = false): Testable
{
    test()->withSession([TotpTwoFactor::SESSION_PENDING_ID => $user->id]);

    return LivewireClientAddress::as($ip, static function () use ($code, $recovery): Testable {
        $challenge = Livewire::test(TwoFactorChallenge::class);
        if ($recovery) {
            $challenge->call('useRecovery')->set('recovery_code', $code);
        } else {
            $challenge->set('code', $code);
        }

        return $challenge->call('authenticate');
    });
}

/** Wrong codes, two per address, so the per-address limit never trips. */
function totpLimitWrongCodes(User $user, int $count): void
{
    foreach (range(1, $count) as $attempt) {
        totpLimitChallenge($user, '203.0.113.'.intdiv($attempt + 1, 2), totpLimitWrongCode($user))
            ->assertHasErrors('code');
    }
}

test('ten wrong codes spread over addresses refuse even a correct code', function () {
    $staff = $this->createStaff();

    totpLimitWrongCodes($staff, 10);

    totpLimitChallenge($staff, '198.51.100.7', totpLimitValidCode($staff))
        ->assertHasErrors('code')
        ->assertSee('Too many attempts.');
    $this->assertGuest();
});

test('the account owner gets one mail when the two-factor limit trips', function () {
    $staff = $this->createStaff();

    totpLimitWrongCodes($staff, 10);
    totpLimitChallenge($staff, '198.51.100.7', totpLimitWrongCode($staff))->assertHasErrors('code');
    totpLimitChallenge($staff, '198.51.100.8', totpLimitWrongCode($staff))->assertHasErrors('code');

    Notification::assertSentToTimes($staff, TwoFactorAttemptsLimited::class, 1);
});

test('nine wrong codes do not trip the limit or send a mail', function () {
    $staff = $this->createStaff();

    totpLimitWrongCodes($staff, 9);

    totpLimitChallenge($staff, '198.51.100.7', totpLimitValidCode($staff))->assertHasNoErrors();
    $this->assertAuthenticatedAs($staff);
    Notification::assertNothingSentTo($staff);
});

test('wrong recovery codes count towards the same limit', function () {
    $staff = $this->createStaff();
    $totp = app(TotpTwoFactor::class);
    $staff->forceFill(['two_factor_recovery_codes' => $totp->hashRecoveryCodes(['ABCD-EFGH'])])->save();

    totpLimitWrongCodes($staff, 5);
    foreach (range(1, 5) as $attempt) {
        totpLimitChallenge($staff, '192.0.2.'.$attempt, 'ZZZZ-ZZZZ', recovery: true)->assertHasErrors('recovery_code');
    }

    totpLimitChallenge($staff, '198.51.100.7', 'ABCD-EFGH', recovery: true)
        ->assertHasErrors('recovery_code')
        ->assertSee('Too many attempts.');
    $this->assertGuest();
    expect($staff->fresh()->two_factor_recovery_codes)->toHaveCount(1);
});

test('a correct code before the limit starts the count again', function () {
    $staff = $this->createStaff();

    totpLimitWrongCodes($staff, 9);
    totpLimitChallenge($staff, '198.51.100.7', totpLimitValidCode($staff))->assertHasNoErrors();
    auth()->logout();

    totpLimitWrongCodes($staff, 9);
    $this->travel(91)->seconds();
    totpLimitChallenge($staff, '198.51.100.9', totpLimitValidCode($staff))->assertHasNoErrors();
    $this->assertAuthenticatedAs($staff);
});

test('the api password grant refuses a correct code once the two-factor limit tripped', function () {
    $staff = $this->createStaff([], ['customers.view']);

    totpLimitWrongCodes($staff, 6);
    foreach (range(1, 4) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])->postJson('/api/v1/auth/tokens', [
            'email' => $staff->email,
            'password' => 'password',
            'name' => 'Script',
            'abilities' => ['customers.view'],
            'two_factor_code' => totpLimitWrongCode($staff),
        ])->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->postJson('/api/v1/auth/tokens', [
        'email' => $staff->email,
        'password' => 'password',
        'name' => 'Script',
        'abilities' => ['customers.view'],
        'two_factor_code' => totpLimitValidCode($staff),
    ])->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');

    expect($staff->tokens()->count())->toBe(0);
    Notification::assertSentToTimes($staff, TwoFactorAttemptsLimited::class, 1);
});

test('the two-factor limit mail names the time and advises a new password in English and Dutch', function () {
    $staff = $this->createStaff();
    $notification = new TwoFactorAttemptsLimited(now());

    $english = $notification->toMail($staff);
    expect($english->subject)->toBe('Several wrong two-factor codes for your account')
        ->and(implode(' ', $english->introLines))->toContain('Several wrong two-factor codes were entered for your account')
        ->toContain($notification->occurredAt)
        ->toContain('change your password');

    app()->setLocale('nl');
    $dutch = $notification->toMail($staff);
    expect($dutch->subject)->toBe('Meerdere verkeerde tweestapscodes voor je account')
        ->and(implode(' ', $dutch->introLines))->toContain('Wijzig dan nu je wachtwoord')->toContain('15 minuten');
});
