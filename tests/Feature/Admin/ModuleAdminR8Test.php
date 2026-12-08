<?php

declare(strict_types=1);

use Agovena\Modules\Digital\Http\Livewire\Admin\AssetsIndex;
use Agovena\Modules\DigitalDelivery\Http\Livewire\Admin\SecretsIndex;
use Agovena\Modules\Domains\Http\Livewire\Admin\RegistrationsIndex;
use Agovena\Modules\Domains\Models\DomainRegistration;
use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\InstanceShow;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\InstancesIndex;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\Servers;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Extensions\ExtensionSettingDefinition;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Provisioning\Contracts\Provisioner;
use App\Agovena\Provisioning\Contracts\ProvisionerLifecycle;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Provisioning\ServiceInstanceInfo;
use App\Livewire\Admin\Referrals\Index as AdminReferrals;
use App\Livewire\Admin\Webhooks\Index as AdminWebhooks;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReferralCode;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/** Inner markup of an icon, to tell one glyph from another in rendered HTML. */
function r8IconInner(string $name): string
{
    preg_match('/<svg[^>]*>(.*)<\/svg>/s', Blade::render('<x-ag.icon name="'.$name.'" :size="16" />'), $match);

    return trim($match[1] ?? '');
}

function r8Heading(string $html): string
{
    preg_match('/<h1 class="admin-page__heading">(.*?)<\/h1>/s', $html, $match);

    return trim(html_entity_decode($match[1] ?? ''));
}

/** A provider with lifecycle support that never leaves the process. */
final class R8LifecycleProvisioner implements Provisioner, ProvisionerLifecycle
{
    public function id(): string
    {
        return 'fixture-r8-lifecycle';
    }

    public function label(): string
    {
        return 'R8 lifecycle fixture';
    }

    public function provision(ServiceInstanceInfo $instance): void {}

    public function poll(ServiceInstanceInfo $instance): ServiceInstanceInfo
    {
        return $instance;
    }

    public function activate(ServiceInstanceInfo $instance): void {}

    public function suspend(ServiceInstanceInfo $instance): void {}

    public function unsuspend(ServiceInstanceInfo $instance): void {}

    public function terminate(ServiceInstanceInfo $instance): void {}

    public function changePlan(ServiceInstanceInfo $instance, string|array $plan): void {}

    public function syncStatus(ServiceInstanceInfo $instance): ServiceInstanceInfo
    {
        return $instance;
    }
}

function r8Provisioning(array $overrides = []): ServiceInstance
{
    app(ProvisionerRegistry::class)->register(new R8LifecycleProvisioner);

    return ServiceInstance::query()->create($overrides + [
        'number' => 'SVC-R8-001',
        'status' => ServiceInstanceStatus::Active,
        'provider_key' => 'fixture-r8-lifecycle',
        'external_ref' => 'r8-external-ref',
        'customer_email' => 'r8@example.test',
    ]);
}

/*
 * These Admin view changes ship in the Modules: Provisioning, Domains and Digital Delivery
 * 1.1.4 and Downloads 1.1.3. CI also runs Core against the released optional-packages,
 * whose older Modules render the previous views; those tests are skipped there and the
 * Core lists keep their assertions.
 */
const R8_MODULE_VERSIONS = [
    'provisioning' => '1.1.4',
    'domains' => '1.1.4',
    'digital-delivery' => '1.1.4',
    'downloads' => '1.1.3',
];

function r8ModuleHasAdminViews(string $module): bool
{
    $version = app(ModuleManager::class)->manifest($module)?->version;

    return $version !== null && version_compare($version, R8_MODULE_VERSIONS[$module], '>=');
}

/* PROV-02, DOM-01, DDEL-01: every empty state has a title and a short explanation. */

