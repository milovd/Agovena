<?php

declare(strict_types=1);

use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Settings\SettingsRepository;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('logged out storefront header shows styled login and register actions', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(__('storefront.nav.login'), false)
        ->assertSee(__('storefront.nav.register'), false)
        ->assertSee('store-header__auth-link', false)
        ->assertSee('store-header__auth-register', false)
        ->assertSee('store-drawer__auth', false)
        ->assertDontSee('store-drawer__account-toggle', false)
        ->assertDontSee('id="store-mobile-account"', false)
        ->assertDontSee('id="store-account-menu-button"', false);
});

test('logged in customer sees structured account menu without admin', function () {
    $user = User::factory()->create([
        'name' => 'Casey Customer',
        'email' => 'casey@agovena.test',
    ]);

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertSee('id="store-account-menu-button"', false)
        ->assertSee('store-header__account-trigger', false)
        ->assertSee('store-account-menu__identity', false)
        ->assertSee('store-drawer__account-toggle', false)
        ->assertSee('store-drawer__account-icon', false)
        ->assertSee('store-drawer__account-name', false)
        ->assertSee('style="left: unset; right: 0;"', false)
        ->assertSee('Casey Customer', false)
        ->assertSee('casey@agovena.test', false)
        ->assertSee(__('storefront.nav.dashboard'), false)
        ->assertSee(__('storefront.nav.logout'), false)
        ->assertSee('store-account-menu__item--danger', false)
        ->assertDontSee(__('storefront.nav.admin'), false)
        ->assertDontSee(__('storefront.nav.login'), false);
});

test('logged in admin sees account menu with store administration link', function () {
    $staff = $this->createStaff();

    $this->actingAs($staff)
        ->get('/')
        ->assertOk()
        ->assertSee('id="store-account-menu-button"', false)
        ->assertSee(__('storefront.nav.admin'), false)
        ->assertSee(route('admin.dashboard'), false)
        ->assertSee('store-account-menu__item--admin', false);
});

test('customer logout destination remains available from account menu', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertSee(route('customer.logout'), false);
});

test('customer logout is csrf protected and only accepts post', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('customer.logout'))
        ->assertStatus(405);

    $this->actingAs($user)
        ->get('/')
        ->assertSee('method="POST" action="'.route('customer.logout').'"', false)
        ->assertSee('name="_token"', false);

    $this->actingAs($user)
        ->withSession(['_token' => 'logout-csrf-token'])
        ->post(route('customer.logout'), ['_token' => 'logout-csrf-token'])
        ->assertRedirect(route('storefront.home'));

    $this->assertGuest();
});

test('account sidebar signs out with a csrf protected post form instead of a get link', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get(route('customer.account'))->assertOk()->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $logout = route('customer.logout');

    expect($xpath->query('//aside[contains(@class, "store-account__nav")]//a[@href="'.$logout.'"]')->length)->toBe(0)
        ->and($xpath->query('//aside[contains(@class, "store-account__nav")]//form[@method="POST"][@action="'.$logout.'"]//input[@name="_token"]')->length)->toBe(1)
        ->and($xpath->query('//aside[contains(@class, "store-account__nav")]//form[@action="'.$logout.'"]//button[@type="submit"]')->length)->toBe(1);
});

test('verify email page signs out with a post form instead of a get link', function () {
    $user = User::factory()->unverified()->create();

    $html = $this->actingAs($user)->get(route('customer.verification.notice'))->assertOk()->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $logout = route('customer.logout');

    expect($xpath->query('//main//a[@href="'.$logout.'"]')->length)->toBe(0)
        ->and($xpath->query('//main//form[@method="POST"][@action="'.$logout.'"]')->length)->toBe(1);
});

test('footer uses configured store name and logo', function () {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('footer-logo.png')->store('branding', 'public');
    app(SettingsRepository::class)->set('general', 'site_name', 'Northwind Market');
    app(SettingsRepository::class)->set('branding', 'logo_path', $path);

    $this->get('/')
        ->assertOk()
        ->assertSee('Northwind Market', false)
        ->assertSee('store-footer__logo', false)
        ->assertSee('/storage/'.$path, false);
});

test('authenticated footer keeps only the essential account links while module destinations stay in the account', function () {
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);

    $user = User::factory()->create();

    expect(collect(app(CustomerAccountNav::class)->items())->pluck('id'))
        ->toContain('digital-downloads');

    $home = $this->actingAs($user)->get('/')->assertOk()->getContent();
    $footer = substr($home, strpos($home, '<footer class="store-footer"'));
    expect($footer)->toContain(route('customer.account'))
        ->toContain(route('customer.orders.index'))
        ->not->toContain(route('customer.downloads'));

    $this->actingAs($user)->get(route('customer.account'))
        ->assertOk()
        ->assertSee(route('customer.downloads'), false)
        ->assertSee(__('digital::customer.nav'), false);
});

test('guest footer offers sign in instead of private account destinations', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(__('storefront.nav.login'), false)
        ->assertSee(__('storefront.nav.register'), false)
        ->assertDontSee(route('customer.orders.index'), false);
});
