<?php

declare(strict_types=1);

use App\Agovena\Catalog\Capabilities\ProductCapabilityDefinition;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Tax\TaxRateResolver;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCapability;
use Illuminate\Support\Facades\Http;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

test('management api lists and shows content pages', function () {
    Page::query()->create(['title' => 'About us', 'slug' => 'about', 'body' => '<p>Hello</p>', 'body_format' => 'html', 'status' => 'published']);
    Page::query()->create(['title' => 'Draft terms', 'slug' => 'terms', 'body' => 'Plain', 'status' => 'draft']);
    $staff = $this->createStaff([], ['pages.view']);
    $token = $staff->createToken('Pages', ['pages.view'])->plainTextToken;

    $this->asToken($token)->getJson('/api/v1/admin/pages?status=published')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'about')
        ->assertJsonPath('data.0.status', 'published')
        ->assertJsonPath('meta.total', 1);

    $page = Page::query()->where('slug', 'terms')->firstOrFail();
    $this->asToken($token)->getJson('/api/v1/admin/pages/'.$page->id)
        ->assertOk()
        ->assertJsonPath('data.title', 'Draft terms')
        ->assertJsonPath('data.body_format', 'plain')
        ->assertJsonPath('data.url', null);
});

test('management api creates, updates and deletes pages with the Admin rules and sanitizer', function () {
    $staff = $this->createStaff([], ['pages.view', 'pages.manage']);
    $token = $staff->createToken('Pages', ['pages.manage'])->plainTextToken;

    $created = $this->asToken($token)->postJson('/api/v1/admin/pages', [
        'title' => 'Shipping info',
        'body' => '<p onclick="alert(1)">Fast</p><script>alert(1)</script>',
        'status' => 'published',
    ])->assertCreated()
        ->assertJsonPath('data.slug', 'shipping-info')
        ->assertJsonPath('data.body_format', 'html')
        ->json('data');
    expect($created['body'])->not->toContain('script')->not->toContain('onclick')->toContain('Fast')
        ->and($created['url'])->toEndWith('/shipping-info')
        ->and(AuditLog::query()->where('action', 'page.created')->exists())->toBeTrue();

    $this->asToken($token)->patchJson('/api/v1/admin/pages/'.$created['id'], ['status' => 'draft'])
        ->assertOk()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.title', 'Shipping info');
    expect(AuditLog::query()->where('action', 'page.updated')->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/pages', ['title' => 'Admin', 'slug' => 'admin', 'status' => 'draft'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
    $this->asToken($token)->postJson('/api/v1/admin/pages', ['title' => 'Dupe', 'slug' => 'shipping-info', 'status' => 'archived'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug', 'status']);

    $this->asToken($token)->deleteJson('/api/v1/admin/pages/'.$created['id'])
        ->assertOk()
        ->assertJsonPath('ok', true);
    expect(Page::query()->find($created['id']))->toBeNull()
        ->and(AuditLog::query()->where('action', 'page.deleted')->exists())->toBeTrue();
});
test('management api lists the store menus with items and per-language labels', function () {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
    $menu = Menu::query()->create(['handle' => 'header', 'name' => 'Header']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Catalog', 'type' => 'url', 'url' => '/catalog', 'sort' => 1, 'translations' => ['nl' => ['label' => 'Catalogus']]]);
    $staff = $this->createStaff([], ['navigation.view']);
    $token = $staff->createToken('Menus', ['navigation.view'])->plainTextToken;

    $menus = $this->asToken($token)->getJson('/api/v1/admin/menus')->assertOk()->json('data');
    expect(array_column($menus, 'handle'))->toBe(['header', 'footer', 'footer_legal']);

    $this->asToken($token)->getJson('/api/v1/admin/menus/header')
        ->assertOk()
        ->assertJsonPath('data.base_locale', 'en')
        ->assertJsonPath('data.items.0.label', 'Catalog')
        ->assertJsonPath('data.items.0.translations.nl', 'Catalogus')
        ->assertJsonPath('data.items.0.url', '/catalog');

    $this->asToken($token)->getJson('/api/v1/admin/menus/sidebar')->assertNotFound();
});

test('management api adds, edits, reorders and removes menu items like the menu editor', function () {
    config(['agovena.locales' => ['en' => 'English', 'nl' => 'Nederlands']]);
    $page = Page::query()->create(['title' => 'About', 'slug' => 'about', 'body' => '', 'status' => 'published']);
    $staff = $this->createStaff([], ['navigation.view', 'navigation.manage']);
    $token = $staff->createToken('Menus', ['navigation.manage'])->plainTextToken;

    $first = $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items', [
        'label' => 'About us', 'type' => 'page', 'page_id' => $page->id, 'translations' => ['nl' => 'Over ons'],
    ])->assertCreated()
        ->assertJsonPath('data.type', 'page')
        ->assertJsonPath('data.translations.nl', 'Over ons')
        ->json('data');
    $second = $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items', [
        'label' => 'Docs', 'type' => 'url', 'url' => 'https://example.com/docs',
    ])->assertCreated()->json('data');
    expect($second['sort'])->toBeGreaterThan($first['sort'])
        ->and(AuditLog::query()->where('action', 'menu_item.created')->count())->toBe(2);

    $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items', ['label' => 'Bad', 'type' => 'url', 'url' => 'javascript:alert(1)'])
        ->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items', ['label' => 'Bad', 'type' => 'url', 'url' => '/x', 'translations' => ['xx' => 'Nope', 'en' => 'Base']])
        ->assertUnprocessable()->assertJsonValidationErrors(['translations.xx', 'translations.en']);

    $this->asToken($token)->patchJson('/api/v1/admin/menus/footer/items/'.$first['id'], ['translations' => ['nl' => null], 'label' => 'About'])
        ->assertOk()
        ->assertJsonPath('data.label', 'About')
        ->assertJsonPath('data.translations', [])
        ->assertJsonPath('data.page_id', $page->id);

    $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items/reorder', ['items' => [$second['id'], $first['id']]])
        ->assertOk()
        ->assertJsonPath('data.items.0.id', $second['id'])
        ->assertJsonPath('data.items.1.id', $first['id']);
    expect($this->asToken($token)->postJson('/api/v1/admin/menus/footer/items/reorder', ['items' => [$second['id'], $first['id']]])->getContent())
        ->toContain('"translations":{}');
    $this->asToken($token)->postJson('/api/v1/admin/menus/footer/items/reorder', ['items' => [$second['id']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['items']);

    // An item of another menu is not reachable through this menu.
    $this->asToken($token)->patchJson('/api/v1/admin/menus/header/items/'.$first['id'], ['label' => 'Moved'])->assertNotFound();

    $this->asToken($token)->deleteJson('/api/v1/admin/menus/footer/items/'.$second['id'])->assertOk()->assertJsonPath('ok', true);
    expect(MenuItem::query()->find($second['id']))->toBeNull()
        ->and(AuditLog::query()->where('action', 'menu_item.deleted')->exists())->toBeTrue();
});

test('management api syncs exchange rates through the Admin sync action', function () {
    app(SettingsRepository::class)->set('general', 'base_currency', 'EUR');
    Currency::query()->updateOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'prefix' => '€', 'suffix' => '', 'precision' => 2, 'exchange_rate' => '1', 'is_active' => true]);
    $usd = Currency::query()->updateOrCreate(['code' => 'USD'], ['name' => 'US dollar', 'prefix' => '$', 'suffix' => '', 'precision' => 2, 'exchange_rate' => '1', 'is_active' => true]);
    Http::fake(['*' => Http::sequence()
        ->push(['base' => 'EUR', 'rates' => ['USD' => 1.0842]])
        ->push('down', 503)]);
    $staff = $this->createStaff([], ['currencies.view', 'currencies.update']);
    $token = $staff->createToken('Rates', ['currencies.update'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/currencies/sync-rates')
        ->assertOk()
        ->assertJsonPath('data.base', 'EUR')
        ->assertJsonPath('data.updated', 2);
    expect((string) $usd->refresh()->exchange_rate)->toBe('1.08420000')
        ->and(AuditLog::query()->where('action', 'currency.rates_synced')->exists())->toBeTrue();

    $this->asToken($token)->postJson('/api/v1/admin/currencies/sync-rates')
        ->assertStatus(502)
        ->assertJsonPath('code', 'exchange_rates_unavailable');
});

test('management api sets an active currency as base currency like Admin', function () {
    app(SettingsRepository::class)->set('general', 'base_currency', 'EUR');
    $usd = Currency::query()->updateOrCreate(['code' => 'USD'], ['name' => 'US dollar', 'prefix' => '$', 'suffix' => '', 'precision' => 2, 'exchange_rate' => '1.08', 'is_active' => true]);
    $gbp = Currency::query()->updateOrCreate(['code' => 'GBP'], ['name' => 'Pound', 'prefix' => '£', 'suffix' => '', 'precision' => 2, 'exchange_rate' => '0.85', 'is_active' => false]);
    $staff = $this->createStaff([], ['currencies.view', 'settings.update']);
    $token = $staff->createToken('Base', ['settings.update'])->plainTextToken;

    $this->asToken($token)->postJson('/api/v1/admin/currencies/'.$gbp->id.'/base')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency']);
    expect(app(SettingsRepository::class)->get('general', 'base_currency'))->toBe('EUR');

    $this->asToken($token)->postJson('/api/v1/admin/currencies/'.$usd->id.'/base')
        ->assertOk()
        ->assertJsonPath('data.code', 'USD')
        ->assertJsonPath('data.exchange_rate', '1.00000000');
    expect(app(SettingsRepository::class)->get('general', 'base_currency'))->toBe('USD')
        ->and(AuditLog::query()->where('action', 'currency.base_set')->exists())->toBeTrue();
});

test('management api reads the capabilities a product can use and has enabled', function () {
    $product = Product::factory()->create();
    ProductCapability::query()->create(['product_id' => $product->id, 'capability' => 'subscribable', 'config' => ['interval' => 'year', 'interval_count' => 1, 'trial_days' => 14]]);
    $staff = $this->createStaff([], ['products.view']);
    $token = $staff->createToken('Capabilities', ['products.view'])->plainTextToken;

    $data = $this->asToken($token)->getJson('/api/v1/admin/products/'.$product->id.'/capabilities')
        ->assertOk()
        ->assertJsonPath('data.enabled', ['subscribable'])
        ->json('data');
    $byKey = collect($data['capabilities'])->keyBy('key');
    expect($byKey->keys()->all())->toContain('physical', 'shippable', 'subscribable')
        ->and($byKey['shippable']['requires'])->toBe(['physical'])
        ->and($byKey['subscribable']['enabled'])->toBeTrue()
        ->and($byKey['subscribable']['config'])->toBe(['interval' => 'year', 'interval_count' => 1, 'trial_days' => 14])
        ->and($byKey['physical']['enabled'])->toBeFalse();
});

test('management api updates product capabilities through the Admin capability path', function () {
    $product = Product::factory()->create();
    $staff = $this->createStaff([], ['products.view', 'products.update']);
    $token = $staff->createToken('Capabilities', ['products.update'])->plainTextToken;

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', [
        'capabilities' => ['physical', 'shippable', 'subscribable'],
        'shippable' => ['weight_grams' => 750],
        'subscribable' => ['interval' => 'month', 'interval_count' => 3, 'trial_days' => 7],
    ])->assertOk()
        ->assertJsonPath('data.enabled', ['physical', 'shippable', 'subscribable']);
    $product->refresh();
    expect($product->capability('shippable')?->config)->toBe(['weight_grams' => 750])
        ->and($product->capability('subscribable')?->config)->toBe(['interval' => 'month', 'interval_count' => 3, 'trial_days' => 7])
        ->and(AuditLog::query()->where('action', 'product.capabilities_updated')->exists())->toBeTrue();

    // Omitted settings keep their stored values; capabilities left out are switched off.
    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', ['capabilities' => ['physical', 'shippable']])
        ->assertOk()
        ->assertJsonPath('data.enabled', ['physical', 'shippable']);
    expect($product->refresh()->capability('shippable')?->config)->toBe(['weight_grams' => 750]);

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', ['capabilities' => ['shippable']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['capabilities']);
    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', ['capabilities' => ['physical'], 'subscribable' => ['interval' => 'decade']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subscribable.interval']);
});

