<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Admin\ActiveServiceCounts;
use App\Agovena\Admin\GettingStartedSteps;
use App\Agovena\Backups\BackupManager;
use App\Agovena\Backups\DatabaseBackupManager;
use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Capabilities\ProductProviderRegistry;
use App\Agovena\Catalog\Pricing\ProductPriceResolverRegistry;
use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Customer\CustomerAccountOverview;
use App\Agovena\Imports\ImportTargets;
use App\Agovena\Modules\Compatibility\LegacyModuleContributions;
use App\Agovena\Recurring\SubscriptionResources;
use App\Agovena\Webhooks\WebhookEventCatalog;
use Illuminate\Contracts\Foundation\Application;

/**
 * Binds the backup manager and the core registries packages extend: customer account, product capabilities, product providers, price resolvers,
 * dashboard service counts, getting started steps, subscription resources, import targets and webhook events.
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
        $this->app->singleton(ProductProviderRegistry::class);
        $this->app->singleton(ProductPriceResolverRegistry::class);
        $this->app->singleton(ProductCapabilityManager::class);
        $this->app->singleton(ActiveServiceCounts::class, function (): ActiveServiceCounts {
            $registry = new ActiveServiceCounts;
            LegacyModuleContributions::registerActiveServiceCounts($registry);

            return $registry;
        });
        $this->app->singleton(GettingStartedSteps::class, function (): GettingStartedSteps {
            $registry = new GettingStartedSteps;
            LegacyModuleContributions::registerGettingStartedSteps($registry);

            return $registry;
        });
        $this->app->singleton(SubscriptionResources::class, function (): SubscriptionResources {
            $registry = new SubscriptionResources;
            LegacyModuleContributions::registerSubscriptionResources($registry);

            return $registry;
        });
        $this->app->singleton(ImportTargets::class, function (): ImportTargets {
            $registry = new ImportTargets;
            LegacyModuleContributions::registerImportTargets($registry);

            return $registry;
        });
        // Modules without a WebhookEventSource add no events; there is no legacy fallback to read.
        $this->app->singleton(WebhookEventCatalog::class);
    }
}
