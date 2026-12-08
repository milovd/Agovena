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

// MOD-01

test('module and setup rows use labelled icon buttons instead of text buttons', function () {
    app(ModuleManager::class)->discover();
    installAndEnableModule('downloads');

    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->html();

    expect($html)->toContain('ag-preset-module-row')->toContain('ag-setup-board__item--installed');

    foreach ([__('admin.modules.actions.disable'), __('admin.packages.actions.uninstall'), __('admin.modules.uninstall_setup')] as $label) {
        expect($html)->toMatch('/<button[^>]*class="[^"]*ag-package-card__icon-action[^"]*"[^>]*aria-label="'.preg_quote(e($label), '/').'"[^>]*title="'.preg_quote(e($label), '/').'"/s');
    }

    // Text buttons for these row actions are gone.
    expect($html)
        ->not->toMatch('/<button[^>]*class="[^"]*ag-btn[^"]*"[^>]*>\s*'.preg_quote(__('admin.modules.actions.disable'), '/').'\s*<\/button>/s')
        ->not->toMatch('/<button[^>]*class="[^"]*ag-btn[^"]*"[^>]*>\s*'.preg_quote(__('admin.packages.actions.uninstall'), '/').'\s*<\/button>/s')
        ->not->toMatch('/<button[^>]*class="[^"]*ag-btn[^"]*"[^>]*>\s*'.preg_quote(__('admin.modules.uninstall_setup'), '/').'\s*<\/button>/s');
});

test('module row actions keep their confirmation text', function () {
    app(ModuleManager::class)->discover();
    installAndEnableModule('downloads');

    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->html();

    expect($html)
        ->toContain('wire:confirm="'.e(__('admin.packages.uninstall_confirm')).'"')
        ->toContain('wire:click="uninstallPackage(');
});

test('the Modules hero does not repeat the disable explanation in a note box', function () {
    app(ModuleManager::class)->discover();
    installAndEnableModule('downloads');

    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->html();

    expect($html)->not->toContain('admin-page__note');

    $text = packageHtmlText($html);
    expect(substr_count($text, __('admin.modules.disable_preserves_data')))->toBe(1);

    // The explanation sits below the setups, as muted text, like on the Extensions screen.
    expect(strpos($text, __('admin.modules.disable_preserves_data')))->toBeGreaterThan(strpos($text, __('admin.modules.installed_setups_title')));
    expect($html)->toMatch('/<p class="ag-muted[^"]*">\s*'.preg_quote(__('admin.modules.disable_preserves_data'), '/').'\s*<\/p>/s');
});

test('the Available tab leads with its heading and no eyebrow line', function () {
    $html = Livewire::actingAs($this->createStaff())->test(ModulesIndex::class)->set('tab', 'available')->html();

    expect($html)
        ->not->toContain('ag-eyebrow')
        ->toContain(__('admin.modules.setup_title'));
});

// EXT-02

test('the enabled extension card shows a power button that states what it does', function () {
    app(ExtensionManager::class)->discover();
    installAndEnableExtension('paddle');

    $html = Livewire::actingAs($this->createStaff())->test(ExtensionsIndex::class)->html();
    $label = e(__('admin.extensions.actions.disable'));

    expect(preg_match('/<button[^>]*wire:click="disable\(\'paddle\'\)"[^>]*>.*?<\/button>/s', $html, $button))->toBe(1);

    expect($button[0])
        ->toContain('aria-label="'.$label.'"')
        ->toContain('title="'.$label.'"')
        ->toContain('ag-package-card__icon-action--on')
        ->toMatch('/M18\.4 6\.6a9 9 0 1 1-12\.77\.04/')
        ->not->toContain('<circle');
});

// EXT-03

test('the settings modal is titled with the Extension name from its manifest', function (string $id, string $name) {
    presentationEnableExtension($id);

    $html = Livewire::actingAs($this->createStaff())->test(ExtensionsIndex::class)->call('openSettings', $id)->html();

    expect($html)
        ->toContain(e(__('admin.extensions.settings_title', ['extension' => $name])))
        ->not->toContain(e(__('admin.extensions.settings_title', ['extension' => $id])).'<');
})->with([
    ['paddle', 'Paddle'],
    ['pterodactyl', 'Pterodactyl'],
    ['cloudflare-domain', 'Cloudflare Domains'],
]);

test('the settings modal introduction matches the kind of Extension', function (string $id, string $introKey, array $otherKeys) {
    presentationEnableExtension($id);

    $html = Livewire::actingAs($this->createStaff())->test(ExtensionsIndex::class)->call('openSettings', $id)->html();

    expect($html)->toContain(e(__($introKey)));
    foreach ($otherKeys as $other) {
        expect($html)->not->toContain(e(__($other)));
    }
})->with([
    'payment' => ['paddle', 'admin.extensions.settings_intro.payment_gateway', ['admin.extensions.settings_intro.provisioning', 'admin.extensions.settings_intro.domain']],
    'provisioning' => ['pterodactyl', 'admin.extensions.settings_intro.provisioning', ['admin.extensions.settings_intro.payment_gateway']],
    'domain' => ['cloudflare-domain', 'admin.extensions.settings_intro.domain', ['admin.extensions.settings_intro.payment_gateway']],
]);

test('the settings introduction never promises payment methods for a non payment Extension', function (string $id) {
    presentationEnableExtension($id);

    $html = Livewire::actingAs($this->createStaff())->test(ExtensionsIndex::class)->call('openSettings', $id)->html();

    expect(packageHtmlText($html))->not->toContain('Payment methods load automatically');
})->with(['pterodactyl', 'cloudflare-domain']);

test('the connection result carries a short context label above the fields', function () {
    presentationEnableExtension('pterodactyl');

    $html = Livewire::actingAs($this->createStaff())->test(ExtensionsIndex::class)
        ->call('openSettings', 'pterodactyl')
        ->set('settingsConnectionState', 'error')
        ->set('settingsConnectionMessage', __('admin.extensions.settings_connection_failed'))
        ->html();

    $label = e(__('admin.extensions.settings_connection_label', ['message' => __('admin.extensions.settings_connection_failed')]));
    expect($html)->toContain($label);
    expect(strpos($html, $label))->toBeLessThan(strpos($html, 'ag-modal-settings__fields'));
});

test('every new package screen string exists in both languages', function (string $key) {
    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        expect(__($key))->not->toBe($key);
    }
})->with([
    'admin.packages.updates.not_checked_badge',
    'admin.packages.updates.incomplete_badge',
    'admin.extensions.settings_connection_label',
    'admin.extensions.settings_intro.payment_gateway',
    'admin.extensions.settings_intro.provisioning',
    'admin.extensions.settings_intro.domain',
    'admin.extensions.settings_intro.shipping',
    'admin.extensions.settings_intro.generic',
]);
