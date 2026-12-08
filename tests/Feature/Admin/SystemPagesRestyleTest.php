<?php

declare(strict_types=1);

use App\Agovena\Operations\CronStatisticsRecorder;
use App\Agovena\Operations\SchedulerHealth;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Admin\System\Updates;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/*
 * R5: the System pages follow the approved card, field and badge patterns.
 */

function sectionHtml(string $html, string $labelledBy): string
{
    preg_match('/<section[^>]*aria-labelledby="'.preg_quote($labelledBy, '/').'".*?<\/section>/s', $html, $match);
    expect($match)->not->toBeEmpty();

    return $match[0];
}

beforeEach(function (): void {
    Cache::forget(SchedulerHealth::HEARTBEAT_KEY);
    Cache::forget(CronStatisticsRecorder::GLOBAL_LAST_RUN_KEY);
    foreach (CronStatisticsRecorder::TASKS as $task) {
        Cache::forget("agovena:cron:last-run:{$task}");
    }
});

test('the backup schedule uses plain fields with the cron status badge in the card header and a primary save', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.backups'))->assertOk()->getContent();
    $schedule = sectionHtml($html, 'backup-schedule-heading');

    expect($schedule)->not->toContain('ag-backup-schedule__interval')
        ->not->toContain('ag-backup-schedule__status')
        ->toMatch('/<header class="ag-card__header">.*?<span class="[^"]*ag-badge ag-badge--warning ag-card__action ag-backup-schedule__badge">\s*'.preg_quote(e(__('admin.backups.cron_attention')), '/').'\s*<\/span>\s*(?:<!--.*?-->\s*)*<\/header>/s')
        ->toMatch('/<div class="ag-field">\s*<label class="ag-field__label" for="backup-interval">/')
        ->toMatch('/<footer class="ag-card__footer">\s*<button type="submit" class="ag-btn ag-btn--primary"/')
        ->toContain(e(__('admin.backups.cron_not_seen')));
});

test('the backup protection fact is a neutral row without a coloured frame', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.backups'))->assertOk()->getContent();
    $storage = sectionHtml($html, 'backup-storage-heading');

    expect($storage)->not->toContain('ag-backup-storage__item')
        ->not->toContain('--protected')
        ->toContain(e(__('admin.backups.encryption_label')))
        ->toContain('ag-badge ag-badge--success')
        ->toContain(e(__('admin.backups.encrypted')));

    $css = file_get_contents(resource_path('css/admin/screens/_backups.css'));
    expect($css)->not->toContain('surface-muted')
        ->not->toContain('--protected');
});

test('cron statistics wait for the first scheduler run instead of showing a meaningless next run', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.cron-statistics'))->assertOk()->getContent();

    expect($html)->toContain(e(__('admin.cron_statistics.next_waiting')))
        ->not->toContain('seconds from now')
        ->not->toContain('second from now');
});

test('cron statistics show the next run once the scheduler has reported', function (): void {
    app(Schedule::class)->command('agovena:prune-logs')->everyMinute();
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addHours(2));

    $html = $this->actingAs($this->createStaff())->get(route('admin.cron-statistics'))->assertOk()->getContent();

    expect($html)->not->toContain(e(__('admin.cron_statistics.next_waiting')))
        ->toContain('from now');
});

test('a scheduler that never ran is neutral, while a stale heartbeat stays an alarm', function (): void {
    app(SettingsRepository::class)->set('store', 'unpaid_order_cancel_after_days', 3);
    $owner = $this->createStaff();

    $never = $this->actingAs($owner)->get(route('admin.cron-statistics'))->assertOk()->getContent();
    expect($never)->toContain(e(__('admin.cron_statistics.never')))
        ->not->toContain('ag-metric__value--danger');

    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->subHour()->toIso8601String(), now()->addHours(2));
    $stale = $this->actingAs($owner)->get(route('admin.cron-statistics'))->assertOk()->getContent();
    expect($stale)->toContain('ag-metric__value--danger');
});

