<?php

declare(strict_types=1);

use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\InstanceShow;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\InstancesIndex;
use Agovena\Modules\Provisioning\Http\Livewire\Admin\Servers;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Extensions\ExtensionSettingDefinition;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Models\ProvisioningServer;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

it('offers and applies the localized manual review status filter', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $viewer = $this->createStaff(permissions: ['provisioning.view']);

    ServiceInstance::query()->create([
        'number' => 'SVC-FILTER-REVIEW',
        'status' => ServiceInstanceStatus::ManualReview,
        'provider_key' => 'manual',
        'customer_email' => 'review@example.test',
    ]);
    ServiceInstance::query()->create([
        'number' => 'SVC-FILTER-ACTIVE',
        'status' => ServiceInstanceStatus::Active,
        'provider_key' => 'manual',
        'customer_email' => 'active@example.test',
    ]);

    $originalLocale = app()->getLocale();
    try {
        foreach (['en', 'nl'] as $locale) {
            app()->setLocale($locale);
            $label = __('provisioning::status.manual_review');
            expect($label)->not->toBe('provisioning::status.manual_review');
            Livewire::actingAs($viewer)
                ->test(InstancesIndex::class)
                ->assertSee('<option value="manual_review">'.$label.'</option>', false)
                ->assertSee('SVC-FILTER-REVIEW')
                ->assertSee('SVC-FILTER-ACTIVE')
                ->set('status', ServiceInstanceStatus::ManualReview->value)
                ->assertSee('SVC-FILTER-REVIEW')
                ->assertDontSee('SVC-FILTER-ACTIVE');
        }
    } finally {
        app()->setLocale($originalLocale);
    }
});

it('registers responsive table cards for optional Admin lists', function (): void {
    $css = file_get_contents(resource_path('css/admin/components/_table.css'));
    expect($css)->toContain('@media (max-width: 720px)')
        ->toContain('.ag-table--mobile-cards tbody td::before');
});

it('keeps status and the detail action visible in labelled service rows for view-only staff', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $viewer = $this->createStaff(permissions: ['provisioning.view']);
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-MOBILE-001',
        'status' => ServiceInstanceStatus::Active,
        'provider_key' => 'manual',
        'external_ref' => 'provider-mobile-1',
        'customer_email' => 'service@example.test',
    ]);

    Livewire::actingAs($viewer)
        ->test(InstancesIndex::class)
        ->assertSee('ag-table--mobile-cards', false)
        ->assertSee('data-label="'.__('provisioning::admin.status').'"', false)
        ->assertSee('ag-badge--success', false)
        ->assertSee('data-label="'.__('provisioning::admin.external_ref').'"', false)
        ->assertSee('provider-mobile-1')
        ->assertSee('href="'.route('admin.provisioning.show', $instance).'"', false)
        ->assertSee('class="ag-table__action-label"', false)
        ->assertSee('aria-label="'.__('provisioning::admin.details').' '.$instance->number.'"', false)
        ->assertDontSee(__('provisioning::admin.servers_title'));
});

it('shows explicit edit icons for configured servers and retains the add and connection actions', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $server = ProvisioningServer::query()->create([
        'name' => 'Primary server', 'provider_key' => 'manual', 'settings' => [], 'is_active' => true,
    ]);

    $page = Livewire::actingAs($this->createStaff())->test(Servers::class);
    $html = $page->html();
    expect($html)->toContain('wire:click="create"')
        ->toContain('wire:click="edit('.$server->id.')"')
        ->toContain('class="ag-icon-btn"')
        ->toContain('aria-label="'.__('common.edit').' Primary server"');

    $page->call('edit', $server->id)->assertSet('editingId', $server->id)
        ->assertSee('wire:click="testConnection"', false)
        ->assertSee('wire:submit="save"', false);
});

it('lists configured servers in a full-width table and keeps the server form closed until requested', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $server = ProvisioningServer::query()->create([
        'name' => 'Primary server', 'provider_key' => 'manual', 'settings' => [], 'is_active' => false,
    ]);

    $page = Livewire::actingAs($this->createStaff())->test(Servers::class)
        ->assertSee('class="admin-page ag-list-page c-provisioning-servers"', false)
        ->assertSee('class="ag-table ag-table--mobile-cards c-provisioning-servers__table"', false)
        ->assertSee('<span class="ag-table__name">Primary server</span>', false)
        ->assertSee('data-label="'.__('provisioning::admin.server_provider').'"', false)
        ->assertSee('ag-badge--muted', false)
        ->assertSee('aria-expanded="false"', false)
        ->assertDontSee('wire:submit="save"', false)
        ->assertDontSee('ag-grid ag-grid--2', false)
        ->assertDontSee('ag-list__row', false);

    $page->call('create')
        ->assertSet('showForm', true)
        ->assertSee('aria-expanded="true"', false)
        ->assertSee('class="ag-card ag-form c-provisioning-servers__form"', false)
        ->assertSee('class="ag-card__footer c-provisioning-servers__footer"', false)
        ->assertSee('wire:click="cancel"', false);

    $page->call('cancel')->assertSet('showForm', false)->assertSet('editingId', null)
        ->assertDontSee('wire:submit="save"', false);

    $page->call('edit', $server->id)->assertSet('showForm', true)
        ->assertSee(__('provisioning::admin.edit_server'));
});

