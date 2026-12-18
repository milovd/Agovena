<?php

declare(strict_types=1);

use App\Agovena\Backups\DatabaseClients;
use App\Agovena\Installation\InstallationRequirements;
use App\Agovena\Operations\SchedulerHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('doctor warns about failed jobs without failing required checks', function () {
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'simulated failure',
        'failed_at' => now(),
    ]);

    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__('installer.checks.failed_jobs'))
        ->assertSuccessful();
});

test('doctor fails in production when the private disk would be publicly served', function () {
    $previous = [
        'app.env' => config('app.env'),
        'app.debug' => config('app.debug'),
        'app.url' => config('app.url'),
        'filesystems.disks.local.serve' => config('filesystems.disks.local.serve'),
    ];

    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://shop.example.test',
        'filesystems.disks.local.serve' => true,
    ]);

    try {
        $this->artisan('agovena:doctor')->assertFailed();
    } finally {
        config($previous);
    }
});

test('scheduler is required for the Core recurring capability', function () {
    expect(app(SchedulerHealth::class)->isRequired())->toBeTrue()
        ->and(app(SchedulerHealth::class)->isStale())->toBeTrue();
});

test('doctor fails when a required scheduler is stale', function () {
    installAndEnableModule('provisioning');
    Cache::forget(SchedulerHealth::HEARTBEAT_KEY);

    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__('installer.checks.scheduler'))
        ->assertFailed();
});

test('doctor warns when the queue outbox fallback disk is not declared shared', function () {
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));
    $previous = ['app.env' => config('app.env'), 'queue.outbox_fallback_shared' => config('queue.outbox_fallback_shared')];
    config(['app.env' => 'local', 'queue.outbox_fallback_shared' => false]);

    try {
        $this->artisan('agovena:doctor')
            ->expectsOutputToContain(__('installer.checks.queue_outbox_fallback').' - QUEUE_OUTBOX_FALLBACK_SHARED is not enabled')
            ->assertSuccessful();
    } finally {
        config($previous);
    }
});

test('doctor passes the queue outbox fallback check once the fallback disk is declared shared', function () {
    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));
    $previous = ['app.env' => config('app.env'), 'queue.outbox_fallback_shared' => config('queue.outbox_fallback_shared')];
    config(['app.env' => 'local', 'queue.outbox_fallback_shared' => true, 'queue.outbox_fallback_disk' => 'local']);

    try {
        $this->artisan('agovena:doctor')
            ->expectsOutputToContain(__('installer.checks.queue_outbox_fallback').' - shared disk: local')
            ->assertSuccessful();
    } finally {
        config($previous);
    }
});

test('doctor requires the PHP extensions that Core code calls directly', function (string $check) {
    $requirement = collect(app(InstallationRequirements::class)->checks())->firstWhere('id', $check);

    expect($requirement)->not->toBeNull()
        ->and($requirement->required)->toBeTrue()
        ->and($requirement->passed)->toBeTrue()
        ->and(__($requirement->label))->not->toBe($requirement->label);

    Cache::put(SchedulerHealth::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(5));
    $this->artisan('agovena:doctor')
        ->expectsOutputToContain(__($requirement->label))
        ->assertSuccessful();
})->with(['ext_intl', 'ext_zip', 'ext_bcmath', 'ext_xmlwriter']);

test('doctor warns when the MariaDB or MySQL backup clients are missing', function () {
    config()->set('database.connections.backup_client_probe', ['driver' => 'mariadb', 'database' => 'probe']);
    config()->set('agovena.backups.mysql_dump_binary', 'agovena-missing-dump-client');
    config()->set('agovena.backups.mysql_restore_binary', 'php');
    $clients = app(DatabaseClients::class);

    $check = $clients->check('backup_client_probe');
    expect($check)->not->toBeNull()
        ->and($check?->id)->toBe('backup_clients')
        ->and($check?->passed)->toBeFalse()
        ->and($check?->required)->toBeFalse()
        ->and($check?->detail)->toBe('agovena-missing-dump-client: missing, php: found')
        ->and($clients->check('sqlite'))->toBeNull();

    config()->set('agovena.backups.mysql_dump_binary', 'php');
    expect($clients->check('backup_client_probe')?->passed)->toBeTrue();
});
