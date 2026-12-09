<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

use App\Agovena\Catalog\Contracts\ProductProviderSource;

/**
 * The providers Modules offer to products, per role. Modules register a
 * ProductProviderSource; the Admin product form and the capability save read
 * from here instead of reaching into Module classes.
 *
 * A fallback source only answers for a role while no regular source has
 * registered for it. Core uses that to keep Modules that predate this
 * registry working until they register their own source.
 */
final class ProductProviderRegistry
{
    public const DOMAIN_REGISTRAR = 'domain_registrar';

    public const DOMAIN_DNS_PROVIDER = 'domain_dns_provider';

    /** @var array<string, list<ProductProviderSource>> */
    private array $sources = [];

    /** @var array<string, list<ProductProviderSource>> */
    private array $fallbacks = [];

    public function register(ProductProviderSource $source): void
    {
        $this->sources[$source->kind()][] = $source;
    }

    public function registerFallback(ProductProviderSource $source): void
    {
        $this->fallbacks[$source->kind()][] = $source;
    }

    /**
     * @return list<ProductProviderOption> in registration order, the last registration of a key wins
     */
    public function options(string $kind): array
    {
        $sources = $this->sources[$kind] ?? $this->fallbacks[$kind] ?? [];

        $options = [];
        foreach ($sources as $source) {
            foreach ($source->options() as $option) {
                $options[$option->key] = $option;
            }
        }

        return array_values($options);
    }

    public function find(string $kind, string $key): ?ProductProviderOption
    {
        foreach ($this->options($kind) as $option) {
            if ($option->key === $key) {
                return $option;
            }
        }

        return null;
    }
}
