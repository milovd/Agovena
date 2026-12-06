<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Api\ApiPermissionMatrix;
use App\Agovena\Api\ApiTokenAbilities;
use App\Livewire\Admin\System\ApiTokens;
use App\Models\Customer;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('admin token editor renders create controls and every supported access group', function () {
    $staff = $this->createStaff([], ['api.tokens']);

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->assertSee(__('admin.api_tokens.new'), false)
        ->assertSee('token-name', false)
        ->assertSee('account.read', false)
        ->assertSee('addresses.create', false)
        ->assertSee('orders.pay', false)
        ->assertSee('invoices.read', false)
        ->assertSee('credit_notes.read', false)
        ->assertSee('tickets.read', false)
        ->assertSee('subscriptions.read', false)
        ->assertSee('services.read', false)
        ->assertSee('downloads.read', false)
        ->assertSee('digital_secrets.read', false)
        ->assertSee('event_tickets.read', false)
        ->assertSee('tokens.revoke', false)
        ->assertSee('token-ip-allowlist', false);
});

test('admin token list does not label a scoped token as full access', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $scoped = $staff->createToken('Scoped integration', ['account.read'])->accessToken;
    $unrestricted = $staff->createToken('Unrestricted integration', ['*'])->accessToken;

    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    $xpath = new DOMXPath($document);
    $scopedRow = $xpath->query('//tr[@*[name()="wire:key"]="pat-'.$scoped->id.'"]')->item(0);
    $unrestrictedRow = $xpath->query('//tr[@*[name()="wire:key"]="pat-'.$unrestricted->id.'"]')->item(0);
    expect($scopedRow)->not->toBeNull()
        ->and($unrestrictedRow)->not->toBeNull()
        ->and($xpath->query('./td[2]//span[contains(@class, "ag-badge")]', $scopedRow)->length)->toBe(0)
        ->and($xpath->query('./td[2]//span[contains(@class, "ag-badge")]', $unrestrictedRow)->length)->toBe(1)
        ->and($xpath->query('./td[2]', $unrestrictedRow)->item(0)->textContent)->toContain(__('admin.api_tokens.full_access'));
});

test('admin token list keeps token facts and named actions in accessible mobile rows', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $token = $staff->createToken('Scoped integration', ['account.read'])->accessToken;

    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    $xpath = new DOMXPath($document);
    $table = $xpath->query('//table[contains(@class, "ag-table--mobile-cards") and contains(@class, "ag-table--api-tokens")]')->item(0);
    $row = $xpath->query('//tr[@*[name()="wire:key"]="pat-'.$token->id.'"]')->item(0);
    expect($table)->not->toBeNull()
        ->and($row)->not->toBeNull()
        ->and($xpath->query('./td', $row)->length)->toBe(6)
        ->and(array_map(static fn (DOMNode $cell): string => $cell->attributes->getNamedItem('data-label')?->nodeValue ?? '', iterator_to_array($xpath->query('./td', $row))))
        ->toBe([
            __('admin.api_tokens.name'),
            __('admin.api_tokens.access'),
            __('admin.api_tokens.ip_label'),
            __('admin.api_tokens.last_used'),
            __('admin.api_tokens.expires_at'),
            __('common.actions'),
        ])
        ->and($xpath->query('./td[last()]//button[@aria-label]', $row)->length)->toBe(3)
        ->and($xpath->query('./td[last()]//button[@aria-haspopup="menu"]', $row)->length)->toBe(1)
        ->and($xpath->query('./td[last()]//*[@role="menuitem" and contains(@class, "ag-menu__item--danger")]', $row)->length)->toBe(1);
});

test('admin token mobile labels and actions are localized in English and Dutch', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $staff->createToken('Scoped integration', ['account.read']);

    $labelsByLocale = [];
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        $lastUsed = __('admin.api_tokens.last_used');
        $actions = __('common.actions');
        expect($lastUsed)->not->toBe('admin.api_tokens.last_used')
            ->and($actions)->not->toBe('common.actions');
        $labelsByLocale[$locale] = [$lastUsed, $actions];
        $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $row = $xpath->query('//section[contains(@class, "ag-api-token-list")]//tbody/tr')->item(0);
        expect($row)->not->toBeNull()
            ->and($xpath->query('./td[@data-label="'.__('admin.api_tokens.last_used').'" and @data-label!=""]', $row)->length)->toBe(1)
            ->and($xpath->query('./td[@data-label="'.__('common.actions').'" and @data-label!=""]//button[@aria-label]', $row)->length)->toBe(3);
    }
    expect($labelsByLocale['nl'][0])->not->toBe($labelsByLocale['en'][0])
        ->and($labelsByLocale['nl'][1])->not->toBe($labelsByLocale['en'][1]);
});

