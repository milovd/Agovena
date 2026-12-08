<?php

declare(strict_types=1);

use App\Agovena\Operations\SchedulerHealth;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeViews;
use App\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * Scratch Themes live in their own root under storage/framework/testing, next to a copy of the
 * Default Theme, so the running store never sees them in themes/.
 */
function scratchThemesRoot(): string
{
    return test()->scratchThemesRoot;
}

function scratchThemes(): ThemeManager
{
    $themes = new ThemeManager(app(SettingsRepository::class), scratchThemesRoot());
    app()->instance(ThemeManager::class, $themes);
    app()->forgetInstance(ThemeViews::class);

    return $themes;
}

/**
 * A scratch Theme copied from the Default Theme views, minus the views in $remove.
 * $override maps a view file (relative to views/) to replacement Blade.
 *
 * @param  list<string>  $remove
 * @param  array<string, string>  $override
 * @param  list<string>  $capabilities
 */
function makeScratchTheme(array $remove = [], array $override = [], array $capabilities = ['storefront']): string
{
    $id = 'qa-t1-'.Str::lower(Str::random(6));
    $root = scratchThemesRoot().DIRECTORY_SEPARATOR.$id;

    File::copyDirectory(base_path('themes/default/views'), $root.'/views');
    foreach ($remove as $file) {
        File::delete($root.'/views/'.$file);
    }
    foreach ($override as $file => $blade) {
        File::put($root.'/views/'.$file, $blade);
    }
    // The scratch layout marks every page it wraps, so a test can see whose layout rendered.
    $layout = $root.'/views/layouts/storefront.blade.php';
    File::put($layout, str_replace('<body', '<body data-scratch-theme="'.$id.'"', (string) File::get($layout)));

    File::put($root.'/theme.json', (string) json_encode([
        'id' => $id,
        'name' => 'QA T1 Scratch',
        'version' => '0.1.0',
        // Reuse the built Default assets: this Theme only exists to exercise view resolution.
        'css' => 'themes/default/resources/css/theme.css',
        'capabilities' => $capabilities,
    ]));

    return $id;
}

function activateScratchTheme(string $id): void
{
    $themes = scratchThemes();
    $themes->activate($id);
    // The service provider wires theme:: at boot; run the same registration for the new Theme.
    app(ThemeViews::class)->register($themes->active());
}

beforeEach(function (): void {
    $this->scratchThemesRoot = storage_path('framework/testing/themes-t1-'.Str::lower(Str::random(6)));
    $default = $this->scratchThemesRoot.DIRECTORY_SEPARATOR.'default';
    File::copyDirectory(base_path('themes/default/views'), $default.'/views');
    File::copy(base_path('themes/default/theme.json'), $default.'/theme.json');
    File::copy(base_path('themes/default/settings.schema.php'), $default.'/settings.schema.php');
});

afterEach(function (): void {
    File::deleteDirectory($this->scratchThemesRoot);
});

test('a Theme without a Core page renders it from the Default Theme instead of failing', function (): void {
    $id = makeScratchTheme(remove: ['account/referrals.blade.php']);
    activateScratchTheme($id);
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get(route('customer.referrals'))
        ->assertOk()
        ->assertSee('data-scratch-theme="'.$id.'"', false)
        ->assertSee('id="referrals-heading"', false)
        ->assertSee(__('customer.referrals.affiliate_title'));
});

test('a Theme without a Module page renders it from the Default Theme instead of failing', function (): void {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);
    $id = makeScratchTheme(remove: ['account/downloads.blade.php']);
    activateScratchTheme($id);
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get('/account/downloads')
        ->assertOk()
        ->assertSee('data-scratch-theme="'.$id.'"', false)
        ->assertSee(__('digital::customer.title'));
});

test('a view the Theme ships itself wins over the Default Theme view', function (): void {
    $id = makeScratchTheme(override: [
        'account/referrals.blade.php' => '<div class="store-account"><p>qa-t1-own-referrals</p></div>',
    ]);
    activateScratchTheme($id);
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)
        ->get(route('customer.referrals'))
        ->assertOk()
        ->assertSee('qa-t1-own-referrals')
        ->assertDontSee('id="referrals-heading"', false);
});