test('management api honours module availability for product capabilities', function () {
    app(ProductCapabilityRegistry::class)->register(new ProductCapabilityDefinition(
        key: 'matrix_ticket',
        label: 'Matrix ticket',
        providedByModule: 'module-that-is-not-enabled',
    ));
    $product = Product::factory()->create();
    ProductCapability::query()->create(['product_id' => $product->id, 'capability' => 'matrix_ticket', 'config' => null]);
    $staff = $this->createStaff([], ['products.view', 'products.update']);
    $token = $staff->createToken('Capabilities', ['products.view', 'products.update'])->plainTextToken;

    $data = $this->asToken($token)->getJson('/api/v1/admin/products/'.$product->id.'/capabilities')->assertOk()->json('data');
    expect(array_column($data['capabilities'], 'key'))->not->toContain('matrix_ticket')
        ->and($data['unavailable'])->toBe(['matrix_ticket']);

    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', ['capabilities' => ['matrix_ticket']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['capabilities.0']);

    // A capability of a disabled module stays on the product untouched, as in Admin.
    $this->asToken($token)->patchJson('/api/v1/admin/products/'.$product->id.'/capabilities', ['capabilities' => ['physical']])
        ->assertOk();
    expect($product->refresh()->hasCapability('matrix_ticket'))->toBeTrue()
        ->and($product->hasCapability('physical'))->toBeTrue();
});

test('the tax switches are written through the store settings group', function () {
    $staff = $this->createStaff([], ['settings.view', 'settings.update']);
    $token = $staff->createToken('Tax switches', ['settings.update'])->plainTextToken;

    $this->asToken($token)->patchJson('/api/v1/admin/settings/groups/store', ['tax_enabled' => false, 'automatic_tax_rates' => false])
        ->assertOk()
        ->assertJsonFragment(['key' => 'tax_enabled', 'value' => false])
        ->assertJsonFragment(['key' => 'automatic_tax_rates', 'value' => false]);
    expect(app(TaxRateResolver::class)->taxEnabled())->toBeFalse()
        ->and(app(TaxRateResolver::class)->automaticTaxRates())->toBeFalse();
});
