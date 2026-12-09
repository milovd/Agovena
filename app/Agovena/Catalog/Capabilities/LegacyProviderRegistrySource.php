<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

use App\Agovena\Catalog\Contracts\ProductProviderSource;
use App\Agovena\Extensions\ExtensionConfigurationStatus;
use Illuminate\Contracts\Foundation\Application;

/**
 * Fallback for Modules that predate ProductProviderSource: reads their provider
 * registry by class name and calls all(), key() and capabilities() on what it
 * finds. A Module that registers its own source makes this class unused for its
 * role. Remove it once the minimum supported version of those Modules registers
 * one.
 */
final class LegacyProviderRegistrySource implements ProductProviderSource
{
    public function __construct(
        private readonly Application $app,
        private readonly string $kind,
        private readonly string $registryClass,
    ) {}

    public function kind(): string
    {
        return $this->kind;
    }

    public function options(): array
    {
        if (! class_exists($this->registryClass) || ! $this->app->bound($this->registryClass)) {
            return [];
        }

        $registry = $this->app->make($this->registryClass);
        $all = [$registry, 'all'];
        if (! is_callable($all)) {
            return [];
        }

        $providers = $all();
        if (! is_iterable($providers)) {
            return [];
        }

        $configuration = $this->app->make(ExtensionConfigurationStatus::class);
        $options = [];
        foreach ($providers as $provider) {
            if (! is_object($provider)) {
                continue;
            }

            $key = [$provider, 'key'];
            $capabilities = [$provider, 'capabilities'];
            if (! is_callable($key) || ! is_callable($capabilities)) {
                continue;
            }

            $declared = $capabilities();
            $options[] = new ProductProviderOption(
                key: (string) $key(),
                capabilities: is_array($declared) ? array_values(array_map('strval', $declared)) : [],
                configured: $configuration->runtimeIsConfigured($provider),
            );
        }

        return $options;
    }
}