test('cron activity and today carry an icon tile and an empty chart explains itself', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.cron-statistics'))->assertOk()->getContent();

    expect($html)->toMatch('/<span[^>]*ag-icon-tile[^>]*>.*?<\/span>\s*<div>\s*<h2 id="cron-chart-title"/s')
        ->toMatch('/<span[^>]*ag-icon-tile[^>]*>.*?<\/span>\s*<div class="ag-list-section__text">\s*<h2 id="cron-today-heading"/s')
        ->toContain(e(__('admin.cron_statistics.chart_empty')));

    app(CronStatisticsRecorder::class)->recordRun('prune-logs', ['logs_pruned' => 4]);

    $withData = $this->actingAs($this->createStaff())->get(route('admin.cron-statistics'))->assertOk()->getContent();
    expect($withData)->not->toContain(e(__('admin.cron_statistics.chart_empty')));
});

test('the updates lede names no console command', function (string $locale): void {
    $lede = __('admin.updates.lede', [], $locale);

    expect($lede)->not->toContain('php artisan')->not->toContain('agovena:');
})->with(['en', 'nl']);

test('updates keep package state and the last check on separate lines', function (): void {
    $html = Livewire::actingAs($this->createStaff())->test(Updates::class)->html();

    expect($html)->toContain('<span class="ag-muted">'.e(__('admin.updates.packages_current')).'</span>')
        ->toMatch('/<span class="ag-muted c-updates__checked">\s*'.preg_quote(e(__('admin.packages.updates.never_checked')), '/').'\s*<\/span>/');
});

test('updates link unconfigured providers with a labelled icon button for staff who can manage extensions', function (): void {
    installAndEnableExtension('mollie');

    $html = Livewire::actingAs($this->createStaff())->test(Updates::class)->html();

    expect($html)->toContain(e(__('admin.provider_status.not_configured')))
        ->toMatch('/<a class="ag-icon-btn" href="'.preg_quote(route('admin.extensions.index'), '/').'" title="'.preg_quote(e(__('admin.provider_status.open_extension_settings')), '/').'" aria-label="'.preg_quote(e(__('admin.provider_status.open_extension_settings')), '/').'">/')
        ->not->toContain('ag-btn ag-btn--ghost ag-btn--sm');
});

test('updates hide the extension settings link from view-only staff but keep the provider status', function (): void {
    installAndEnableExtension('mollie');
    $viewer = $this->createStaff([], ['settings.view', 'extensions.view', 'dashboard.view']);

    $html = Livewire::actingAs($viewer)->test(Updates::class)->html();

    expect($html)->toContain(e(__('admin.provider_status.not_configured')))
        ->toContain(e(__('admin.provider_status.missing', ['fields' => __('mollie::messages.settings.api_key')])))
        ->not->toContain(e(__('admin.provider_status.open_extension_settings')))
        ->not->toContain('href="'.route('admin.extensions.index').'" title');
});

test('the maintenance recovery command is a quiet muted note in plain language', function (): void {
    $html = $this->actingAs($this->createStaff())->get(route('admin.maintenance'))->assertOk()->getContent();

    expect($html)->toContain('<p class="ag-muted c-maintenance__recovery">')
        ->not->toContain('ag-field__help c-maintenance__recovery')
        ->toContain('php artisan agovena:maintenance off')
        ->toContain(e(__('admin.maintenance.recovery_text')))
        ->toContain('ag-btn ag-btn--danger');
});

test('new R5 translation keys exist in both locales', function (string $key): void {
    foreach (['en', 'nl'] as $locale) {
        expect(trans($key, [], $locale))->not->toBe($key);
    }
})->with([
    'admin.cron_statistics.next_waiting',
    'admin.cron_statistics.chart_empty',
    'admin.backups.cron_hint',
]);