it('explains the empty services list and keeps the clear filter action when filtered', function (string $locale): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the explained services empty state');
    app()->setLocale($locale);
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);

    expect(__('provisioning::admin.empty_text'))->not->toBe('provisioning::admin.empty_text');

    $page = Livewire::actingAs($this->createStaff(permissions: ['provisioning.view']))->test(InstancesIndex::class);
    $page->assertSee('class="ag-empty__text"', false)
        ->assertSee(__('provisioning::admin.empty_text'));

    $page->set('status', 'failed')
        ->assertSee(__('common.no_matching_filter'))
        ->assertSee('class="ag-empty__actions"', false)
        ->assertSee(__('common.clear_filter'));
})->with(['en', 'nl']);

it('explains the empty servers list and offers an add server action', function (string $locale): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the explained servers empty state');
    app()->setLocale($locale);
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);

    expect(__('provisioning::admin.no_servers_text'))->not->toBe('provisioning::admin.no_servers_text');

    $html = Livewire::actingAs($this->createStaff())->test(Servers::class)->html();

    preg_match('/<div class="ag-empty" role="status">(.*?)<\/div>/s', $html, $box);
    expect($box[1] ?? '')->toContain('class="ag-empty__title"')
        ->toContain('class="ag-empty__text"')
        ->toContain(e(__('provisioning::admin.no_servers_text')))
        ->toContain('class="ag-empty__actions"')
        ->toContain('wire:click="create"')
        ->toContain(e(__('provisioning::admin.add_server')));
})->with(['en', 'nl']);

it('explains the empty downloads list', function (string $locale): void {
    skipWhenModuleOlderThan('downloads', R8_MODULE_VERSIONS['downloads'], 'the explained downloads empty state');
    app()->setLocale($locale);
    installAndEnableModule('downloads');
    app(SyncRegisteredPermissions::class)(force: true);

    expect(__('digital::admin.empty_text'))->not->toBe('digital::admin.empty_text');

    Livewire::actingAs($this->createStaff())->test(AssetsIndex::class)
        ->assertSee('class="ag-empty__text"', false)
        ->assertSee(__('digital::admin.empty_text'));
})->with(['en', 'nl']);

it('explains the empty domains list and keeps the clear filter action when filtered', function (string $locale): void {
    skipWhenModuleOlderThan('domains', R8_MODULE_VERSIONS['domains'], 'the explained domains empty state');
    app()->setLocale($locale);
    installAndEnableModules(['domains']);
    app(SyncRegisteredPermissions::class)(force: true);

    expect(__('domains::admin.empty_text'))->not->toBe('domains::admin.empty_text');

    $page = Livewire::actingAs($this->createStaff())->test(RegistrationsIndex::class);
    $page->assertSee('class="ag-empty__text"', false)
        ->assertSee(__('domains::admin.empty_text'));

    $page->set('status', 'failed')
        ->assertSee(__('domains::admin.filtered_empty'))
        ->assertSee('class="ag-empty__actions"', false)
        ->assertSee(__('domains::admin.clear_filter'));
})->with(['en', 'nl']);

it('explains the empty pools and deliveries lists of digital delivery', function (string $locale): void {
    skipWhenModuleOlderThan('digital-delivery', R8_MODULE_VERSIONS['digital-delivery'], 'the explained pools and deliveries empty states');
    app()->setLocale($locale);
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);

    foreach (['empty_products_text', 'empty_deliveries_text'] as $key) {
        expect(__('digital-delivery::admin.'.$key))->not->toBe('digital-delivery::admin.'.$key);
    }

    $html = Livewire::actingAs($this->createStaff())->test(SecretsIndex::class)->html();

    expect(substr_count($html, 'class="ag-empty__text"'))->toBe(2)
        ->and($html)->toContain(e(__('digital-delivery::admin.empty_deliveries_text')));
})->with(['en', 'nl']);

/* PROV-03, PROV-04: service detail follows the order and invoice detail pattern. */

