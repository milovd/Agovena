<?php

declare(strict_types=1);

use App\Agovena\Installation\InstallAgovena;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Installation\InstallRequest;
use App\Agovena\Installation\SetupToken;
use App\Http\Middleware\RequireSetupToken;
use App\Livewire\Installer\Wizard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    app(InstallationState::class)->reset();
    app(SetupToken::class)->forget();
    RateLimiter::clear('agovena-setup-link:127.0.0.1');
});

afterEach(function (): void {
    app(SetupToken::class)->forget();
});

/** Another browser: a session without the claim key. */
function setupLinkOtherBrowser(): void
{
    session()->driver()->flush();
}

function completeWizardWithLivewire(): void
{
    Livewire::test(Wizard::class)
        ->call('next')
        ->set('ownerName', 'Link Owner')
        ->set('ownerEmail', 'link-owner@example.com')
        ->set('ownerPassword', 'Secret-Pass-123')
        ->set('ownerPasswordConfirmation', 'Secret-Pass-123')
        ->call('next')
        ->set('siteName', 'Link Shop')
        ->call('next')
        ->call('next')
        ->set('locale', 'en')
        ->set('timezone', 'UTC')
        ->set('currency', 'EUR')
        ->call('next')
        ->call('skipBranding')
        ->call('install')
        ->assertSet('step', 'complete');
}

test('without a setup link the installer stays open as before', function () {
    expect(app(SetupToken::class)->active())->toBeFalse();

    $this->get('/install')
        ->assertOk()
        ->assertSee(__('installer.welcome.heading'), false);

    Livewire::test(Wizard::class)->assertSet('step', 'welcome')->call('next')->assertSet('step', 'owner');
});

test('a setup link refuses the installer without its token', function () {
    app(SetupToken::class)->create();

    $this->get('/install')
        ->assertForbidden()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee(__('installer.setup_link.missing.heading'), false)
        ->assertSee('php artisan agovena:setup-link', false)
        ->assertSee(__('installer.setup_link.note'), false)
        ->assertDontSee(__('installer.welcome.heading'), false)
        ->assertDontSee('wire:snapshot', false);

    // Every other page still leads to the installer, which stays closed.
    $this->get('/')->assertRedirect(route('install'));
    $this->get('/admin/login')->assertRedirect(route('install'));
});

test('a valid token opens the installer, binds it to the session and leaves the address bar', function () {
    $plain = app(SetupToken::class)->create();
    $before = session()->getId();

    $this->get('/install?token='.$plain)->assertRedirect(route('install'));

    expect(session()->getId())->not->toBe($before)
        ->and(session(SetupToken::SESSION_KEY))->toBeString()
        ->and(app(SetupToken::class)->claimed())->toBeTrue();

    $this->get('/install')
        ->assertOk()
        ->assertSee(__('installer.welcome.heading'), false)
        ->assertSee('wire:snapshot', false);

    // The same link in the same browser keeps working and drops the token from the URL again.
    $this->get('/install?token='.$plain)->assertRedirect(route('install'));

    Livewire::test(Wizard::class)->call('next')->assertSet('step', 'owner');
});

test('the token is stored only as a hash with an expiry', function () {
    $token = app(SetupToken::class);
    $plain = $token->create();
    $raw = (string) file_get_contents($token->path());

    expect($plain)->toMatch('/^[0-9a-f]{48}$/')
        ->and($raw)->not->toContain($plain)
        ->and($raw)->toContain(hash('sha256', $plain))
        ->and($token->expiresAt()?->diffInMinutes(now()->addHours(24), true))->toBeLessThan(1.0)
        ->and(substr(sprintf('%o', fileperms($token->path())), -3))->toBe('600');
});

test('a wrong token is refused', function () {
    app(SetupToken::class)->create();

    $this->get('/install?token=not-the-token')
        ->assertForbidden()
        ->assertSee(__('installer.setup_link.invalid.heading'), false)
        ->assertDontSee(__('installer.welcome.heading'), false);

    expect(app(SetupToken::class)->claimed())->toBeFalse()
        ->and(session(SetupToken::SESSION_KEY))->toBeNull();
});

test('an expired token is refused', function () {
    $plain = app(SetupToken::class)->create(hours: 1);

    $this->travel(61)->minutes();

    $this->get('/install?token='.$plain)
        ->assertForbidden()
        ->assertSee(__('installer.setup_link.expired.heading'), false);

    expect(app(SetupToken::class)->claimed())->toBeFalse();
});

test('a claimed link does not open the installer in another browser', function () {
    $plain = app(SetupToken::class)->create();
    $this->get('/install?token='.$plain)->assertRedirect(route('install'));

    setupLinkOtherBrowser();

    $this->get('/install?token='.$plain)
        ->assertForbidden()
        ->assertSee(__('installer.setup_link.claimed.heading'), false);
    $this->get('/install')
        ->assertForbidden()
        ->assertSee(__('installer.setup_link.missing.heading'), false);
});

test('livewire requests of another session are refused while a setup link exists', function () {
    app(SetupToken::class)->create();

    Livewire::test(Wizard::class)->assertForbidden();
});

