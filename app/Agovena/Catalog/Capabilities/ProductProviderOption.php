<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

/**
 * One provider a product can pick for a role.
 */
final readonly class ProductProviderOption
{
    /**
     * @param  list<string>  $capabilities  What the provider can do, such as `registration`
     * @param  bool  $configured  False when the owning Extension misses required settings
     */
    public function __construct(
        public string $key,
        public array $capabilities = [],
        public bool $configured = true,
    ) {}

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /**
     * @return array{key: string, capabilities: list<string>, configured: bool}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'capabilities' => $this->capabilities,
            'configured' => $this->configured,
        ];
    }
}