it('shows the status in the header, three metric cards and icon actions with their confirmations', function (): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the service detail header and metric cards');
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $instance = r8Provisioning();

    $html = Livewire::actingAs($this->createStaff())->test(InstanceShow::class, ['instance' => $instance])->html();

    expect(r8Heading($html))->toBe('SVC-R8-001');

    preg_match('/<header class="admin-page__header.*?<\/header>/s', $html, $header);
    $header = $header[0] ?? '';
    expect($header)->toContain('ag-badge--success')
        ->and($header)->toContain('wire:click="syncStatus"')
        ->and($header)->toContain('wire:click="suspend"')
        ->and($header)->toContain('wire:click="terminate"')
        ->and($header)->toContain('ag-icon-btn ag-icon-btn--header ag-icon-btn--danger')
        ->and($header)->toContain('title="'.e(__('provisioning::admin.sync_status')).'"')
        ->and($header)->toContain('aria-label="'.e(__('provisioning::admin.suspend')).' SVC-R8-001"')
        ->and($header)->toContain('wire:confirm="'.e(__('provisioning::admin.suspend_confirm')).'"')
        ->and($header)->toContain('wire:confirm="'.e(__('provisioning::admin.terminate_confirm')).'"');

    expect($html)->not->toContain('ag-btn--danger')
        ->not->toContain('service-actions-heading')
        ->not->toContain('service-details-heading')
        ->and(substr_count($html, 'class="ag-metric"'))->toBe(3)
        ->and($html)->toContain('class="ag-order-layout');
});

it('lists the unsuspend action for a suspended service and the workflow actions for a failed one', function (): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the service detail icon actions');
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $manager = $this->createStaff();

    $suspended = r8Provisioning(['number' => 'SVC-R8-SUSP', 'status' => ServiceInstanceStatus::Suspended]);
    $html = Livewire::actingAs($manager)->test(InstanceShow::class, ['instance' => $suspended])->html();
    expect($html)->toContain('wire:click="unsuspend"')
        ->toContain('wire:confirm="'.e(__('provisioning::admin.unsuspend_confirm')).'"')
        ->not->toContain('wire:click="suspend"')
        ->and(r8IconInner('play'))->not->toBe('')
        ->and($html)->toContain(r8IconInner('play'));

    $pending = r8Provisioning(['number' => 'SVC-R8-PEND', 'status' => ServiceInstanceStatus::Pending, 'provider_key' => 'manual']);
    expect(Livewire::actingAs($manager)->test(InstanceShow::class, ['instance' => $pending])->html())
        ->toContain('wire:click="markProvisioning"')
        ->not->toContain('wire:click="syncStatus"');

    $failed = r8Provisioning(['number' => 'SVC-R8-FAIL', 'status' => ServiceInstanceStatus::Failed, 'failure_message' => 'Provider timed out.']);
    $failedHtml = Livewire::actingAs($manager)->test(InstanceShow::class, ['instance' => $failed])->html();
    expect($failedHtml)->toContain('wire:click="markManualReview"')
        ->toContain('Provider timed out.')
        ->toContain('ag-badge--danger');
});

it('mentions the external reference once for managers and keeps it visible for view-only staff', function (): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the service detail tracking card');
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $instance = r8Provisioning();
    $label = e(__('provisioning::admin.external_ref'));

    $managerHtml = Livewire::actingAs($this->createStaff())->test(InstanceShow::class, ['instance' => $instance])->html();
    expect(substr_count($managerHtml, '>'.$label.'<'))->toBe(1)
        ->and($managerHtml)->toContain('for="external_ref"')
        ->toContain('class="ag-card__footer c-provisioning__footer"')
        ->toContain('wire:submit="saveTracking"');

    $viewerHtml = Livewire::actingAs($this->createStaff(permissions: ['provisioning.view']))->test(InstanceShow::class, ['instance' => $instance])->html();
    expect($viewerHtml)->toContain('r8-external-ref')
        ->toContain('ag-badge--success')
        ->not->toContain('wire:submit="saveTracking"')
        ->not->toContain('wire:click="syncStatus"')
        ->not->toContain('wire:click="suspend"')
        ->not->toContain('wire:click="terminate"');
});

/* PROV-05: server form with switches on their own row and a consistent footer. */

