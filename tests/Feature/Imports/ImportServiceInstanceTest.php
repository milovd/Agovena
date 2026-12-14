<?php

declare(strict_types=1);

use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Agovena\Imports\ImportAdapterRegistry;
use App\Agovena\Imports\ImportExecutor;
use App\Agovena\Imports\ImportRollback;
use App\Agovena\Imports\ImportTargets;
use App\Agovena\Modules\Compatibility\LegacyModuleContributions;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\ImportRun;

/*
 * Service instance imports and their rollback, end to end through the import framework.
 * Every case runs twice: through the import target the installed Provisioning Module
 * registers (Core's fallback when the Module predates the registry), and through Core's
 * fallback alone, so both sides keep the same rules.
 */

dataset('service import targets', [
    'installed Provisioning' => [false],
    'legacy fallback' => [true],
]);

/** Call after the Modules are installed: replaces what they registered with Core's fallback alone. */
function useServiceImportTarget(bool $legacyFallback): void
{
    if (! $legacyFallback) {
        return;
    }

    $targets = new ImportTargets;
    LegacyModuleContributions::registerImportTargets($targets);
    app()->instance(ImportTargets::class, $targets);
}

/** @param list<string> $headers @param list<list<string|int>> $rows */
function serviceImportCsv(array $headers, array $rows): string
{
    $handle = fopen('php://temp', 'w+');
    fputcsv($handle, $headers);
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    rewind($handle);
    $contents = stream_get_contents($handle);
    fclose($handle);

    $path = tempnam(sys_get_temp_dir(), 'agovena-import-service-instance-');
    file_put_contents($path, $contents ?: '');

    return $path;
}

/** @param list<string> $headers @param list<list<string|int>> $rows */
function runServiceImport(string $entity, array $headers, array $rows): ImportRun
{
    $path = serviceImportCsv($headers, $rows);
    try {
        return app(ImportExecutor::class)->run($path, app(ImportAdapterRegistry::class)->for('csv', $entity), 'csv');
    } finally {
        unlink($path);
    }
}

function importServiceCustomerAndProduct(string $suffix): void
{
    runServiceImport('customer', ['external_id', 'email', 'name'], [["C-{$suffix}", strtolower("svc-{$suffix}@example.test"), "Service {$suffix}"]]);
    runServiceImport('product', ['external_id', 'name', 'price_amount'], [["P-{$suffix}", "Service product {$suffix}", 2500]]);
}

it('imports a service linked to the matching imported subscription and redacts secrets in its metadata', function (bool $legacyFallback): void {
    installAndEnableModules(['subscriptions', 'provisioning']);
    useServiceImportTarget($legacyFallback);
    importServiceCustomerAndProduct('LINK');
    runServiceImport(
        'subscription',
        ['external_id', 'customer_external_id', 'product_external_id', 'number', 'status', 'interval', 'interval_count', 'price_amount', 'currency', 'quantity'],
        [['SUB-LINK', 'C-LINK', 'P-LINK', 'SUB-LINK-1', 'active', 'month', 1, 2500, 'EUR', 1]],
    );

    $run = runServiceImport(
        'service_instance',
        ['external_id', 'customer_external_id', 'product_external_id', 'subscription_external_id', 'number', 'status', 'provider_key', 'external_ref', 'meta_json'],
        [['S-LINK', 'C-LINK', 'P-LINK', 'SUB-LINK', 'SVC-LINK', 'active', 'manual', 'remote-42', '{"plan":"basic","password":"hunter2"}']],
    );

    $service = ServiceInstance::query()->where('number', 'SVC-LINK')->firstOrFail();
    $row = $run->rows()->where('external_id', 'csv:S-LINK')->firstOrFail();

    expect($run->errors)->toBe(0)
        ->and($row->status)->toBe('imported')
        ->and($row->imported_model_type)->toBe(ServiceInstance::class)
        ->and((int) $row->imported_model_id)->toBe((int) $service->getKey())
        ->and((int) $service->subscription_id)->toBe((int) Subscription::query()->where('number', 'SUB-LINK-1')->value('id'))
        ->and($service->customer_email)->toBe('svc-link@example.test')
        ->and($service->status->value)->toBe('active')
        ->and($service->provider_key)->toBe('manual')
        ->and($service->external_ref)->toBe('remote-42')
        ->and($service->meta)->toBe(['plan' => 'basic', 'password' => '[REDACTED]']);
})->with('service import targets');

