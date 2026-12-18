<?php

declare(strict_types=1);

use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Storefront\StorefrontTexts;
use App\Agovena\Theme\ThemeManager;
use App\Livewire\Admin\Appearance\Customize;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Customer\Account\Security;
use App\Livewire\Customer\Auth\Login;
use App\Livewire\Customer\Auth\VerifyEmail;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Sign-in pages in the Default Theme (direction A with a photo panel): a split card with the
 * form and a panel. The panel shows the photo the Theme ships, the merchant's photo, or the ink
 * panel; the two-factor code is six boxes that act as one field.
 */

function authPanelConfig(array $values): void
{
    app(ThemeManager::class)->config()->setMany($values);
    app(StorefrontTexts::class)->forget();
}

function twoFactorCustomer(): User
{
    return tap(User::factory()->create(), static function (User $user): void {
        $user->forceFill([
            'two_factor_secret' => app(Google2FA::class)->generateSecretKey(32),
            'two_factor_recovery_codes' => [],
            'two_factor_confirmed_at' => now(),
        ])->save();
    });
}

test('the sign-in page shows the form first and the panel with the shipped photo after it', function (): void {
    $html = $this->get('/login')->assertOk()->getContent();

    $form = strpos($html, 'class="store-auth"');
    $panel = strpos($html, 'store-auth-panel store-auth-panel--photo');
    expect($form)->toBeInt()->and($panel)->toBeInt()->and($form)->toBeLessThan($panel);

    // AVIF and WebP in four widths, a decorative image with its size reserved and a low priority.
    expect($html)->toContain('<picture class="store-auth-panel__media">')
        ->toContain('type="image/avif"')
        ->toContain('images/auth/sign-in-products-1536.avif 1536w')
        ->toContain('images/auth/sign-in-products-480.webp 480w')
        ->toContain('class="store-auth-panel__img store-auth-panel__img--default"')
        ->toContain('width="1536" height="1024" alt="" decoding="async" fetchpriority="low"')
        ->not->toContain('loading="lazy" decoding="async" fetchpriority="low"');

    foreach ([480, 768, 1024, 1536] as $width) {
        foreach (['avif', 'webp'] as $format) {
            expect(public_path("images/auth/sign-in-products-{$width}.{$format}"))->toBeFile();
        }
    }

    expect($html)->toContain(__('storefront.auth_panel.login.title'))
        ->toContain(__('storefront.auth_panel.login.items.0.title'))
        ->toContain('aria-label="'.__('storefront.auth_panel.aria').'"');
});

test('the ink panel shows the same texts without a photo', function (): void {
    authPanelConfig(['auth.panel_style' => 'ink']);

    $this->get('/login')->assertOk()
        ->assertSee('store-auth-panel store-auth-panel--ink', false)
        ->assertDontSee('store-auth-panel__img', false)
        ->assertDontSee('<picture', false)
        ->assertSeeText(__('storefront.auth_panel.login.title'));
});

test('a merchant photo replaces the shipped one and keeps its chosen part in view', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('theme/sign-in.jpg', 'jpeg');
    authPanelConfig(['auth.photo' => 'theme/sign-in.jpg', 'auth.photo_position' => 'right']);

    $html = $this->get('/register')->assertOk()->getContent();

    expect($html)->toContain('store-auth-panel--photo')
        ->toContain('/storage/theme/sign-in.jpg')
        ->toContain('store-auth-panel__img store-auth-panel__img--right')
        ->toContain('fetchpriority="low"')
        ->toContain('loading="eager"')
        ->not->toContain('sign-in-products-1024.webp');
});

test('a merchant photo that is missing, or an unsafe path, never leaves an empty box', function (): void {
    Storage::fake('public');
    authPanelConfig(['auth.photo' => 'theme/gone.jpg']);
    $this->get('/login')->assertOk()
        ->assertSee('store-auth-panel--ink', false)
        ->assertDontSee('store-auth-panel__img', false);

    authPanelConfig(['auth.photo' => '../../.env', 'auth.photo_position' => 'sideways']);
    $this->get('/login')->assertOk()
        ->assertSee('store-auth-panel__img--default', false)
        ->assertDontSee('.env', false);
});