test('wrong tokens are rate limited per address', function () {
    $plain = app(SetupToken::class)->create();

    for ($i = 0; $i < RequireSetupToken::MAX_ATTEMPTS; $i++) {
        $this->get('/install?token=wrong-'.$i)->assertForbidden();
    }

    $this->get('/install?token=wrong-again')
        ->assertStatus(429)
        ->assertSee(__('installer.setup_link.throttled.heading'), false);

    // Even the right token waits until the limit resets.
    $this->get('/install?token='.$plain)->assertStatus(429);
    expect(app(SetupToken::class)->claimed())->toBeFalse();

    $this->travel(RequireSetupToken::DECAY_SECONDS + 1)->seconds();

    $this->get('/install?token='.$plain)->assertRedirect(route('install'));
});

test('finishing the wizard destroys the link and it cannot be used again', function () {
    $setupToken = app(SetupToken::class);
    $plain = $setupToken->create();
    $this->get('/install?token='.$plain)->assertRedirect(route('install'));

    completeWizardWithLivewire();

    expect(app(InstallationState::class)->installed())->toBeTrue()
        ->and($setupToken->active())->toBeFalse()
        ->and(is_file($setupToken->path()))->toBeFalse();

    $this->get('/install?token='.$plain)->assertNotFound();
    setupLinkOtherBrowser();
    $this->get('/install?token='.$plain)->assertNotFound();
});

test('the command line installation also removes a setup link', function () {
    $setupToken = app(SetupToken::class);
    $setupToken->create();

    app(InstallAgovena::class)(new InstallRequest(
        ownerName: 'Cli Owner',
        ownerEmail: 'cli-link@example.com',
        ownerPassword: 'Secret-Pass-123',
        siteName: 'Cli Shop',
        locale: 'en',
        timezone: 'UTC',
        currencyCode: 'EUR',
        themeId: 'default',
    ), enforceRequirements: false);

    expect($setupToken->active())->toBeFalse();
});

test('a damaged setup link file keeps the installer closed', function () {
    $setupToken = app(SetupToken::class);
    $setupToken->create();
    file_put_contents($setupToken->path(), '{not json');

    $this->get('/install?token=anything')->assertForbidden();
    $this->get('/install')->assertForbidden();
    expect($setupToken->allows(session()->driver()))->toBeFalse();
});

test('agovena:setup-link prints a link whose token opens the installer', function () {
    config(['app.url' => 'https://store.example']);
    url()->forceRootUrl('https://store.example');
    url()->forceScheme('https');

    expect(Artisan::call('agovena:setup-link'))->toBe(0);
    $output = Artisan::output();

    expect($output)->toContain('https://store.example/install?token=')
        ->and($output)->toContain('24 hours and in one browser')
        ->and($output)->not->toContain('uses http://');
    preg_match('/token=([0-9a-f]{48})/', $output, $match);
    expect($match)->toHaveCount(2)
        ->and((string) file_get_contents(app(SetupToken::class)->path()))->not->toContain($match[1]);

    url()->forceRootUrl(null);
    url()->forceScheme('http');
    $this->get('/install?token='.$match[1])->assertRedirect(route('install'));
});

test('agovena:setup-link --url-only prints only the link and replaces the previous one', function () {
    config(['app.url' => 'http://store.example']);
    url()->forceRootUrl('http://store.example');

    Artisan::call('agovena:setup-link', ['--url-only' => true]);
    $first = trim(Artisan::output());
    Artisan::call('agovena:setup-link', ['--url-only' => true, '--hours' => 2]);
    $second = trim(Artisan::output());

    expect($first)->toMatch('#^http://store\.example/install\?token=[0-9a-f]{48}$#')
        ->and($second)->toMatch('#^http://store\.example/install\?token=[0-9a-f]{48}$#')
        ->and($second)->not->toBe($first)
        ->and(app(SetupToken::class)->expiresAt()?->diffInMinutes(now()->addHours(2), true))->toBeLessThan(1.0);

    url()->forceRootUrl(null);
    parse_str((string) parse_url($first, PHP_URL_QUERY), $firstQuery);
    parse_str((string) parse_url($second, PHP_URL_QUERY), $secondQuery);

    $this->get('/install?token='.$firstQuery['token'])->assertForbidden();
    $this->get('/install?token='.$secondQuery['token'])->assertRedirect(route('install'));
});

test('agovena:setup-link refuses an installed store and bad hours', function () {
    $this->artisan('agovena:setup-link', ['--hours' => '0'])->assertFailed();
    $this->artisan('agovena:setup-link', ['--hours' => '1.5'])->assertFailed();
    $this->artisan('agovena:setup-link', ['--hours' => '169'])->assertFailed();
    expect(app(SetupToken::class)->active())->toBeFalse();

    app(InstallationState::class)->markInstalled();

    $this->artisan('agovena:setup-link')
        ->expectsOutputToContain('already installed')
        ->assertFailed();
    expect(app(SetupToken::class)->active())->toBeFalse();
});

test('agovena:doctor reports a waiting and an opened setup link', function () {
    $plain = app(SetupToken::class)->create();

    $this->artisan('agovena:doctor')->expectsOutputToContain('Setup link: waiting to be opened');

    $this->get('/install?token='.$plain)->assertRedirect(route('install'));

    $this->artisan('agovena:doctor')->expectsOutputToContain('Setup link: opened in a browser');
});
