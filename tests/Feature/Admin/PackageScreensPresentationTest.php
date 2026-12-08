<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Admin\Extensions\Index as ExtensionsIndex;
use App\Livewire\Admin\Modules\Index as ModulesIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

afterEach(function (): void {
    File::deleteDirectory(storage_path('app/packages'));
    if (isset($this->presentationSource)) {
        File::deleteDirectory($this->presentationSource);
    }
});

/**
 * Installs a writable copy of a package fixture the same way the update-check tests do.
 */
function presentationFixture(string $fixture, PackageKind $kind): void
{
    $name = basename($fixture);
    $path = storage_path('framework/testing/package-presentation-'.bin2hex(random_bytes(4)).'/'.$name);
    File::copyDirectory(base_path('tests/fixtures/packages/'.$fixture), $path);
    test()->presentationSource = dirname($path);
    config(['agovena.packages.extra_path_prefixes' => [dirname($path)]]);

    app(PackageInstaller::class)->install(new PackageSource(
        kind: $kind,
        sourceType: PackageSourceType::Path,
        locator: $path,
    ));
}

/**
 * Enables an Extension together with the Module it depends on.
 */
function presentationEnableExtension(string $id): void
{
    app(ExtensionManager::class)->discover();

    match ($id) {
        'pterodactyl' => installAndEnableModule('provisioning'),
        'cloudflare-domain' => installAndEnableModule('domains'),
        default => null,
    };

    installAndEnableExtension($id);
}

function packageHtmlText(string $html): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));
}

// QA-ADMIN-07

test('the update summary shows no Up to date badge before any check has run', function (string $component, PackageKind $kind) {
    Cache::forget('agovena:packages:update-check:'.$kind->value);

    $html = Livewire::actingAs($this->createStaff())->test($component)->html();

    expect($html)
        ->toContain(__('admin.packages.updates.never_checked'))
        ->toContain(__('admin.packages.updates.not_checked_badge'))
        ->not->toContain(__('admin.packages.updates.none'));
})->with([
    'modules' => [ModulesIndex::class, PackageKind::Module],
    'extensions' => [ExtensionsIndex::class, PackageKind::Extension],
]);

test('the neutral Not checked badge is not the green success badge', function () {
    Cache::forget('agovena:packages:update-check:module');

    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->html();

    expect($html)->toMatch('/<span class="ag-badge ag-badge--muted[^"]*">\s*(?:<!--.*?-->\s*)*'.preg_quote(__('admin.packages.updates.not_checked_badge'), '/').'/s');
});

test('Up to date appears after a successful check', function (string $component, string $fixture, PackageKind $kind) {
    presentationFixture($fixture, $kind);

    Livewire::actingAs($this->createStaff())
        ->test($component)
        ->assertDontSee(__('admin.packages.updates.none'))
        ->call('checkForUpdates')
        ->assertSee(__('admin.packages.updates.none'))
        ->assertDontSee(__('admin.packages.updates.not_checked_badge'));
})->with([
    'modules' => [ModulesIndex::class, 'modules/sample', PackageKind::Module],
    'extensions' => [ExtensionsIndex::class, 'extensions/sample-gateway', PackageKind::Extension],
]);

test('a check that could not reach every package does not claim Up to date', function () {
    Cache::forever('agovena:packages:update-check:module', [
        'checked_at' => now()->toIso8601String(),
        'checked' => 1,
        'failed' => 1,
        'updates' => 0,
    ]);

    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->html();

    expect($html)
        ->not->toContain(__('admin.packages.updates.none'))
        ->toContain(__('admin.packages.updates.incomplete_badge'));

    Cache::forget('agovena:packages:update-check:module');
});

// QA-ADMIN-08

test('view-only staff do not get the Install custom tab', function (string $component, string $permission, string $tabLabelKey) {
    $viewer = $this->createStaff([], [$permission]);

    Livewire::actingAs($viewer)
        ->test($component)
        ->assertDontSee(__($tabLabelKey))
        ->assertSee(__('admin.modules.tabs.installed'));
})->with([
    'modules' => [ModulesIndex::class, 'modules.view', 'admin.modules.tabs.custom'],
    'extensions' => [ExtensionsIndex::class, 'extensions.view', 'admin.extensions.tabs.install'],
]);

test('managers keep the Install custom tab', function (string $component, string $tabLabelKey) {
    Livewire::actingAs($this->createStaff())
        ->test($component)
        ->assertSee(__($tabLabelKey));
})->with([
    'modules' => [ModulesIndex::class, 'admin.modules.tabs.custom'],
    'extensions' => [ExtensionsIndex::class, 'admin.extensions.tabs.install'],
]);

test('a view-only deep link to the custom tab falls back to the installed tab', function (string $component, string $permission, string $tab) {
    Livewire::withQueryParams(['tab' => $tab])
        ->actingAs($this->createStaff([], [$permission]))
        ->test($component)
        ->assertSet('tab', 'installed');
})->with([
    'modules' => [ModulesIndex::class, 'modules.view', 'custom'],
    'extensions' => [ExtensionsIndex::class, 'extensions.view', 'install'],
]);

