<?php

declare(strict_types=1);

use App\Agovena\Catalog\Capabilities\ProductCapabilityDefinition;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Modules\ModuleManager;
use App\Models\AgovenaModule;
use Illuminate\Support\Facades\DB;

function qaModuleRow(string $id, bool $enabled): void
{
    AgovenaModule::query()->create([
        'module_id' => $id,
        'version' => '1.0.0',
        'enabled' => $enabled,
        'installed_at' => now(),
    ]);
}

function moduleStateQueries(Closure $work): int
{
    $count = 0;
    DB::listen(function ($query) use (&$count): void {
        if (preg_match('/sqlite_master|information_schema|"agovena_modules"/', $query->sql) === 1) {
            $count++;
        }
    });

    $work();

    return $count;
}

function qaRegistry(): ProductCapabilityRegistry
{
    $registry = new ProductCapabilityRegistry;
    $registry->register(new ProductCapabilityDefinition('core_cap', 'Core'));
    foreach (['qa-one', 'qa-two', 'qa-three', 'qa-four', 'qa-five'] as $module) {
        $registry->register(new ProductCapabilityDefinition('cap_'.$module, $module, providedByModule: $module));
    }

    return $registry;
}

test('listing available capabilities reads the Module state once however many Modules provide capabilities', function (): void {
    foreach (['qa-one', 'qa-two', 'qa-three', 'qa-four', 'qa-five'] as $module) {
        qaModuleRow($module, true);
    }
    $registry = qaRegistry();

    $queries = moduleStateQueries(fn () => $registry->availableKeys());

    expect($queries)->toBeLessThanOrEqual(2);
});

test('capabilities of disabled or missing Modules stay unavailable', function (): void {
    qaModuleRow('qa-one', true);
    qaModuleRow('qa-two', false);

    expect(qaRegistry()->availableKeys())->toBe(['core_cap', 'cap_qa-one']);
});

test('enabling a Module is visible to the next availability check', function (): void {
    qaModuleRow('qa-two', false);
    $registry = qaRegistry();
    expect($registry->availableKeys())->toBe(['core_cap']);

    AgovenaModule::query()->where('module_id', 'qa-two')->firstOrFail()->update(['enabled' => true]);

    expect($registry->availableKeys())->toBe(['core_cap', 'cap_qa-two']);
});

test('a Module enabled behind the request\'s back is visible from the next request or job', function (): void {
    qaModuleRow('qa-two', false);
    $registry = qaRegistry();
    expect($registry->availableKeys())->toBe(['core_cap']);

    // A query builder write skips model events, like a write from another process.
    AgovenaModule::query()->where('module_id', 'qa-two')->update(['enabled' => true]);
    app()->forgetScopedInstances();

    expect($registry->availableKeys())->toBe(['core_cap', 'cap_qa-two']);
});

test('checking Module state repeatedly in one request checks the table once', function (): void {
    qaModuleRow('qa-one', true);
    $modules = app(ModuleManager::class);

    $queries = moduleStateQueries(function () use ($modules): void {
        for ($i = 0; $i < 5; $i++) {
            expect($modules->isInstalled('qa-one'))->toBeTrue();
        }
    });

    // One existence check on the table, then one indexed lookup per call.
    expect($queries)->toBeLessThanOrEqual(1 + 5);
});
