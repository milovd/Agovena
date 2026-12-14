<?php

declare(strict_types=1);

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Exports\ExportDatasetRegistry;
use App\Agovena\Maintenance\MaintenanceMode;
use App\Livewire\Admin\Audit\Index as AuditIndex;
use App\Livewire\Admin\Exports\Index as ExportsIndex;
use App\Livewire\Admin\System\Maintenance as AdminMaintenance;
use App\Livewire\Admin\System\Updates;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * Layout contracts for the Admin System pages: compact cards with footers, shared list
 * toolbars and centered empty boxes, and no redundant explanation blocks.
 */

test('exports show the selected dataset columns as compact chips inside the export card', function (): void {
    $owner = $this->createStaff();
    $columns = app(ExportDatasetRegistry::class)->find('orders')?->columns() ?? [];
    expect($columns)->not->toBeEmpty();

    $html = Livewire::actingAs($owner)->test(ExportsIndex::class)->set('entity', 'orders')->html();

    expect($html)->toContain('class="c-exports__columns"')
        ->not->toContain('data-export-columns-heading')
        ->not->toContain(implode(', ', $columns))
        ->toMatch('/<footer class="ag-card__footer">\s*<button type="submit" class="ag-btn ag-btn--primary"/');

    foreach ($columns as $column) {
        expect($html)->toContain('<li class="c-exports__column">'.e($column).'</li>');
    }
});

test('maintenance mode is one compact card with a footer action and a short recovery hint', function (): void {
    $owner = $this->createStaff();

    $off = Livewire::actingAs($owner)->test(AdminMaintenance::class)->html();

    expect($off)->not->toContain('maintenance-reachable-heading')
        ->not->toContain('class="ag-dl"')
        ->toContain('class="ag-card__footer"')
        ->toMatch('/<form wire:submit="enable"\s+wire:confirm="'.preg_quote(e(__('admin.maintenance.turn_on_confirm')), '/').'"/')
        ->toContain('php artisan agovena:maintenance off')
        ->toContain(e(__('admin.maintenance.status_off')));

    app(MaintenanceMode::class)->enable(null, null);

    $on = Livewire::actingAs($owner)->test(AdminMaintenance::class)->html();

    expect($on)->toContain(e(__('admin.maintenance.status_on')))
        ->toContain(e(__('admin.maintenance.turn_off')))
        ->toContain(e(__('admin.maintenance.save')))
        // Saving the message of a closed shop must not ask "close the storefront now?" again.
        ->not->toContain('wire:confirm=');
});

test('the audit log uses the shared list toolbar, a header export action and direct view icons', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    $entry = app(AuditLogger::class)->log('payment.captured', null, ['provider_reference' => 'txn_1']);

    $html = Livewire::test(AuditIndex::class)->html();

    expect($html)->toContain('ag-toolbar ag-toolbar--filters')
        ->toMatch('/<div class="admin-page__actions">\s*<a class="ag-btn ag-btn--secondary" href="[^"]*audit\/export/')
        ->not->toContain('audit-log__eyebrow')
        ->not->toContain('audit-log__details')
        ->toContain('class="ag-icon-btn" href="'.route('admin.audit.show', $entry).'"')
        ->toContain('aria-label="'.e(__('admin.audit.details')).': payment.captured"')
        ->not->toContain('wire:click="resetFilters"');
});

test('the audit log separates no data from no matches and offers a working clear filter', function (): void {
    $owner = $this->createStaff();
    $this->actingAs($owner);
    app(AuditLogger::class)->log('payment.captured', null, []);

    $filtered = Livewire::test(AuditIndex::class)->set('search', 'no-such-action-anywhere');
    $html = $filtered->html();

    expect($html)->toContain('<div class="ag-empty" role="status">')
        ->toContain('<p class="ag-empty__title">'.e(__('admin.audit.empty_filtered')).'</p>')
        ->toMatch('/<p class="ag-empty__actions"><button type="button" class="ag-btn ag-btn--secondary" wire:click="resetFilters">/');

    $filtered->call('resetFilters')
        ->assertSet('search', '')
        ->assertSee('payment.captured');
});

test('updates show database and package state as rows and style provider links as icon buttons', function (): void {
    installAndEnableExtension('mollie');

    $html = Livewire::actingAs($this->createStaff())->test(Updates::class)->html();

    expect($html)->toContain('aria-labelledby="operations-status-heading"')
        ->not->toContain('operations-packages-heading')
        ->toContain(e(__('admin.updates.database')))
        ->toContain(e(__('admin.updates.current_title')))
        ->not->toContain('<div class="ag-empty" role="status">')
        ->toContain('class="ag-icon-btn" href="'.route('admin.extensions.index').'"');
});

test('backups keep the schedule action in a card footer and give every card an icon tile', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.backups'))->assertOk()->getContent();

    expect($html)->toMatch('/<footer class="ag-card__footer">\s*<button type="submit" class="ag-btn ag-btn--primary"/')
        ->toMatch('/<header class="ag-card__header">\s*<span[^>]*ag-icon-tile[^>]*>.*?<\/span>\s*<h2 id="backup-storage-heading"/s');
});

test('cron statistics do not repeat the missing heartbeat and group today counts under one heading', function (): void {
    $this->actingAs($this->createStaff())
        ->get(route('admin.cron-statistics'))
        ->assertOk()
        ->assertSee(__('admin.cron_statistics.today_heading'))
        ->assertDontSee(__('admin.updates.scheduler_last', ['time' => __('admin.updates.scheduler_never')]));
});

test('new system page translation keys exist in both locales', function (string $key): void {
    foreach (['en', 'nl'] as $locale) {
        expect(trans($key, [], $locale))->not->toBe($key);
    }
})->with([
    'admin.audit.empty_filtered',
    'admin.updates.database',
    'admin.updates.scheduler_last',
    'admin.cron_statistics.today_heading',
    'admin.maintenance.status_since',
]);