it('numbers a service from its source identifier when the source has no number', function (bool $legacyFallback): void {
    installAndEnableModules(['provisioning']);
    useServiceImportTarget($legacyFallback);
    importServiceCustomerAndProduct('NUM');

    $run = runServiceImport('service_instance', ['external_id', 'customer_external_id', 'product_external_id'], [['S-NUM', 'C-NUM', 'P-NUM']]);

    $expected = 'IMP-SVC-'.strtoupper(substr(hash('sha256', 'csv:S-NUM'), 0, 16));
    expect($run->errors)->toBe(0)
        ->and(ServiceInstance::query()->where('number', $expected)->value('status')?->value)->toBe('pending');
})->with('service import targets');

it('rejects a service with an unknown status, a taken number or no customer', function (bool $legacyFallback): void {
    installAndEnableModules(['provisioning']);
    useServiceImportTarget($legacyFallback);
    importServiceCustomerAndProduct('BAD');
    runServiceImport('service_instance', ['external_id', 'customer_external_id', 'number'], [['S-FIRST', 'C-BAD', 'SVC-TAKEN']]);

    $run = runServiceImport(
        'service_instance',
        ['external_id', 'customer_external_id', 'number', 'status'],
        [
            ['S-STATUS', 'C-BAD', 'SVC-STATUS', 'running'],
            ['S-TAKEN', 'C-BAD', 'SVC-TAKEN', 'pending'],
            ['S-NOBODY', '', 'SVC-NOBODY', 'pending'],
        ],
    );

    expect($run->errors)->toBe(3)
        ->and($run->rows()->where('status', 'failed')->pluck('error')->all())->toBe([
            'Service instance status is invalid.',
            'Imported service instance number already exists.',
            'Imported customer mapping is required.',
        ])
        ->and(ServiceInstance::query()->whereIn('number', ['SVC-STATUS', 'SVC-NOBODY'])->exists())->toBeFalse()
        ->and(ServiceInstance::query()->where('number', 'SVC-TAKEN')->count())->toBe(1);
})->with('service import targets');

it('rolls back a pending imported service that has no lifecycle history', function (bool $legacyFallback): void {
    installAndEnableModules(['provisioning']);
    useServiceImportTarget($legacyFallback);
    importServiceCustomerAndProduct('UNDO');
    $run = runServiceImport('service_instance', ['external_id', 'customer_external_id', 'product_external_id', 'number', 'status'], [['S-UNDO', 'C-UNDO', 'P-UNDO', 'SVC-UNDO', 'pending']]);

    $rolledBack = app(ImportRollback::class)->handle($run);

    expect($rolledBack->status)->toBe('rolled_back')
        ->and($rolledBack->rows()->where('external_id', 'csv:S-UNDO')->value('status'))->toBe('rolled_back')
        ->and(ServiceInstance::query()->where('number', 'SVC-UNDO')->exists())->toBeFalse();
})->with('service import targets');

it('keeps an imported service that already points at a remote resource', function (bool $legacyFallback): void {
    installAndEnableModules(['provisioning']);
    useServiceImportTarget($legacyFallback);
    importServiceCustomerAndProduct('KEEP');
    $run = runServiceImport('service_instance', ['external_id', 'customer_external_id', 'number', 'status', 'external_ref'], [['S-KEEP', 'C-KEEP', 'SVC-KEEP', 'pending', 'remote-7']]);

    expect(fn () => app(ImportRollback::class)->handle($run))
        ->toThrow(RuntimeException::class, 'Imported service instance has dependencies or lifecycle history and cannot be rolled back safely.');

    expect(ServiceInstance::query()->where('number', 'SVC-KEEP')->exists())->toBeTrue()
        ->and($run->fresh()?->status)->toBe('completed');
})->with('service import targets');