test('a view missing from the Theme and the Default Theme still fails', function (): void {
    $id = makeScratchTheme(remove: ['account/referrals.blade.php']);
    activateScratchTheme($id);

    expect(fn () => view('theme::account.qa-t1-nowhere')->render())
        ->toThrow(InvalidArgumentException::class, 'View [account.qa-t1-nowhere] not found.');
});

test('a fallback to the Default Theme is logged once per view, not on every render', function (): void {
    Log::spy();
    $id = makeScratchTheme(remove: ['account/referrals.blade.php']);
    activateScratchTheme($id);
    $customer = Customer::factory()->create();

    $this->actingAs($customer->user)->get(route('customer.referrals'))->assertOk();
    $this->actingAs($customer->user)->get(route('customer.referrals'))->assertOk();

    // A fresh process (new registration) still remembers the view was already reported.
    app()->forgetInstance(ThemeViews::class);
    activateScratchTheme($id);
    $this->actingAs($customer->user)->get(route('customer.referrals'))->assertOk();

    Log::shouldHaveReceived('notice')
        ->withArgs(fn (string $message, array $context = []): bool => ($context['view'] ?? null) === 'account/referrals'
            && ($context['theme'] ?? null) === $id)
        ->once();
    Log::shouldNotHaveReceived('notice', fn (string $message, array $context = []): bool => ($context['view'] ?? null) === 'layouts/storefront');
});

test('the views a Theme lacks are listed against the Default Theme', function (): void {
    $id = makeScratchTheme(remove: [
        'account/referrals.blade.php',
        'account/downloads.blade.php',
        // Admin chrome comes from the Default Theme by design when a Theme has no admin capability.
        'layouts/admin.blade.php',
    ]);
    $themes = scratchThemes();

    expect(app(ThemeViews::class)->missing($themes->find($id)))->toBe(['account/downloads', 'account/referrals'])
        ->and(app(ThemeViews::class)->missing($themes->find('default')))->toBe([]);

    $withAdmin = makeScratchTheme(remove: ['layouts/admin.blade.php'], capabilities: ['storefront', 'admin']);
    $themes = scratchThemes();

    expect(app(ThemeViews::class)->missing($themes->find($withAdmin)))->toBe(['layouts/admin']);
});

test('doctor warns which views the active Theme takes from the Default Theme', function (): void {
    $id = makeScratchTheme(remove: ['account/referrals.blade.php']);
    activateScratchTheme($id);
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__('installer.checks.theme_views').' - '.$id.' is missing 1 view(s) that come from the Default Theme: account/referrals')
        ->assertSuccessful();
});

test('doctor passes the Theme check when the active Theme ships every Default Theme view', function (): void {
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__('installer.checks.theme_views').' - default')
        ->assertSuccessful();
});

test('the Themes page tells staff which pages the active Theme takes from the Default Theme', function (): void {
    $id = makeScratchTheme(remove: ['account/referrals.blade.php', 'account/downloads.blade.php']);
    activateScratchTheme($id);
    $staff = $this->createStaff(permissions: ['admin.access', 'theme.view']);

    $this->actingAs($staff)
        ->get(route('admin.appearance.themes'))
        ->assertOk()
        ->assertSee(trans_choice('admin.appearance.themes.fallback_notice', 2, ['count' => 2]))
        ->assertSeeInOrder(['c-theme-card__fallback', 'account/downloads', 'account/referrals'], false);
});

test('the Themes page shows no fallback notice when the active Theme ships every page', function (): void {
    $staff = $this->createStaff(permissions: ['admin.access', 'theme.view']);

    $this->actingAs($staff)
        ->get(route('admin.appearance.themes'))
        ->assertOk()
        ->assertDontSee('c-theme-card__fallback', false);
});

test('the fallback notice is translated in every locale', function (string $locale): void {
    app()->setLocale($locale);

    expect(trans_choice('admin.appearance.themes.fallback_notice', 1, ['count' => 1]))->not->toBe('admin.appearance.themes.fallback_notice')
        ->and(trans_choice('admin.appearance.themes.fallback_notice', 3, ['count' => 3]))->toContain('3')
        ->and(__('installer.checks.theme_views'))->not->toBe('installer.checks.theme_views');
})->with(['en', 'nl']);
