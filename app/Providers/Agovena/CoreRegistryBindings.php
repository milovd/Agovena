<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Backups\BackupManager;
use App\Agovena\Backups\DatabaseBackupManager;
use App\Agovena\Catalog\Capabilities\LegacyDomainProviderFallback;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Capabilities\ProductProviderRegistry;
use App\Agovena\Catalog\Pricing\ProductPriceResolverRegistry;
use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Customer\CustomerAccountOverview;
use Illuminate\Contracts\Foundation\Application;

/**
 * Binds the backup manager and the core registries packages extend: customer account, product capabilities, product providers and price resolvers.
 */
final class CoreRegistryBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->singleton(DatabaseBackupManager::class, BackupManager::class);
        $this->app->singleton(CustomerAccountNav::class);
        $this->app->singleton(CustomerAccountOverview::class);
        $this->app->singleton(ProductCapabilityRegistry::class);
        $this->app->singleton(ProductProviderRegistry::class, function (Application $app): ProductProviderRegistry {
            $registry = new ProductProviderRegistry;
            LegacyDomainProviderFallback::register($registry, $app);

            return $registry;
        });
        $this->app->singleton(ProductPriceResolverRegistry::class);
        $this->app->singleton(ProductCapabilityManager::class);
    }
}
