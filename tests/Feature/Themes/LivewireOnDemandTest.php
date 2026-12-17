<?php

declare(strict_types=1);

use App\Agovena\Theme\LivewireScripts;
use App\Agovena\Theme\Theme;
use App\Agovena\Theme\ThemeManager;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;
use Livewire\Livewire;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

/*
 * Livewire's script carries Alpine and weighs about 100 KB gzip. Pages whose Livewire components
 * never talk to the server load only the Alpine bundle; everything else, and every Theme that
 * did not opt in, keeps Livewire (docs: Themes > Livewire on demand).
 */

/** A request as the first in its process: Livewire keeps render state in statics until flushed. */
function freshRequest(string $uri): TestResponse
{
    Livewire::flushState();
    app()->forgetScopedInstances();

    return test()->get($uri);
}

function livewireScriptOn(TestResponse $response): bool
{
    return preg_match('#<script src="[^"]*/livewire[^"]*/livewire(\.min)?\.js#', (string) $response->getContent()) === 1;
}

function alpineBundleOn(TestResponse $response): bool
{
    return preg_match('#<script type="module" src="[^"]*/'.preg_quote(LivewireScripts::ALPINE_ENTRY, '#').'"#', (string) $response->getContent()) === 1;
}

/** Replace the active Theme by a copy of it without the livewire-on-demand capability. */
function activateThemeWithoutLivewireOnDemand(): void
{
    $manager = app(ThemeManager::class);
    $theme = $manager->active();
    $legacy = new Theme(
        id: $theme->id,
        name: $theme->name,
        viewsPath: $theme->viewsPath,
        cssEntry: $theme->cssEntry,
        version: $theme->version,
        description: $theme->description,
        previewPath: $theme->previewPath,
        capabilities: array_values(array_diff($theme->capabilities, [LivewireScripts::CAPABILITY])),
        basePath: $theme->basePath,
        adminCssEntry: $theme->adminCssEntry,
        previewReference: $theme->previewReference,
    );
    (fn () => $this->active = $legacy)->call($manager);
}

beforeEach(function (): void {
    // The suite renders without Vite tags; these tests read the script tags themselves. A hot file
    // stands in for the build, so the tests also run where assets were not built (MariaDB job).
    $this->withVite();
    $hot = storage_path('framework/testing/livewire-on-demand.hot');
    File::ensureDirectoryExists(dirname($hot));
    File::put($hot, 'http://vite.test');
    Vite::useHotFile($hot);
});

afterEach(function (): void {
    File::delete(storage_path('framework/testing/livewire-on-demand.hot'));
});

test('the Default Theme opts in to loading Livewire on demand', function (): void {
    expect(app(ThemeManager::class)->find('default')?->provides(LivewireScripts::CAPABILITY))->toBeTrue();
});

test('pages whose components need no script load only the Alpine bundle, with the nonce', function (string $page): void {
    $category = Category::factory()->create(['slug' => 'qa-on-demand']);
    Product::factory()->active()->create(['slug' => 'qa-on-demand-product', 'category_id' => $category->id]);

    $response = freshRequest($page === 'category' ? '/categories/qa-on-demand' : $page)->assertOk();

    expect(livewireScriptOn($response))->toBeFalse($page)
        ->and(alpineBundleOn($response))->toBeTrue($page)
        ->and((string) $response->getContent())->toMatch('#<script type="module" src="[^"]*/resources/js/alpine\.js" nonce="[^"]+"#');
})->with(['/', 'category', '/categories', '/cookies']);

test('a page without any Livewire component loads only the Alpine bundle', function (): void {
    $response = freshRequest('/no-such-page-for-on-demand')->assertNotFound();

    expect(livewireScriptOn($response))->toBeFalse()
        ->and(alpineBundleOn($response))->toBeTrue();
});

test('pages with interactive components load Livewire and not a second Alpine', function (): void {
    $product = Product::factory()->active()->create(['slug' => 'qa-on-demand-live', 'price_amount' => 1500]);

    foreach (['/products/'.$product->slug, '/login', '/register', '/cart'] as $page) {
        $response = freshRequest($page)->assertOk();

        expect(livewireScriptOn($response))->toBeTrue($page)
            ->and(alpineBundleOn($response))->toBeFalse($page);
    }
});

