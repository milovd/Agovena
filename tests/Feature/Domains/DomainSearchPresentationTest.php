<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Contracts\DomainRegistrar;
use Agovena\Modules\Domains\DomainRegistrarRegistry;
use Agovena\Modules\Domains\Http\Livewire\Storefront\DomainSearch;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Models\Product;
use Livewire\Livewire;

/*
 * The domain search presentation: one full-width column, "Your search" tile, an extension list that
 * keeps taken extensions visible, and a visible state for every failure. Needs Domains 1.2.0.
 */

beforeEach(function (): void {
    skipWhenModuleOlderThan('domains', '1.2.0', 'taken extensions and the expired selection key');
    installAndEnableModule('domains');
});

function domainProductWithTlds(array $tlds): Product
{
    $product = Product::factory()->active()->create(['name' => 'Domain Registration and DNS Management', 'price_amount' => 1299, 'currency' => 'EUR']);
    app(ProductCapabilityManager::class)->enable($product, 'domain_registration', [
        'provider_key' => 'demo-registrar', 'registrar_key' => 'demo-registrar', 'dns_provider_key' => 'demo-dns',
        'allowed_tlds' => $tlds, 'mode' => 'demo', 'calls_enabled' => false,
    ]);

    return $product->fresh();
}

it('lists taken extensions next to the available ones without a second availability check', function (): void {
    $calls = [];
    $registrar = Mockery::mock(DomainRegistrar::class);
    $registrar->shouldReceive('key')->andReturn('counting-registrar');
    $registrar->shouldReceive('checkAvailability')->andReturnUsing(static function (string $domain) use (&$calls): array {
        $calls[$domain] = ($calls[$domain] ?? 0) + 1;
        $available = ! str_ends_with($domain, '.org');

        return ['available' => $available, 'domain' => $domain, 'price_minor' => $available ? 1299 : null, 'currency' => 'EUR', 'reason' => $available ? null : 'registered'];
    });
    app(DomainRegistrarRegistry::class)->register($registrar);
    $product = domainProductWithTlds(['com', 'net', 'org']);
    $capability = $product->capability('domain_registration');
    $capability->config = array_merge($capability->runtimeConfig() ?? [], ['registrar_key' => 'counting-registrar']);
    $capability->save();

    $component = Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'northwind.com')
        ->call('search');

    $result = $component->get('result');
    $extensions = collect($result['extensions'])->keyBy('domain');

    expect($extensions->keys()->all())->toBe(['northwind.net', 'northwind.org'])
        ->and($extensions['northwind.net']['available'])->toBeTrue()
        ->and($extensions['northwind.net']['selection_token'])->not->toBeNull()
        ->and($extensions['northwind.org']['available'])->toBeFalse()
        ->and($extensions['northwind.org']['selection_token'])->toBeNull()
        // The old contract stays: alternatives are the available ones only.
        ->and(collect($result['alternatives'])->pluck('domain')->all())->toBe(['northwind.net'])
        // search (1x) plus one quote check per available alternative (1x), nothing extra for the list.
        ->and($calls['northwind.net'])->toBe(2)
        ->and($calls['northwind.org'])->toBe(1);

    $component->assertSee(__('domains::storefront.other_extensions'))
        ->assertSee(__('domains::storefront.taken'))
        ->assertSee(__('domains::storefront.extensions_available', ['available' => 1, 'total' => 2]))
        ->assertSeeHtml('store-domain-row--unavailable');
});

it('shows the requested name as a Your search tile with price, select action and DNS management included', function (): void {
    $product = domainProductWithTlds(['test', 'invalid']);

    Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'northwind.test')
        ->call('search')
        ->assertSeeHtml('store-domain-hero--available')
        ->assertSee(__('domains::storefront.requested'))
        ->assertSee('€12.99')
        ->assertSee(__('domains::storefront.dns_management').': '.__('domains::storefront.included'))
        ->assertSee(__('domains::storefront.continue'));
});

it('shows a taken name as unavailable and offers only the available alternatives', function (): void {
    $product = domainProductWithTlds(['test', 'invalid']);

    Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'agovena.com')
        ->call('search')
        ->assertSeeHtml('store-domain-hero--unavailable')
        ->assertSee(__('domains::storefront.already_registered'))
        ->assertSee(__('domains::storefront.alternatives'))
        ->assertDontSee(__('domains::storefront.other_extensions'));
});