test('admin token list renders a standalone empty state without an empty table row', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $xpath = new DOMXPath($document);
    expect($xpath->query('//section[contains(@class, "ag-api-token-list")]//div[contains(@class, "ag-empty") and @role="status"]')->length)->toBe(1)
        ->and($xpath->query('//section[contains(@class, "ag-api-token-list")]//table')->length)->toBe(0);
});

test('full access is shown once in the access column rather than repeated below the token name', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $token = $staff->createToken('Full integration', ['*'])->accessToken;
    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $xpath = new DOMXPath($document);
    $row = $xpath->query('//tr[@*[name()="wire:key"]="pat-'.$token->id.'"]')->item(0);
    expect($row)->not->toBeNull()
        ->and($xpath->query('./td[1]//span[contains(@class, "ag-muted")]', $row)->length)->toBe(0)
        ->and($xpath->query('./td[2]//span[contains(@class, "ag-badge")]', $row)->length)->toBe(1);
});

test('module api routes resolve to their token access permissions', function () {
    expect(ApiTokenAbilities::forRoute('api.v1.subscriptions.index'))->toBe(ApiTokenAbilities::SUBSCRIPTIONS_READ)
        ->and(ApiTokenAbilities::forRoute('api.v1.services.show'))->toBe(ApiTokenAbilities::SERVICES_READ)
        ->and(ApiTokenAbilities::forRoute('api.v1.downloads.file'))->toBe(ApiTokenAbilities::DOWNLOADS_READ)
        ->and(ApiTokenAbilities::forRoute('api.v1.digital-secrets.index'))->toBe(ApiTokenAbilities::DIGITAL_SECRETS_READ)
        ->and(ApiTokenAbilities::forRoute('api.v1.event-tickets.show'))->toBe(ApiTokenAbilities::EVENT_TICKETS_READ)
        ->and(ApiTokenAbilities::forRoute('api.v1.unknown.index'))->toBeNull();
});

test('every authenticated api route has token ability middleware', function () {
    $routes = collect(app('router')->getRoutes())
        ->filter(static function ($route): bool {
            return str_starts_with($route->uri(), 'api/v1/')
                && in_array('auth:sanctum', $route->middleware(), true);
        });

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect(collect($route->gatherMiddleware())
            ->contains(fn (string $name): bool => str_starts_with($name, 'api.ability') || str_starts_with($name, 'api.permission:')))
            ->toBeTrue('Route '.$route->uri().' lacks api.ability or api.permission middleware');
    }
});

test('every management api route is guarded by api.permission with a registered staff permission', function () {
    $permissions = array_keys(app(AdminRegistrar::class)->permissions());
    $routes = collect(app('router')->getRoutes())
        ->filter(static fn ($route): bool => str_starts_with($route->uri(), 'api/v1/admin'));

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        $guard = collect($route->gatherMiddleware())->first(fn (string $name): bool => str_starts_with($name, 'api.permission:'));
        expect($guard)->toBeString('Route '.$route->uri().' lacks api.permission middleware');
        foreach (explode(',', substr((string) $guard, strlen('api.permission:'))) as $permission) {
            expect($permissions)->toContain($permission);
        }
    }
});

test('admin token editor stores granular abilities and a normalized ip policy', function () {
    $staff = $this->createStaff([], ['api.tokens']);

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('tokenName', 'Order automation')
        ->set('selectedAbilities', ['account.read', 'orders.read'])
        ->set('tokenIpAllowlist', "203.0.113.10\n2001:0db8:0:0:0:0:0:1")
        ->call('saveToken')
        ->assertSet('showingPasswordConfirmation', true)
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors();

    $token = $staff->fresh()->tokens()->where('name', 'Order automation')->first();

    expect($token)->not->toBeNull()
        ->and($token->abilities)->toBe(['account.read', 'orders.read'])
        ->and($token->ip_allowlist)->toBe(['203.0.113.10', '2001:db8::1']);
});

