<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\PackageCatalog;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Models\AgovenaExtension;
use App\Models\AgovenaModule;
use App\Models\AgovenaPackage;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesStaff;

/*
 * The Modules and Extensions pages list every discovered package. Their install state and
 * package record are read once per page instead of once (or three times) per package: the
 * pages took 39 and 43 queries with 28 and 34 duplicates before.
 */

uses(CreatesStaff::class);

/**
 * @return array{total: int, package_state: int, duplicates: int}
 */
function packagePageQueries(string $uri): array
{
    test()->get($uri)->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($uri)->assertOk();
    $queries = array_map(static fn (array $query): string => $query['query'], DB::getQueryLog());
    DB::disableQueryLog();

    $shapes = array_count_values($queries);

    return [
        'total' => count($queries),
        'package_state' => count(array_filter(
            $queries,
            static fn (string $sql): bool => preg_match('/[`"]agovena_(modules|extensions|packages)[`"]/', $sql) === 1,
        )),
        'duplicates' => array_sum(array_map(static fn (int $count): int => $count - 1, $shapes)),
    ];
}

/**
 * Installs package rows for the first discovered packages, so the page has installed,
 * enabled and disabled entries without running their migrations.
 */
function seedPackageRows(PackageKind $kind, int $count): int
{
    $manifests = $kind === PackageKind::Module
        ? app(ModuleManager::class)->discover()
        : app(ExtensionManager::class)->discover();
    $manifests = array_slice($manifests, 0, $count);

    foreach ($manifests as $index => $manifest) {
        $state = ['version' => $manifest->version, 'enabled' => $index % 2 === 0, 'installed_at' => now()];
        $kind === PackageKind::Module
            ? AgovenaModule::query()->create(['module_id' => $manifest->id, ...$state])
            : AgovenaExtension::query()->create(['extension_id' => $manifest->id, ...$state]);
        AgovenaPackage::query()->create([
            'kind' => $kind,
            'agovena_id' => $manifest->id,
            'source_type' => PackageSourceType::Path,
            'version_constraint' => '*',
            'installed_version' => $manifest->version,
        ]);
    }

    if (count($manifests) < 3) {
        test()->markTestSkipped('Needs optional packages on disk (set AGOVENA_OPTIONAL_PACKAGES_PATH).');
    }

    return count($manifests);
}

beforeEach(function (): void {
    $this->actingAs($this->createStaff(), 'web');
});

test('the modules page reads package state once, whatever the number of modules', function (): void {
    $seeded = seedPackageRows(PackageKind::Module, 6);
    $queries = packagePageQueries(route('admin.modules.index'));

    expect($seeded)->toBeGreaterThanOrEqual(3)
        ->and($queries['package_state'])->toBeLessThanOrEqual(4)
        ->and($queries['total'])->toBeLessThan(15)
        ->and($queries['duplicates'])->toBeLessThanOrEqual(3);
});

test('the extensions page reads package state once, whatever the number of extensions', function (): void {
    $seeded = seedPackageRows(PackageKind::Extension, 8);
    $queries = packagePageQueries(route('admin.extensions.index'));

    expect($seeded)->toBeGreaterThanOrEqual(3)
        ->and($queries['package_state'])->toBeLessThanOrEqual(4)
        ->and($queries['total'])->toBeLessThan(15)
        ->and($queries['duplicates'])->toBeLessThanOrEqual(3);
});

test('the modules page still shows enabled, disabled and missing modules after reading state once', function (): void {
    $manifests = array_slice(app(ModuleManager::class)->discover(), 0, 3);
    if (count($manifests) < 3) {
        $this->markTestSkipped('Needs three discovered Modules (set AGOVENA_OPTIONAL_PACKAGES_PATH).');
    }
    [$enabled, $disabled, $missing] = $manifests;
    AgovenaModule::query()->create(['module_id' => $enabled->id, 'version' => $enabled->version, 'enabled' => true, 'installed_at' => now()]);
    AgovenaModule::query()->create(['module_id' => $disabled->id, 'version' => $disabled->version, 'enabled' => false, 'installed_at' => now(), 'disabled_at' => now()]);

    $rows = collect(app(PackageCatalog::class)->modules())->keyBy('id');

    expect($rows[$enabled->id]['installed'])->toBeTrue()
        ->and($rows[$enabled->id]['enabled'])->toBeTrue()
        ->and($rows[$disabled->id]['installed'])->toBeTrue()
        ->and($rows[$disabled->id]['enabled'])->toBeFalse()
        ->and($rows[$missing->id]['installed'])->toBeFalse()
        ->and($rows[$missing->id]['enabled'])->toBeFalse()
        ->and(app(ModuleManager::class)->status($disabled->id)['record']?->disabled_at)->not->toBeNull();
});