test('every sign-in screen renders its own panel text', function (): void {
    $this->get('/register')->assertOk()->assertSeeText(__('storefront.auth_panel.register.title'));
    $this->get('/forgot-password')->assertOk()
        ->assertSeeText(__('storefront.auth_panel.recovery.title'))
        ->assertSee('aria-current="step"', false);
    $this->get('/reset-password/qa-token?email=qa%40example.test')->assertOk()
        ->assertSeeText(__('storefront.auth_panel.recovery.title'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->get('/account/verify-email')->assertOk()
        ->assertSeeText(__('storefront.auth_panel.verify.title'));
});

test('resending the verification email answers on the page', function (): void {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    Livewire::actingAs($user)->test(VerifyEmail::class)
        ->call('resend')
        ->assertHasNoErrors()
        ->assertSet('status', __('customer.auth.verification_sent'))
        ->assertSeeHtml('role="status"')
        ->assertSee(__('customer.auth.verification_sent'));
});

test('the panel title is a Customizer text: the merchant line replaces the default', function (): void {
    authPanelConfig(['texts' => ['storefront' => ['auth_panel' => ['login' => ['title' => ['en' => 'Your orders, downloads and services in one calm place.']]]]]]);

    $this->get('/login')->assertOk()
        ->assertSeeText('Your orders, downloads and services in one calm place.')
        ->assertDontSeeText('Everything in one place.');

    // A long merchant line may wrap, balanced instead of leaving one word alone.
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_auth.css'));
    expect($css)->toMatch('/\.store-auth-panel__title \{[^}]*text-wrap: balance;/');
});

test('the default panel lines stay short enough for one line on desktop', function (): void {
    foreach (['en', 'nl'] as $locale) {
        foreach (['login', 'register', 'recovery', 'verify', 'two_factor'] as $screen) {
            $title = trans('storefront.auth_panel.'.$screen.'.title', [], $locale);
            expect(mb_strlen($title))->toBeLessThanOrEqual(24, $locale.' '.$screen.': '.$title);
        }
    }
});

test('wrong credentials are one alert above the fields, tied to neither field', function (): void {
    User::factory()->create(['email' => 'qa-auth2@example.test']);

    $html = Livewire::test(Login::class)
        ->set('email', 'qa-auth2@example.test')
        ->set('password', 'not-the-password')
        ->call('login')
        ->assertHasErrors('email')
        ->html();

    expect($html)->toMatch('/<div\s+id="login-error"\s+class="store-auth__alert store-auth__alert--error"\s+role="alert">/')
        ->toContain(__('customer.auth.failed'))
        ->not->toContain('aria-describedby="customer-email-error"')
        ->not->toContain('id="customer-email-error"');
    expect(strpos($html, 'login-error'))->toBeLessThan(strpos($html, 'id="customer-email"'));
});

test('the password field has a show button and the forgot link comes after it', function (): void {
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('data-password-toggle="customer-password"')
        ->toContain('aria-pressed="false"')
        ->toContain('aria-label="'.__('customer.auth.show_password').'"');
    expect(strpos($html, 'id="customer-password"'))->toBeLessThan(strpos($html, __('customer.auth.forgot_link')));
});

test('the two-factor code is six boxes in one labelled group that submit on their own', function (): void {
    $customer = twoFactorCustomer();
    $this->withSession([TotpTwoFactor::SESSION_PENDING_ID => $customer->id]);

    $html = Livewire::test(TwoFactorChallenge::class)->html();

    expect($html)->toContain('data-otp-input')
        ->toContain('data-otp-auto-submit="true"')
        ->toContain('<legend id="two-factor-code-legend" class="ag-otp__legend">'.__('customer.auth.two_factor.code').'</legend>')
        ->toContain('aria-labelledby="two-factor-code-legend"')
        ->toContain('wire:model="code"')
        ->toContain('wire:ignore')
        ->toContain(__('customer.auth.two_factor.auto_submit_hint'))
        ->toContain(__('customer.auth.two_factor.use_recovery'));
    expect(preg_match_all('/data-otp-digit(?!s)/', $html))->toBe(6)
        ->and(substr_count($html, 'inputmode="numeric"'))->toBe(7)
        ->and(substr_count($html, 'autocomplete="one-time-code"'))->toBe(2);
    for ($digit = 1; $digit <= 6; $digit++) {
        expect($html)->toContain('aria-label="'.__('auth.otp.digit', ['number' => $digit, 'total' => 6]).'"');
    }
    expect(__('customer.auth.two_factor.use_recovery'))->toBe('Use a recovery code instead');
});

test('a refused code is reported under the boxes and the boxes point at it', function (): void {
    $customer = twoFactorCustomer();
    $this->withSession([TotpTwoFactor::SESSION_PENDING_ID => $customer->id]);

    $html = Livewire::test(TwoFactorChallenge::class)
        ->set('code', '000000')
        ->call('authenticate')
        ->assertHasErrors('code')
        ->html();

    expect($html)->toContain('data-otp-error="two-factor-code-error"')
        ->toContain('<p id="two-factor-code-error" class="store-field__error" role="alert">')
        ->toContain('two-factor-code-hint two-factor-code-error');
});

test('"Not you?" drops the pending sign-in and goes back to the sign-in page', function (): void {
    $customer = twoFactorCustomer();
    $this->withSession([
        TotpTwoFactor::SESSION_PENDING_ID => $customer->id,
        TotpTwoFactor::SESSION_PENDING_REMEMBER => true,
        TotpTwoFactor::SESSION_PENDING_INTENDED => '/admin',
    ]);

    Livewire::test(TwoFactorChallenge::class)
        ->assertSeeText(__('customer.auth.two_factor.other_account'))
        ->call('cancel')
        ->assertRedirect(route('login'));

    expect(session()->has(TotpTwoFactor::SESSION_PENDING_ID))->toBeFalse()
        ->and(session()->has(TotpTwoFactor::SESSION_PENDING_REMEMBER))->toBeFalse()
        ->and(session()->has(TotpTwoFactor::SESSION_PENDING_INTENDED))->toBeFalse();
    $this->assertGuest();
    $this->get('/login')->assertOk();
});

test('two-factor setup shows the key in groups of four and six boxes without automatic submit', function (): void {
    $customer = User::factory()->create();
    $this->actingAs($customer)->withSession(['auth.password_confirmed_at' => time()]);

    $html = Livewire::test(Security::class)->call('startSetup')->html();

    expect($html)->toContain('store-security-steps')
        ->toContain('data-otp-auto-submit="false"')
        ->toContain('id="totp-code"')
        ->toContain('data-copy-text=')
        ->toMatch('/<code class="store-security-secret"[^>]*>(?:[A-Z2-7]{4} ){7}[A-Z2-7]{4}<\/code>/');
});

test('the Customizer edits the sign-in panel and keeps only safe photo paths', function (): void {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
    $editor = Livewire::actingAs($this->createStaff())->test(Customize::class)
        ->set('tab', 'storefront')
        ->assertSeeText(__('admin.appearance.customize.groups.auth'))
        ->assertSeeText(__('admin.appearance.customize.copy.auth_heading'))
        ->assertSeeHtml('wire:model.blur="values.auth.photo"')
        ->assertSeeHtml('placeholder="'.__('storefront.auth_panel.login.title').'"');

    $editor->set('values.auth.photo', '../secrets/key.jpg')->call('save')->assertHasNoErrors();
    expect(app(ThemeManager::class)->config()->get('auth.photo'))->toBe('');

    $editor->set('values.auth.photo', 'theme/sign-in.jpg')->set('values.auth.panel_style', 'ink')->call('save');
    expect(app(ThemeManager::class)->config()->get('auth.photo'))->toBe('theme/sign-in.jpg')
        ->and(app(ThemeManager::class)->config()->get('auth.panel_style'))->toBe('ink');

    $editor->set('values.auth.panel_style', 'neon')->call('save')->assertHasErrors('values.auth.panel_style');
});
