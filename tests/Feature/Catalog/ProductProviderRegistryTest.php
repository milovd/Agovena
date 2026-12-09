<?php

declare(strict_types=1);

use Agovena\Modules\Domains\Contracts\DomainRegistrar;
use Agovena\Modules\Domains\DomainRegistrarRegistry;
use App\Agovena\Catalog\Capabilities\LegacyProviderRegistrySource;
use App\Agovena\Catalog\Capabilities\ProductProviderOption;
use App\Agovena\Catalog\Capabilities\ProductProviderRegistry;
use App\Agovena\Catalog\Contracts\ProductProviderSource;
use App\Livewire\Admin\Products\Edit;
use App\Models\Product;
use Livewire\Livewire;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

/**
 * @param  list<ProductProviderOption>  $options
 */
function providerSource(string $kind, array $options): ProductProviderSource
{
    return new readonly class($kind, $options) implements ProductProviderSource
    {
        /** @param  list<ProductProviderOption>  $options */
        public function __construct(private string $kind, private array $options) {}

        public function kind(): string
        {
            return $this->kind;
        }

        public function options(): array
        {
            return $this->options;
        }
    };
}

it('lists the options of every registered source and lets the last registration of a key win', function (): void {
    $registry = new ProductProviderRegistry;
    $registry->register(providerSource('role', [new ProductProviderOption('a', ['one']), new ProductProviderOption('b')]));
    $registry->register(providerSource('role', [new ProductProviderOption('a', ['two'], configured: false)]));
    $registry->register(providerSource('other', [new ProductProviderOption('z')]));

    $options = $registry->options('role');

    expect(array_map(static fn (ProductProviderOption $option): string => $option->key, $options))->toBe(['a', 'b'])
        ->and($options[0]->capabilities)->toBe(['two'])
        ->and($options[0]->configured)->toBeFalse()
        ->and($registry->find('role', 'b')?->key)->toBe('b')
        ->and($registry->find('role', 'z'))->toBeNull()
        ->and($registry->find('unknown', 'a'))->toBeNull()
        ->and($registry->options('unknown'))->toBe([]);
});

it('uses a fallback source only while no regular source has registered for the role', function (): void {
    $registry = new ProductProviderRegistry;
    $registry->registerFallback(providerSource('role', [new ProductProviderOption('legacy')]));

    expect($registry->find('role', 'legacy'))->not->toBeNull();

    $registry->register(providerSource('role', [new ProductProviderOption('native')]));

    expect($registry->find('role', 'legacy'))->toBeNull()
        ->and($registry->find('role', 'native'))->not->toBeNull();
});

it('reads a legacy registry by class name and skips what it cannot understand', function (): void {
    $registry = new class
    {
        /** @return array<string, object> */
        public function all(): array
        {
            return [
                'ok' => new class
                {
                    public function key(): string
                    {
                        return 'ok';
                    }

                    /** @return list<int|string> */
                    public function capabilities(): array
                    {
                        return ['registration', 7];
                    }
                },
                'no-key' => new class
                {
                    /** @return list<string> */
                    public function capabilities(): array
                    {
                        return ['registration'];
                    }
                },
                'scalar' => 'not a provider',
            ];
        }
    };
    app()->instance($registry::class, $registry);

    $options = (new LegacyProviderRegistrySource(app(), 'role', $registry::class))->options();

    expect($options)->toHaveCount(1)
        ->and($options[0]->toArray())->toBe(['key' => 'ok', 'capabilities' => ['registration', '7'], 'configured' => true]);
});

it('returns no options when the legacy registry is missing or not bound', function (): void {
    expect((new LegacyProviderRegistrySource(app(), 'role', 'Missing\\Registry'))->options())->toBe([])
        ->and((new LegacyProviderRegistrySource(app(), 'role', stdClass::class))->options())->toBe([]);
});

it('offers a registered domain registrar through the registry, whichever way the Domains Module lists it', function (): void {
    installAndEnableModules(['domains']);
    $registrar = Mockery::mock(DomainRegistrar::class);
    $registrar->shouldReceive('key')->andReturn('registry-fixture');
    $registrar->shouldReceive('capabilities')->andReturn(['registration']);
    app(DomainRegistrarRegistry::class)->register($registrar);

    $option = app(ProductProviderRegistry::class)->find(ProductProviderRegistry::DOMAIN_REGISTRAR, 'registry-fixture');

    expect($option)->not->toBeNull()
        ->and($option->supports('registration'))->toBeTrue()
        ->and($option->configured)->toBeTrue();
});

it('shows and validates provider choices from a registered source without the Domains classes', function (): void {
    installAndEnableModules(['domains']);
    $staff = $this->createStaff();
    $product = Product::factory()->active()->create(['name' => 'Domain registration']);
    app(ProductProviderRegistry::class)->register(providerSource(ProductProviderRegistry::DOMAIN_REGISTRAR, [
        new ProductProviderOption('source-registrar', ['registration']),
        new ProductProviderOption('source-lookup-only', ['availability_check'], configured: false),
    ]));

    $component = Livewire::actingAs($staff)->test(Edit::class, ['product' => $product]);

    $component->assertViewHas('domainRegistrars', function (array $registrars): bool {
        $byKey = array_column($registrars, null, 'key');

        return isset($byKey['source-registrar'], $byKey['source-lookup-only'])
            && $byKey['source-registrar']['capabilities'] === ['registration']
            && $byKey['source-lookup-only']['configured'] === false;
    });

    $component
        ->set('capabilityEnabled.domain_registration', true)
        ->set('domainRegistrarKey', 'source-lookup-only')
        ->call('saveCapabilities')
        ->assertHasErrors(['domainRegistrarKey' => __('admin.products.validation.domain_registrar_registration')]);

    Livewire::actingAs($staff)
        ->test(Edit::class, ['product' => $product])
        ->set('capabilityEnabled.domain_registration', true)
        ->set('domainRegistrarKey', 'source-registrar')
        ->call('saveCapabilities')
        ->assertHasNoErrors();

    expect($product->refresh()->capability('domain_registration'))->not->toBeNull();
});

it('lists the demo registrar and DNS provider of the Domains Module', function (): void {
    installAndEnableModules(['domains']);
    $registry = app(ProductProviderRegistry::class);

    expect($registry->find(ProductProviderRegistry::DOMAIN_REGISTRAR, 'demo-registrar'))->not->toBeNull()
        ->and($registry->find(ProductProviderRegistry::DOMAIN_DNS_PROVIDER, 'demo-dns'))->not->toBeNull();
});

it('ships native product provider sources from Domains 1.1.5', function (): void {
    installAndEnableModules(['domains']);

    // Released Modules before 1.1.5 are served by the Core fallback instead.
    if (! moduleIsAtLeast('domains', '1.1.5')) {
        $this->markTestSkipped('The installed Domains Module predates ProductProviderSource.');
    }

    expect(class_exists('Agovena\\Modules\\Domains\\ProductProviders\\DomainRegistrarProductSource'))->toBeTrue()
        ->and(class_exists('Agovena\\Modules\\Domains\\ProductProviders\\DomainDnsProviderProductSource'))->toBeTrue();
});