it('keeps switches out of the input grid and uses two button styles in the server footer', function (): void {
    skipWhenModuleOlderThan('provisioning', R8_MODULE_VERSIONS['provisioning'], 'the grouped server form switches');
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $definitions = [
        new ExtensionSettingDefinition('panel_url', 'Panel URL', type: 'text'),
        new ExtensionSettingDefinition('timeout', 'Request timeout', type: 'text', default: '15'),
        new ExtensionSettingDefinition('verify_tls', 'Verify TLS', type: 'boolean', default: true),
    ];

    $html = view('provisioning::admin.servers', [
        'servers' => collect(),
        'providers' => ['demo' => 'Demo'],
        'settingDefinitions' => $definitions,
        'editingId' => null,
        'showForm' => true,
        'errors' => new ViewErrorBag,
    ])->render();

    // Inputs come first; the switches live in their own group after them.
    expect($html)->toContain('c-provisioning-servers__switches');
    $switches = strpos($html, 'c-provisioning-servers__switches');
    expect(strpos($html, 'for="server-setting-timeout"'))->toBeLessThan($switches)
        ->and(strpos($html, 'server-setting-verify_tls'))->toBeGreaterThan($switches)
        ->and(strpos($html, 'id="server-active"'))->toBeGreaterThan($switches);

    preg_match('/<footer class="ag-card__footer c-provisioning-servers__footer">(.*?)<\/footer>/s', $html, $footer);
    expect($footer[1] ?? '')->toContain('ag-btn ag-btn--primary')
        ->toContain('wire:click="testConnection"')
        ->toContain('wire:click="cancel"')
        ->not->toContain('ag-btn--ghost');
});

/* DOWN-01, DDEL-01: page titles follow the navigation names. */

it('names the downloads and digital delivery pages like their navigation entries', function (string $locale): void {
    skipWhenModuleOlderThan('downloads', R8_MODULE_VERSIONS['downloads'], 'the page title named like its navigation entry');
    skipWhenModuleOlderThan('digital-delivery', R8_MODULE_VERSIONS['digital-delivery'], 'the page title named like its navigation entry');
    app()->setLocale($locale);
    installAndEnableModules(['downloads', 'digital-delivery']);
    app(SyncRegisteredPermissions::class)(force: true);
    $manager = $this->createStaff();

    expect(r8Heading(Livewire::actingAs($manager)->test(AssetsIndex::class)->html()))->toBe(__('admin.nav.digital'))
        ->and(r8Heading(Livewire::actingAs($manager)->test(SecretsIndex::class)->html()))->toBe(__('admin.nav.digital_delivery'));
})->with(['en', 'nl']);

it('gives the pools list the same section header with a description as recent deliveries', function (string $locale): void {
    skipWhenModuleOlderThan('digital-delivery', R8_MODULE_VERSIONS['digital-delivery'], 'the described pools section header');
    app()->setLocale($locale);
    installAndEnableModule('digital-delivery');
    app(SyncRegisteredPermissions::class)(force: true);

    expect(__('digital-delivery::admin.pools_hint'))->not->toBe('digital-delivery::admin.pools_hint');

    $html = Livewire::actingAs($this->createStaff())->test(SecretsIndex::class)->html();
    preg_match('/<section class="ag-list-section" aria-labelledby="digital-secret-pools-heading">(.*?)<\/header>/s', $html, $header);

    expect($header[1] ?? '')->toContain('class="ag-list-section__description"')
        ->toContain(e(__('digital-delivery::admin.pools_hint')))
        ->and($html)->not->toContain('digital-pools-search');
})->with(['en', 'nl']);

/* DOM-01, DOM-02: domain rows. */

