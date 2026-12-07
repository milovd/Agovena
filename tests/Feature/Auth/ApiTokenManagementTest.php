<?php

declare(strict_types=1);

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Api\AdminApiAbilities;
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
        ->set('selectedAbilities', [])
        ->assertSee(__('admin.api_tokens.new'), false)
        ->assertSee('token-name', false)
        ->assertSee('data-resource="customer:account"', false)
        ->assertSee('data-resource="customer:addresses"', false)
        ->assertSee('data-resource="customer:orders"', false)
        ->assertSee('data-resource="customer:invoices"', false)
        ->assertSee('data-resource="customer:credit_notes"', false)
        ->assertSee('data-resource="customer:tickets"', false)
        ->assertSee('data-resource="customer:subscriptions"', false)
        ->assertSee('data-resource="customer:services"', false)
        ->assertSee('data-resource="customer:downloads"', false)
        ->assertSee('data-resource="customer:digital_secrets"', false)
        ->assertSee('data-resource="customer:event_tickets"', false)
        ->assertSee('data-resource="customer:tokens"', false)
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

test('admin token editor only offers management levels the staff user holds and refuses others', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update', 'orders.view']);

    $component = Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('selectedAbilities', []);

    // The full API surface is shown, but levels the user cannot grant are locked with a reason.
    $xpath = apiTokenXPath($component->html());
    $segment = static fn (string $resource, string $level): string => '//li[@data-resource="'.$resource.'"]//button[@data-level="'.$level.'"]';
    expect($xpath->query($segment('products', 'read').'[@*[name()="wire:click"]]')->length)->toBe(1)
        // products.create and products.delete are missing, so Write is locked.
        ->and($xpath->query($segment('products', 'write').'[@aria-disabled="true" and not(@*[name()="wire:click"])]')->length)->toBe(1)
        ->and($xpath->query($segment('products', 'write').'/@title')->item(0)?->nodeValue)->toBe(__('admin.api_tokens.not_grantable_title'))
        ->and($xpath->query($segment('orders', 'read').'[not(@aria-disabled)]')->length)->toBe(1)
        ->and($xpath->query($segment('users', 'read').'[@aria-disabled="true"]')->length)->toBe(1)
        ->and($xpath->query($segment('users', 'none').'[not(@aria-disabled)]')->length)->toBe(1);

    // Levels that are not grantable are ignored server side.
    $component->call('setResourceLevel', 'products', 'write')
        ->call('setResourceLevel', 'users', 'read')
        ->call('setResourceLevel', 'customers', 'write')
        ->call('setResourceLevel', 'unknown', 'write')
        ->call('setResourceLevel', 'products', 'admin');
    expect($component->get('selectedAbilities'))->toBe([]);

    // Posting an ability the user does not hold is rejected server side.
    $component
        ->set('tokenName', 'Overreach')
        ->set('selectedAbilities', ['products.view', 'orders.cancel'])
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

test('access picker groups resources by sidebar category with one none read write control per row', function () {
    $staff = $this->createStaff();

    $xpath = apiTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')->set('selectedAbilities', [])->html());
    $categories = array_map(
        static fn (DOMNode $node): string => trim($node->textContent),
        iterator_to_array($xpath->query('//section[contains(@class, "ag-access-group")]//h3[contains(@class, "ag-access-group__title")]')),
    );
    $levels = static fn (string $resource): array => array_map(
        static fn (DOMNode $node): string => $node->attributes->getNamedItem('data-level')?->nodeValue ?? '',
        iterator_to_array($xpath->query('//li[@data-resource="'.$resource.'"]//div[@role="group"]/button')),
    );

    expect($xpath->query('//section[contains(@class, "ag-access")]')->length)->toBeGreaterThan(1)
        ->and($xpath->query('//table[contains(@class, "ag-table--permission-matrix")]')->length)->toBe(0)
        ->and($xpath->query('//section[contains(@class, "ag-access")]//input[@type="checkbox" and not(@role="switch")]')->length)->toBe(0)
        ->and($categories[0])->toBe(__('admin.nav_groups.commerce'))
        ->and($categories)->toContain(__('admin.nav_groups.catalog'))
        ->and(end($categories))->toBe(__('admin.api_tokens.categories.customer_account'))
        ->and($levels('products'))->toBe(['none', 'read', 'write'])
        ->and($levels('orders'))->toBe(['none', 'read', 'write'])
        // No read ability: None | Write. Only a read ability: None | Read.
        ->and($levels('payments'))->toBe(['none', 'write'])
        ->and($levels('audit'))->toBe(['none', 'read'])
        ->and($levels('customer:tokens'))->toBe(['none', 'write'])
        ->and($levels('customer:invoices'))->toBe(['none', 'read'])
        ->and($xpath->query('//li[@data-resource="products"]//button[@data-level="none" and @aria-pressed="true"]')->length)->toBe(1);
});

function apiResourceKeys(string $resource): array
{
    return array_values(array_column(array_filter(
        AdminApiAbilities::definitions(),
        static fn (array $definition): bool => $definition['group'] === $resource,
    ), 'key'));
}

test('levels map to the exact ability keys of a resource', function () {
    $staff = $this->createStaff();
    // Write covers every ability of the resource, including ones added later.
    $orders = apiResourceKeys('orders');
    expect($orders)->toContain('orders.view', 'orders.update', 'orders.delete', 'orders.cancel');

    $component = Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->assertSet('selectedAbilities', ['*'])
        ->set('selectedAbilities', [])
        ->call('setResourceLevel', 'orders', 'read');
    expect($component->get('selectedAbilities'))->toBe(['orders.view']);

    $component->call('setResourceLevel', 'orders', 'write');
    expect($component->get('selectedAbilities'))->toBe($orders);

    $component->call('setResourceLevel', 'payments', 'write')
        ->call('setResourceLevel', 'customer:tickets', 'read');
    expect($component->get('selectedAbilities'))->toBe([...$orders, ...apiResourceKeys('payments'), 'tickets.read']);

    // Read on a resource without a read ability is not offered.
    $component->call('setResourceLevel', 'payments', 'read');
    expect($component->get('selectedAbilities'))->toContain('payments.record', 'payments.refund');

    $component->call('setResourceLevel', 'orders', 'none')
        ->call('setResourceLevel', 'customer:tickets', 'write');
    expect($component->get('selectedAbilities'))->toBe([...apiResourceKeys('payments'), 'tickets.read', 'tickets.create', 'tickets.reply']);

    $xpath = apiTokenXPath($component->html());
    expect($xpath->query('//li[@data-resource="orders" and @data-level="none"]')->length)->toBe(1)
        ->and($xpath->query('//li[@data-resource="payments" and @data-level="write"]//button[@data-level="write" and @aria-pressed="true"]')->length)->toBe(1)
        ->and($xpath->query('//li[@data-resource="customer:tickets" and @data-level="write"]')->length)->toBe(1);
});

test('category helpers set read write or none on grantable rows only', function () {
    $orders = apiResourceKeys('orders');
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update', ...$orders, 'payments.record']);

    $component = Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('selectedAbilities', [])
        ->call('setCategoryLevel', 'commerce', 'read');
    expect($component->get('selectedAbilities'))->toBe(['orders.view']);

    // Write all takes the highest level the user can grant per row.
    $component->call('setCategoryLevel', 'commerce', 'write');
    expect($component->get('selectedAbilities'))->toBe($orders);

    $component->call('setCategoryLevel', 'catalog', 'write');
    expect($component->get('selectedAbilities'))->toContain('products.view')
        ->and($component->get('selectedAbilities'))->not->toContain('products.update', 'categories.view');

    $component->call('setCategoryLevel', 'customer_account', 'read');
    $customerReads = array_values(array_filter(ApiTokenAbilities::customerKeys(), static fn (string $key): bool => str_ends_with($key, '.read')));
    expect($component->get('selectedAbilities'))->toContain(...$customerReads)
        ->and($component->get('selectedAbilities'))->not->toContain('tokens.revoke');

    $component->call('setCategoryLevel', 'commerce', 'none')
        ->call('setCategoryLevel', 'catalog', 'none')
        ->call('setCategoryLevel', 'customer_account', 'none');
    expect($component->get('selectedAbilities'))->toBe([]);
});

test('full access hides the resource list and ignores level changes', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view']);

    $component = Livewire::actingAs($staff)->test(ApiTokens::class)->call('create')->assertSet('selectedAbilities', ['*']);
    $xpath = apiTokenXPath($component->html());

    expect($xpath->query('//input[@role="switch" and @value="*" and @*[name()="wire:model.live"]="selectedAbilities"]')->length)->toBe(1)
        ->and($xpath->query('//li[contains(@class, "ag-access-row")]')->length)->toBe(0);

    $component->call('setResourceLevel', 'products', 'read')->call('setCategoryLevel', 'catalog', 'write');
    expect($component->get('selectedAbilities'))->toBe(['*']);

    $component->set('selectedAbilities', []);
    expect(apiTokenXPath($component->html())->query('//li[contains(@class, "ag-access-row")]')->length)->toBeGreaterThan(20);
});