test('admin token editor updates token metadata without changing the secret', function () {
    $staff = $this->createStaff([], ['api.tokens']);
    $token = $staff->createToken('Old name', ['account.read'])->accessToken;
    $token->forceFill(['ip_allowlist' => ['203.0.113.10']])->save();
    $secretHash = $token->token;

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('edit', $token->id)
        ->set('tokenName', 'Updated name')
        ->set('selectedAbilities', ['account.read', 'account.update'])
        ->set('tokenIpAllowlist', '')
        ->call('saveToken')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors();

    $updated = $staff->fresh()->tokens()->findOrFail($token->id);

    expect($updated->name)->toBe('Updated name')
        ->and($updated->abilities)->toBe(['account.read', 'account.update'])
        ->and($updated->ip_allowlist)->toBe([])
        ->and($updated->token)->toBe($secretHash);
});

test('api token abilities protect account routes', function () {
    $customer = Customer::factory()->create();
    $created = $customer->user->createToken('Orders only', ['orders.read']);

    $this->withToken($created->plainTextToken)
        ->getJson('/api/v1/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope');

    $this->withToken($created->plainTextToken)
        ->getJson('/api/v1/orders')
        ->assertOk();

    $this->withToken($created->plainTextToken)
        ->deleteJson('/api/v1/auth/tokens')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope');
});

test('password token endpoint accepts a scoped ability selection', function () {
    $customer = Customer::factory()->create();

    $created = $this->postJson('/api/v1/auth/tokens', [
        'email' => $customer->email,
        'password' => 'password',
        'name' => 'Scoped integration',
        'abilities' => ['account.read'],
    ])->assertCreated()->json();

    $token = $customer->user->tokens()->where('name', 'Scoped integration')->firstOrFail();
    expect($token->abilities)->toBe(['account.read']);

    $this->withToken($created['token'])
        ->getJson('/api/v1/me')
        ->assertOk();

    $this->withToken($created['token'])
        ->getJson('/api/v1/orders')
        ->assertForbidden()
        ->assertJsonPath('code', 'insufficient_scope');
});

test('api token can revoke itself when the revoke ability is granted', function () {
    $customer = Customer::factory()->create();
    $revocable = $customer->user->createToken('Revocable', ['tokens.revoke']);

    expect($revocable->accessToken->fresh()->abilities)->toBe(['tokens.revoke']);

    $this->withToken($revocable->plainTextToken)
        ->deleteJson('/api/v1/auth/tokens')
        ->assertOk();

    expect($customer->user->tokens()->whereKey($revocable->accessToken->id)->exists())->toBeFalse();
});

test('api token ip policy is isolated per token and an empty policy allows every ip', function () {
    $customer = Customer::factory()->create();
    $allowed = $customer->user->createToken('Restricted', ['account.read']);
    $allowed->accessToken->forceFill(['ip_allowlist' => ['203.0.113.10']])->save();
    $open = $customer->user->createToken('Open', ['account.read']);
    $open->accessToken->forceFill(['ip_allowlist' => []])->save();

    $this->withToken($allowed->plainTextToken)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->getJson('/api/v1/me')
        ->assertOk();

    $this->withToken($allowed->plainTextToken)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
        ->getJson('/api/v1/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'ip_not_allowed');

    $this->withToken($open->plainTextToken)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.50'])
        ->getJson('/api/v1/me')
        ->assertOk();
});

test('admin token editor only offers management abilities the staff user holds and refuses others', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update']);

    $component = Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('selectedAbilities', [])
        ->assertSee('value="products.view"', false)
        ->assertSee('value="products.update"', false);

    // The full API surface is shown, but permissions the user lacks are locked.
    $xpath = apiTokenXPath($component->html());
    expect($xpath->query('//input[@value="products.view" and @*[name()="wire:model.live"]]')->length)->toBe(1)
        ->and($xpath->query('//input[@value="orders.view" and @disabled and @aria-disabled="true"]')->length)->toBe(1)
        ->and($xpath->query('//input[@value="orders.view" and @*[name()="wire:model.live"]]')->length)->toBe(0)
        ->and($xpath->query('//input[@value="users.update" and @disabled]')->length)->toBe(1)
        ->and($xpath->query('//input[@value="orders.view"]/@title')->item(0)?->nodeValue)->toBe(__('admin.api_tokens.not_grantable_title'));

    // Posting an ability the user does not hold is rejected server side.
    $component
        ->set('tokenName', 'Overreach')
        ->set('selectedAbilities', ['products.view', 'orders.view'])
        ->call('saveToken')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasErrors(['selectedAbilities']);
    expect($staff->fresh()->tokens()->where('name', 'Overreach')->exists())->toBeFalse();

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('tokenName', 'Catalog sync')
        ->set('selectedAbilities', ['products.view', 'products.update'])
        ->set('tokenExpiresAt', now()->addDays(30)->format('Y-m-d'))
        ->call('saveToken')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors();

    $token = $staff->fresh()->tokens()->where('name', 'Catalog sync')->firstOrFail();
    expect($token->abilities)->toBe(['products.view', 'products.update'])
        ->and($token->expires_at)->not->toBeNull()
        ->and($token->expires_at->isFuture())->toBeTrue();
});

