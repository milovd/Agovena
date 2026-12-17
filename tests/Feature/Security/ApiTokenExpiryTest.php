<?php

declare(strict_types=1);

use App\Livewire\Admin\System\ApiTokens;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

function confirmTokenPassword(User $staff): void
{
    session(['auth.password_confirmed_at' => time(), 'auth.password_confirmed_user_id' => $staff->id]);
}

test('new tokens carry the agv_ prefix so secret scanners recognise them', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    confirmTokenPassword($staff);

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->set('tokenName', 'Prefixed')
        ->call('toggleResource', 'customer:account', 'read')
        ->call('saveToken')
        ->assertHasNoErrors();

    $plain = (string) $component->get('plainTextToken');
    expect($plain)->toMatch('/\A\d+\|agv_[A-Za-z0-9]{40}[0-9a-f]{8}\z/');

    $this->asToken($plain)->getJson('/api/v1/me')->assertOk();
});

test('the token prefix is configurable through SANCTUM_TOKEN_PREFIX', function () {
    expect(config('sanctum.token_prefix'))->toBe('agv_');

    config(['sanctum.token_prefix' => 'shop_']);
    $plain = User::factory()->create()->createToken('Custom prefix')->plainTextToken;

    expect(Str::after($plain, '|'))->toStartWith('shop_');
});

test('the Admin token form preselects the default expiry and refuses a date past the maximum', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    confirmTokenPassword($staff);

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->assertSet('tokenExpiresAt', now()->addDays(90)->format('Y-m-d'))
        ->assertSee(__('admin.api_tokens.expires_help', ['default' => 90, 'max' => 365]), false)
        ->set('tokenName', 'Too long')
        ->call('toggleResource', 'customer:account', 'read')
        ->set('tokenExpiresAt', now()->addDays(366)->format('Y-m-d'))
        ->call('saveToken')
        ->assertHasErrors(['tokenExpiresAt' => __('admin.api_tokens.expiry_max', ['days' => 365])]);

    $component->set('tokenExpiresAt', '')
        ->call('saveToken')
        ->assertHasErrors(['tokenExpiresAt' => __('admin.api_tokens.expiry_required')]);

    $component->set('tokenExpiresAt', now()->addDays(30)->format('Y-m-d'))
        ->call('saveToken')
        ->assertHasNoErrors();

    $token = $staff->tokens()->where('name', 'Too long')->firstOrFail();
    expect($token->expires_at?->format('Y-m-d'))->toBe(now()->addDays(30)->format('Y-m-d'));
});

test('the expiry defaults follow AGOVENA_API_TOKEN_DEFAULT_DAYS and a maximum of 0 allows tokens without expiry', function () {
    config(['agovena.security.api_tokens.default_days' => 14, 'agovena.security.api_tokens.max_days' => 0]);
    $staff = $this->createStaff([], ['api.tokens']);
    confirmTokenPassword($staff);

    Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')
        ->assertSet('tokenExpiresAt', now()->addDays(14)->format('Y-m-d'))
        ->set('tokenName', 'Forever')
        ->call('toggleResource', 'customer:account', 'read')
        ->set('tokenExpiresAt', '')
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($staff->tokens()->where('name', 'Forever')->firstOrFail()->expires_at)->toBeNull();
});

test('the token list shows when each token expires', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $staff->createToken('Dated', ['account.read'], now()->addDays(10));

    Livewire::actingAs($staff)->test(ApiTokens::class)
        ->assertSee(now()->addDays(10)->timezone(config('app.timezone'))->format('Y-m-d'));
});

test('an expired token is refused with 401', function () {
    $user = User::factory()->create();
    $plain = $user->createToken('Short lived', ['account.read'], now()->addMinute())->plainTextToken;

    $this->asToken($plain)->getJson('/api/v1/me')->assertOk();

    $this->travel(2)->minutes();

    $this->asToken($plain)->getJson('/api/v1/me')->assertUnauthorized();
});

test('the password grant issues tokens with the default expiry, a chosen term and never past the maximum', function () {
    $user = User::factory()->create(['email' => 'grant@example.test', 'password' => Hash::make('Grant-Secret-2026!')]);
    $grant = fn (array $extra = []) => $this->postJson('/api/v1/auth/tokens', [
        'email' => 'grant@example.test',
        'password' => 'Grant-Secret-2026!',
        'name' => 'CLI',
        'abilities' => ['account.read'],
        ...$extra,
    ]);

    $default = $grant()->assertCreated();
    expect($default->json('token'))->toStartWith(Str::before((string) $default->json('token'), '|').'|agv_')
        ->and($default->json('expires_at'))->toBe(now()->addDays(90)->endOfDay()->toIso8601String());

    $chosen = $grant(['expires_in_days' => 7])->assertCreated();
    expect($chosen->json('expires_at'))->toBe(now()->addDays(7)->endOfDay()->toIso8601String());

    $grant(['expires_in_days' => 366])->assertUnprocessable()->assertJsonValidationErrors('expires_in_days');
    $grant(['expires_in_days' => 0])->assertUnprocessable()->assertJsonValidationErrors('expires_in_days');

    expect($user->tokens()->whereNull('expires_at')->count())->toBe(0);
});

test('tokens issued before the prefix keep authenticating', function () {
    $user = User::factory()->create();
    $legacyPlain = Str::random(40);
    $legacy = $user->tokens()->create([
        'name' => 'Before v0.1.0',
        'token' => hash('sha256', $legacyPlain),
        'abilities' => ['account.read'],
        'expires_at' => now()->addDays(30),
    ]);

    $this->asToken($legacy->id.'|'.$legacyPlain)->getJson('/api/v1/me')->assertOk();
});

test('the upgrade gives tokens without an expiry the default term instead of revoking them', function () {
    $migration = require database_path('migrations/2026_12_17_000000_give_api_tokens_without_expiry_a_date.php');
    $user = User::factory()->create();
    $open = $user->createToken('Open ended', ['account.read'])->accessToken;
    $dated = $user->createToken('Dated', ['account.read'], now()->addDays(5))->accessToken;
    DB::table('personal_access_tokens')->where('id', $open->id)->update(['expires_at' => null]);

    $migration->up();

    expect(PersonalAccessToken::query()->count())->toBe(2)
        ->and($open->fresh()?->expires_at?->toDateString())->toBe(now()->addDays(90)->toDateString())
        ->and($dated->fresh()?->expires_at?->toDateString())->toBe(now()->addDays(5)->toDateString());
});

test('the upgrade leaves tokens without expiry alone when the maximum is switched off', function () {
    config(['agovena.security.api_tokens.max_days' => 0]);
    $migration = require database_path('migrations/2026_12_17_000000_give_api_tokens_without_expiry_a_date.php');
    $open = User::factory()->create()->createToken('Open ended', ['account.read'])->accessToken;
    DB::table('personal_access_tokens')->where('id', $open->id)->update(['expires_at' => null]);

    $migration->up();

    expect($open->fresh()?->expires_at)->toBeNull();
});

test('expired tokens are pruned daily, a week after they expired', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('0 * * *  php artisan sanctum:prune-expired --hours=168')
        ->assertSuccessful();
});