test('saving levels stores exactly the mapped keys', function () {
    $staff = $this->createStaff([], ['api.tokens', ...apiResourceKeys('products'), 'orders.view']);

    Livewire::actingAs($staff)
        ->test(ApiTokens::class)
        ->call('create')
        ->set('tokenName', 'Level token')
        ->set('selectedAbilities', [])
        ->call('setResourceLevel', 'products', 'write')
        ->call('setResourceLevel', 'orders', 'read')
        ->call('setResourceLevel', 'customer:tickets', 'write')
        ->call('saveToken')
        ->set('recentPassword', 'password')
        ->call('confirmRecentPassword')
        ->assertHasNoErrors();

    $token = $staff->fresh()->tokens()->where('name', 'Level token')->firstOrFail();
    $products = apiResourceKeys('products');
    expect($token->abilities)->toBe(['tickets.read', 'tickets.create', 'tickets.reply', ...$products, 'orders.view']);

    $management = count($products) + 1;
    $html = Livewire::actingAs($staff)->test(ApiTokens::class)->html();
    expect($html)->toContain(trans_choice('admin.api_tokens.management_count', $management, ['count' => $management]))
        ->and($html)->toContain(trans_choice('admin.api_tokens.customer_count', 3, ['count' => 3]));
});

test('editing a token prefills levels and marks a partial selection as custom', function () {
    $staff = $this->createStaff([], ['api.tokens', 'products.view', 'products.update']);
    $token = $staff->createToken('Prefilled', ['products.view', 'products.update', 'account.read'])->accessToken;

    $xpath = apiTokenXPath(Livewire::actingAs($staff)->test(ApiTokens::class)->call('edit', $token->id)->assertSet('selectedAbilities', ['account.read', 'products.view', 'products.update'])->html());
    expect($xpath->query('//li[@data-resource="customer:account" and @data-level="read"]//button[@data-level="read" and @aria-pressed="true"]')->length)->toBe(1)
        ->and($xpath->query('//li[@data-resource="products" and @data-level="custom"]//span[contains(@class, "ag-access-row__custom")]')->length)->toBe(1)
        ->and($xpath->query('//li[@data-resource="products"]//button[@aria-pressed="true"]')->length)->toBe(0);
});

test('every picker label is translated in English and Dutch', function () {
    $staff = $this->createStaff();
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        foreach (ApiPermissionMatrix::build($staff) as $category) {
            expect($category['label'])->not->toStartWith('admin.');
            foreach ($category['rows'] as $row) {
                expect($row['label'])->not->toStartWith('admin.')
                    ->and($row['hint'])->not->toContain('admin.')
                    ->and($row['hint'])->not->toContain(' - ')
                    ->and($row['hint'])->not->toContain("\u{2014}");
            }
        }
        foreach (['permissions_heading', 'read_all', 'write_all', 'clear', 'read_all_in', 'write_all_in', 'clear_in', 'levels.none', 'levels.read', 'levels.write', 'custom', 'custom_title', 'hint_read_write', 'hint_read_only', 'hint_write_only', 'and', 'actions.update', 'actions.cancel', 'not_grantable_title', 'customer_hint', 'no_permissions', 'categories.customer_account', 'categories.other', 'resources.shipping', 'resources.provisioning'] as $key) {
            expect(__('admin.api_tokens.'.$key))->not->toBe('admin.api_tokens.'.$key);
        }
    }
});
