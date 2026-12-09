<?php

declare(strict_types=1);

namespace App\Agovena\Catalog\Capabilities;

use Illuminate\Contracts\Foundation\Application;

/**
 * The one place Core names the Domains Module registries. It keeps Domains
 * Modules that predate ProductProviderSource working: their registrar and DNS
 * provider lists are read by class name until the Module registers a source of
 * its own. Remove this class once the minimum supported Domains Module does.
 */
final class LegacyDomainProviderFallback
{
    public static function register(ProductProviderRegistry $registry, Application $app): void
    {
        $registry->registerFallback(new LegacyProviderRegistrySource(
            $app,
            ProductProviderRegistry::DOMAIN_REGISTRAR,
            'Agovena\\Modules\\Domains\\DomainRegistrarRegistry',
        ));
        $registry->registerFallback(new LegacyProviderRegistrySource(
            $app,
            ProductProviderRegistry::DOMAIN_DNS_PROVIDER,
            'Agovena\\Modules\\Domains\\DomainDnsProviderRegistry',
        ));
    }
}