it('shows the empty state when no alternative extension is allowed', function (): void {
    $product = domainProductWithTlds(['test']);

    Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'northwind.test')
        ->call('search')
        ->assertSee(__('domains::storefront.no_alternatives'))
        ->assertDontSeeHtml('store-domain-list__rows');
});

it('marks an invalid name on the search bar and keeps the message next to it', function (): void {
    domainProductWithTlds(['test']);

    Livewire::test(DomainSearch::class)
        ->set('query', 'northwind')
        ->call('search')
        ->assertHasErrors(['query'])
        ->assertSeeHtml('store-domain-bar--invalid')
        ->assertSeeHtml('aria-invalid="true"')
        ->assertSee(__('domains::storefront.validation.domain'));
});

it('shows the provider down state with a retry and no result tile', function (): void {
    $registrar = Mockery::mock(DomainRegistrar::class);
    $registrar->shouldReceive('key')->andReturn('down-registrar');
    $registrar->shouldReceive('checkAvailability')->andThrow(new RuntimeException('down'));
    app(DomainRegistrarRegistry::class)->register($registrar);
    $product = domainProductWithTlds(['com']);
    $capability = $product->capability('domain_registration');
    $capability->config = array_merge($capability->runtimeConfig() ?? [], ['registrar_key' => 'down-registrar']);
    $capability->save();

    Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'northwind.com')
        ->call('search')
        ->assertSee(__('domains::storefront.provider_unavailable_title'))
        ->assertSee(__('domains::storefront.try_again'))
        ->assertSeeHtml('wire:click="search"')
        ->assertDontSeeHtml('store-domain-hero');
});

it('shows an expired selection as its own state and clears the stale quotes', function (): void {
    $product = domainProductWithTlds(['test', 'invalid']);

    Livewire::test(DomainSearch::class, ['productId' => $product->id])
        ->set('query', 'northwind.test')
        ->call('search')
        ->call('selectDomain', 'not-a-live-token')
        ->assertHasErrors(['selection'])
        ->assertSet('result', null)
        ->assertSee(__('domains::storefront.selection_expired_title'))
        ->assertSee(__('domains::storefront.search_again'))
        ->assertDontSeeHtml('store-domain-hero')
        // The message is not shown a second time as a problem with the search field.
        ->assertDontSeeHtml('store-domain-bar--invalid');
});

it('names the domain product in the breadcrumb of the plain search page and of the configuration page', function (): void {
    $product = domainProductWithTlds(['test']);

    // Module routes are registered when the app boots, so the plain page is rendered through its component.
    Livewire::test(DomainSearch::class)
        ->assertSeeHtml('<nav class="store-breadcrumbs store-breadcrumbs--compact"')
        ->assertSee($product->name)
        ->assertSeeHtml(__('domains::storefront.search_breadcrumb').'</span>');

    $this->get(route('domains.product.configure', $product->slug))
        ->assertOk()
        ->assertSee($product->name)
        ->assertSee(__('storefront.product.configure_breadcrumb').'</span>', false);
});

it('keeps the search page one full-width column with no panel behind the search bar', function (): void {
    $css = (string) file_get_contents(base_path('themes/default/resources/css/components/store/_domain-search.css'));

    expect($css)->not->toContain('max-width: 58rem')
        ->and($css)->not->toContain('max-width: 70rem')
        ->and($css)->not->toMatch('/\.store-domain-bar \{[^}]*linear-gradient/')
        ->and($css)->toContain('border-radius: 999px');
});

it('does not use the removed search panel markup', function (): void {
    $view = (string) file_get_contents(base_path('themes/default/views/domains/search.blade.php'));

    expect($view)->not->toContain('store-domain-search__hero')
        ->and($view)->not->toContain('store-domain-search__control');
});

it('does not tell customers on a real store that they pay a demo payment', function (): void {
    skipWhenModuleOlderThan('domains', '1.4.1', 'the checkout note without the word demo');
    domainProductWithTlds(['com']);

    foreach (['en', 'nl'] as $locale) {
        app()->setLocale($locale);
        $html = Livewire::test(DomainSearch::class)->html();

        expect(mb_strtolower(strip_tags($html)))->not->toContain('demo');
    }
});