test('expired admin tokens are rejected by the api and shown as expired in the list', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view']);
    $expired = $staff->createToken('Old', ['products.view'], now()->subDay());

    $this->withToken($expired->plainTextToken)
        ->getJson('/api/v1/admin/products')
        ->assertUnauthorized();

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->assertSee(__('admin.api_tokens.expired'));
});

test('owner tokens with full access are bounded by the owner permissions at request time', function () {
    $owner = $this->createStaff();
    $token = $owner->createToken('Owner automation', ['*'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/products')->assertOk();
    $this->withToken($token)->getJson('/api/v1/admin/orders')->assertOk();
    $this->withToken($token)->getJson('/api/v1/admin/settings/store')->assertOk();
});

function apiTokenXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    try {
        $document->loadHTML($html, LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    return new DOMXPath($document);
}

test('permission matrix groups resources by sidebar category with view create update delete and other columns', function () {
    $staff = $this->createStaff();

    $xpath = apiTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')->html());
    $categories = array_map(
        static fn (DOMNode $node): string => trim($node->textContent),
        iterator_to_array($xpath->query('//table[contains(@class, "ag-table--permission-matrix")]//tr[contains(@class, "ag-permission-matrix__category")]/th/span[contains(@class, "ag-permission-matrix__category-name")]')),
    );

    expect($xpath->query('//section[contains(@class, "ag-permission-matrix")]')->length)->toBe(1)
        ->and($xpath->query('//table[contains(@class, "ag-table--permission-matrix")]')->length)->toBe(1)
        ->and($categories)->toContain(__('admin.nav_groups.commerce'), __('admin.nav_groups.catalog'), __('admin.api_tokens.categories.customer_account'))
        ->and(end($categories))->toBe(__('admin.api_tokens.categories.customer_account'))
        ->and($xpath->query('//thead//th[contains(@class, "ag-permission-matrix__col")]')->length)->toBe(5)
        // Products: four CRUD cells, nothing in Other.
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-products"]/td[contains(@class, "ag-permission-matrix__cell")]//input')->length)->toBe(4)
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-products"]/td[contains(@class, "ag-permission-matrix__cell--other") and contains(@class, "ag-permission-matrix__cell--empty")]')->length)->toBe(1)
        // Orders: cancel does not fit a CRUD column and lands in Other as a labelled chip; create is an empty cell.
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-orders"]/td[contains(@class, "ag-permission-matrix__cell--other")]//label[contains(@class, "ag-permission-matrix__chip")]//input[@value="orders.cancel"]')->length)->toBe(1)
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-orders"]/td[@data-label="'.__('admin.api_tokens.columns.create').'" and contains(@class, "ag-permission-matrix__cell--empty")]')->length)->toBe(1)
        // Customer scopes use the same shape: orders.read sits in the View column, orders.pay in Other.
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-customer:orders"]/td[@data-label="'.__('admin.api_tokens.columns.view').'"]//input[@value="orders.read"]')->length)->toBe(1)
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-customer:orders"]/td[contains(@class, "ag-permission-matrix__cell--other")]//input[@value="orders.pay"]')->length)->toBe(1);
});

test('full access locks the matrix and shows every cell as checked', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view']);

    $xpath = apiTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')->assertSet('selectedAbilities', ['*'])->html());
    $cells = $xpath->query('//table[contains(@class, "ag-table--permission-matrix")]//td//input[@type="checkbox"]');

    expect($cells->length)->toBeGreaterThan(20)
        ->and($xpath->query('//table[contains(@class, "ag-table--permission-matrix")]//td//input[@type="checkbox" and not(@disabled)]')->length)->toBe(0)
        ->and($xpath->query('//table[contains(@class, "ag-table--permission-matrix")]//td//input[@type="checkbox" and not(@checked)]')->length)->toBe(0)
        ->and($xpath->query('//input[@value="*" and @*[name()="wire:model.live"]]')->length)->toBe(1)
        ->and($xpath->query('//button[@*[name()="wire:click"]="selectAllGrantable" and @disabled]')->length)->toBe(1);
});

test('column and row helpers only select grantable abilities', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update', 'orders.view', 'orders.cancel']);

    $component = Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('selectedAbilities', [])
        ->call('toggleColumn', 'view');

    $afterColumn = $component->get('selectedAbilities');
    $customerReads = array_values(array_filter(ApiTokenAbilities::customerKeys(), static fn (string $key): bool => str_ends_with($key, '.read')));
    expect($afterColumn)->toContain('products.view', 'orders.view', ...$customerReads)
        ->and($afterColumn)->not->toContain('categories.view', 'customers.view', 'products.update', '*');

    // Toggling the column again clears it.
    $component->call('toggleColumn', 'view');
    expect($component->get('selectedAbilities'))->toBe([]);

    $component->call('toggleRow', 'products');
    expect($component->get('selectedAbilities'))->toBe(['products.view', 'products.update']);

    $component->call('toggleColumn', 'other');
    expect($component->get('selectedAbilities'))->toContain('orders.cancel', 'orders.pay', 'tickets.reply', 'tokens.revoke')
        ->and($component->get('selectedAbilities'))->not->toContain('payments.refund', 'invoices.void');

    $component->call('selectAllGrantable');
    $all = $component->get('selectedAbilities');
    sort($all);
    $expected = array_merge(['products.view', 'products.update', 'orders.view', 'orders.cancel'], ApiTokenAbilities::customerKeys());
    sort($expected);
    expect($all)->toBe($expected);

    $component->call('clearAbilities');
    expect($component->get('selectedAbilities'))->toBe([]);

    // A row the user cannot grant anything in is a no-op.
    $component->call('toggleRow', 'users');
    expect($component->get('selectedAbilities'))->toBe([]);
});

test('saving the matrix stores exactly the selected keys', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update', 'orders.view', 'orders.cancel']);

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('tokenName', 'Matrix token')
        ->set('selectedAbilities', [])
        ->call('toggleRow', 'products')
        ->call('toggleRow', 'customer:tickets')
        ->call('saveToken')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors();

    $token = $staff->fresh()->tokens()->where('name', 'Matrix token')->firstOrFail();
    expect($token->abilities)->toBe(['tickets.read', 'tickets.create', 'tickets.reply', 'products.view', 'products.update']);

    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    expect($html)->toContain(trans_choice('admin.api_tokens.management_count', 2, ['count' => 2]))
        ->and($html)->toContain(trans_choice('admin.api_tokens.customer_count', 3, ['count' => 3]));
});