it('hides the actions column title and renews with a calendar icon labelled Renew', function (string $locale): void {
    skipWhenModuleOlderThan('domains', R8_MODULE_VERSIONS['domains'], 'the hidden actions heading and calendar renew icon');
    app()->setLocale($locale);
    installAndEnableModules(['domains']);
    app(SyncRegisteredPermissions::class)(force: true);
    $customer = Customer::factory()->create();
    $order = Order::factory()->create(['customer_id' => $customer->id]);
    $product = Product::factory()->active()->create();
    $registration = DomainRegistration::query()->create([
        'number' => 'DOM-R8-001',
        'order_id' => $order->id,
        'product_id' => $product->id,
        'customer_id' => $customer->id,
        'domain_name' => 'r8.example.test',
        'status' => 'active',
    ]);

    $html = Livewire::actingAs($this->createStaff())->test(RegistrationsIndex::class)->html();

    expect($html)->toContain('<th scope="col"><span class="visually-hidden">'.e(__('domains::admin.actions')).'</span></th>')
        ->not->toContain('<th>'.e(__('domains::admin.actions')).'</th>');

    preg_match('/<button[^>]*wire:click="renew\('.$registration->id.'\)".*?<\/button>/s', $html, $button);
    $button = $button[0] ?? '';
    expect($button)->toContain('title="'.e(__('domains::admin.renew')).'"')
        ->toContain('aria-label="'.e(__('domains::admin.renew')).' r8.example.test"')
        ->toContain('wire:confirm=')
        ->toContain('<span class="ag-table__action-label">'.e(__('domains::admin.renew')).'</span>')
        ->toContain(r8IconInner('calendar'))
        ->not->toContain(r8IconInner('refresh-cw'));

    expect(strlen(__('domains::admin.renew')))->toBeLessThan(15);
})->with(['en', 'nl']);

/* X-03: search placeholders are sentence case, not the capitalised list title. */

it('writes search placeholders in sentence case on every list that uses the shared search label', function (string $locale): void {
    app()->setLocale($locale);
    installAndEnableModules(['downloads', 'digital-delivery']);
    app(SyncRegisteredPermissions::class)(force: true);
    $manager = $this->createStaff();
    $customer = Customer::factory()->create();
    ReferralCode::query()->create(['customer_id' => $customer->id, 'code' => 'R8-CODE', 'is_active' => true]);
    WebhookEndpoint::query()->create([
        'name' => 'R8 endpoint', 'url' => 'https://example.com/r8', 'secret' => 'r8-secret', 'events' => ['order.created'], 'active' => true,
    ]);

    $pages = [
        Livewire::actingAs($manager)->test(AdminWebhooks::class)->set('endpointSearch', 'zz')->set('deliverySearch', 'zz')->html(),
        Livewire::actingAs($manager)->test(AdminReferrals::class)->set('codeSearch', 'zz')->set('attributionSearch', 'zz')->html(),
    ];
    // Webhooks (2) and Referrals (2) are Core; Downloads (1) and Digital delivery (1) follow once their Module ships X-03.
    $expected = 4;
    foreach (['downloads' => AssetsIndex::class, 'digital-delivery' => SecretsIndex::class] as $module => $component) {
        if (r8ModuleHasAdminViews($module)) {
            $pages[] = Livewire::actingAs($manager)->test($component)->html();
            $expected++;
        }
    }

    $placeholders = [];
    foreach ($pages as $html) {
        preg_match_all('/<input[^>]*type="search"[^>]*placeholder="([^"]+)"/', $html, $matches);
        $placeholders = array_merge($placeholders, $matches[1]);
    }

    expect($placeholders)->toHaveCount($expected);

    foreach ($placeholders as $placeholder) {
        $placeholder = html_entity_decode($placeholder);
        $list = $locale === 'en'
            ? preg_replace('/^Search /', '', $placeholder)
            : preg_replace('/ doorzoeken$/', '', $placeholder);
        // First word keeps its capital in Dutch, the list name itself must not shout.
        $rest = $locale === 'en' ? $list : mb_substr($list, 1);
        expect($rest)->toBe(mb_strtolower($rest), "placeholder \"{$placeholder}\" capitalises the list name");
    }

    $endpoints = __('admin.webhooks.endpoints');
    expect(html_entity_decode($placeholders[0]))->toBe($locale === 'en'
        ? 'Search '.mb_strtolower($endpoints)
        : mb_strtoupper(mb_substr($endpoints, 0, 1)).mb_strtolower(mb_substr($endpoints, 1)).' doorzoeken');
})->with(['en', 'nl']);