test('a Theme without the capability keeps Livewire on every page', function (): void {
    activateThemeWithoutLivewireOnDemand();

    foreach (['/', '/categories', '/no-such-page-for-on-demand'] as $page) {
        $response = freshRequest($page);

        expect(livewireScriptOn($response))->toBeTrue($page)
            ->and(alpineBundleOn($response))->toBeFalse($page);
    }
});

test('a view that requires the script or forced injection loads Livewire', function (): void {
    Livewire::flushState();
    $scripts = app(LivewireScripts::class);
    expect($scripts->needed())->toBeFalse();

    $scripts->require();
    expect($scripts->needed())->toBeTrue();

    Livewire::flushState();
    app()->forgetScopedInstances();
    expect(app(LivewireScripts::class)->needed())->toBeFalse();

    Livewire::forceAssetInjection();
    expect(app(LivewireScripts::class)->needed())->toBeTrue();
    Livewire::flushState();
});

test('a component marked static still loads Livewire when its markup or effects need it', function (string $html, array $effects, array $memo, bool $needs): void {
    expect(LivewireScripts::needsScript($html, $effects, $memo))->toBe($needs);
})->with([
    'passive root attributes' => ['<div wire:id="a" wire:name="x" wire:snapshot="{}" wire:effects="[]"><p wire:key="k">Hi</p></div>', [], ['scripts' => []], false],
    'click' => ['<div wire:id="a"><button wire:click="next">Next</button></div>', [], [], true],
    'model with modifier' => ['<div wire:id="a"><input wire:model.live="q"></div>', [], [], true],
    'loading state' => ['<div wire:id="a"><span wire:loading>…</span></div>', [], [], true],
    'poll' => ['<div wire:id="a" wire:poll.5s></div>', [], [], true],
    '$wire in Alpine markup' => ['<div wire:id="a"><div x-data="{ open: $wire.open }"></div></div>', [], [], true],
    'entangle output' => ['<div wire:id="a" x-data="{ v: window.Livewire.find(\'a\').entangle(\'v\') }"></div>', [], [], true],
    'listeners' => ['<div wire:id="a"></div>', ['listeners' => ['cart-updated']], [], true],
    'component script' => ['<div wire:id="a"></div>', [], ['scripts' => ['x' => '<script>']], true],
]);

test('the Livewire internals the decision reads are still there', function (): void {
    // A Livewire upgrade that moves these would silently load Livewire everywhere (safe, but slower).
    expect(property_exists(SupportAutoInjectedAssets::class, 'forceAssetInjection'))->toBeTrue()
        ->and(property_exists(FrontendAssets::class, 'hasRenderedScripts'))->toBeTrue()
        ->and(method_exists(Livewire::getFacadeRoot(), 'componentHasBeenRendered'))->toBeTrue();
});

test('the Alpine bundle matches the Alpine build and plugins inside Livewire', function (): void {
    $livewire = (string) file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.csp.js'));
    preg_match('/version: "(3\.\d+\.\d+)"/', $livewire, $version);
    preg_match_all('#// node_modules/@alpinejs/([a-z]+)/dist/#', $livewire, $plugins);
    $bundled = array_values(array_diff(array_unique($plugins[1]), ['csp']));
    sort($bundled);

    $package = json_decode((string) file_get_contents(base_path('package.json')), true);
    $alpine = (string) file_get_contents(base_path(LivewireScripts::ALPINE_ENTRY));
    preg_match_all("#from '@alpinejs/([a-z]+)'#", $alpine, $imports);
    $imported = array_values(array_diff($imports[1], ['csp']));
    sort($imported);

    expect($version[1] ?? null)->not->toBeNull()
        ->and($imported)->toBe($bundled)
        ->and($package['dependencies']['@alpinejs/csp'] ?? null)->toBe($version[1]);
    foreach ($bundled as $plugin) {
        expect($package['dependencies']['@alpinejs/'.$plugin] ?? null)->toBe($version[1], $plugin);
    }
});