test('editing a token prefills the matrix with its stored abilities', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view']);
    $token = $staff->createToken('Prefilled', ['products.view', 'account.read'])->accessToken;

    $xpath = apiTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('edit', $token->id)->assertSet('selectedAbilities', ['account.read', 'products.view'])->html());
    expect($xpath->query('//thead//input[@*[name()="wire:click"]="toggleColumn(\'view\')" and not(@checked)]')->length)->toBe(1)
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-products"]/th//input[@checked]')->length)->toBe(1)
        ->and($xpath->query('//tr[@*[name()="wire:key"]="matrix-row-customer:account"]/th//input[@checked]')->length)->toBe(0);
});

test('every matrix label is translated in English and Dutch', function () {
    $staff = $this->createStaff();
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        foreach (ApiPermissionMatrix::build($staff) as $category) {
            expect($category['label'])->not->toStartWith('admin.');
            foreach ($category['rows'] as $row) {
                expect($row['label'])->not->toStartWith('admin.');
            }
        }
        foreach (['permissions_heading', 'select_grantable', 'clear', 'resource', 'not_grantable_title', 'customer_hint', 'no_permissions', 'columns.view', 'columns.other', 'categories.customer_account', 'categories.other', 'resources.shipping', 'resources.provisioning'] as $key) {
            expect(__('admin.api_tokens.'.$key))->not->toBe('admin.api_tokens.'.$key);
        }
    }
});