it('labels boolean server settings once through their switch', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $definition = new ExtensionSettingDefinition('verify_tls', 'Verify TLS', type: 'boolean', default: true);

    $html = view('provisioning::admin.servers', [
        'servers' => collect(),
        'providers' => ['demo' => 'Demo'],
        'settingDefinitions' => [$definition],
        'editingId' => null,
        'showForm' => true,
        'errors' => new ViewErrorBag,
    ])->render();

    expect(substr_count($html, '>Verify TLS<'))->toBe(1)
        ->and($html)->toContain('class="ag-switch__label">Verify TLS</span>')
        ->not->toContain('<label class="ag-field__label" for="server-setting-verify_tls">');
});

it('shows a centered filtered empty state with a clear filter action on the services list', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);

    Livewire::actingAs($this->createStaff(permissions: ['provisioning.view']))
        ->test(InstancesIndex::class)
        ->set('status', 'failed')
        ->assertSee('class="ag-empty" role="status"', false)
        ->assertSee(__('common.no_matching_filter'))
        ->assertSee('class="ag-empty__actions"', false)
        ->assertSee(__('common.clear_filter'));
});

it('uses the shared list page toolbar, accessible table headers and empty state', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $viewer = $this->createStaff(permissions: ['provisioning.view']);

    Livewire::actingAs($viewer)
        ->test(InstancesIndex::class)
        ->assertSee('class="admin-page ag-list-page"', false)
        ->assertSee('class="ag-toolbar ag-toolbar--filters"', false)
        ->assertSee('<label class="visually-hidden" for="provisioning-status">'.__('provisioning::admin.filter_status').'</label>', false)
        ->assertSee('id="provisioning-status" class="ag-select" wire:model.live="status"', false)
        ->assertDontSee('style="', false)
        ->assertSee('class="ag-empty" role="status"', false)
        ->assertSee(__('provisioning::admin.empty'));

    ServiceInstance::query()->create([
        'number' => 'SVC-HEADERS-001',
        'status' => ServiceInstanceStatus::Pending,
        'provider_key' => 'manual',
        'customer_email' => 'headers@example.test',
    ]);

    $html = Livewire::actingAs($viewer)->test(InstancesIndex::class)->html();
    expect(substr_count($html, '<th scope="col"'))->toBe(6)
        ->and($html)->toContain('<span class="visually-hidden">'.__('common.actions').'</span>')
        ->toContain('wire:loading.class="is-loading" wire:target="status"')
        ->not->toContain('<th></th>');
});

it('presents a service with header status, fact cards and the tracking save in a card footer', function (): void {
    installAndEnableModule('provisioning');
    app(SyncRegisteredPermissions::class)(force: true);
    $instance = ServiceInstance::query()->create([
        'number' => 'SVC-DETAIL-001',
        'status' => ServiceInstanceStatus::Failed,
        'provider_key' => 'manual',
        'external_ref' => 'detail-ref',
        'customer_email' => 'detail@example.test',
        'failure_message' => 'Provider timed out.',
    ]);
    // Provisioning 1.1.4 shows the facts as metric cards; released Modules before it as a labelled list.
    $facts = moduleIsAtLeast('provisioning', '1.1.4') ? 'class="ag-metrics c-provisioning__metrics"' : 'class="ag-dl c-provisioning__facts"';

    Livewire::actingAs($this->createStaff())
        ->test(InstanceShow::class, ['instance' => $instance])
        ->assertSee('class="ag-back"', false)
        ->assertSee('href="'.route('admin.provisioning.index').'"', false)
        ->assertSee($facts, false)
        ->assertSee('ag-badge--danger', false)
        ->assertSee('Provider timed out.')
        ->assertSee('class="ag-card__footer c-provisioning__footer"', false)
        ->assertSee('wire:submit="saveTracking"', false)
        ->assertSee('wire:click="markManualReview"', false)
        ->assertDontSee('ag-section__body ag-grid', false)
        ->assertDontSee('<p><a href=', false);
});
