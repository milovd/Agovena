<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Checkout\NullShippingQuoteResolver;
use App\Agovena\Checkout\ShippingQuoteResolver;
use App\Agovena\Extensions\ExtensionConfigurationStatus;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Extensions\RuntimeRegistry;
use App\Agovena\Fulfillment\NullOrderFulfillmentPresenter;
use App\Agovena\Fulfillment\OrderFulfillmentPresenter;
use App\Agovena\Imports\Sources\ImportSources;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\ComposerRunner;
use App\Agovena\Packages\GitMonorepoCheckout;
use App\Agovena\Packages\LockedMigrator;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\PackageMigrationRunner;
use App\Agovena\Packages\ProcessComposerRunner;
use App\Agovena\Payments\AvailablePaymentMethods;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Physical\ModuleShippingQuoteResolver;
use App\Agovena\Physical\ShippingOrderFulfillmentPresenter;
use App\Agovena\Provisioning\ProvisionerRegistry;
use App\Agovena\Provisioning\ProvisioningServerConfiguration;
use App\Agovena\Shipping\ShippingCarrierRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Migrations\Migrator;

/**
 * Binds the module and extension managers, package tooling, provider registries and the shipping and fulfillment defaults.
 */
final class PackageBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->singleton(ModuleManager::class);
        $this->app->singleton(PackageMigrationRunner::class);
        $this->app->extend('migrator', static function (Migrator $migrator, $app): LockedMigrator {
            return new LockedMigrator($migrator->getRepository(), $app['db'], $app['files'], $app['events']);
        });
        $this->app->singleton(ComposerRunner::class, ProcessComposerRunner::class);
        $this->app->singleton(MonorepoCheckout::class, GitMonorepoCheckout::class);
        $this->app->singleton(ExtensionSettingsRepository::class);
        $this->app->singleton(RuntimeRegistry::class);
        $this->app->singleton(ImportSources::class, static function ($app): ImportSources {
            $sources = new ImportSources;
            $app->make(RuntimeRegistry::class)->register($sources);

            return $sources;
        });
        $this->app->singleton(PaymentGatewayRegistry::class);
        $this->app->scoped(AvailablePaymentMethods::class);
        $this->app->singleton(ProvisionerRegistry::class);
        $this->app->singleton(ShippingCarrierRegistry::class);
        $this->app->singleton(ExtensionManager::class);
        $this->app->scoped(ExtensionConfigurationStatus::class);
        $this->app->scoped(ProvisioningServerConfiguration::class);
        $this->app->singleton(ShippingQuoteResolver::class, NullShippingQuoteResolver::class);
        $this->app->singleton(OrderFulfillmentPresenter::class, NullOrderFulfillmentPresenter::class);
        $this->app->singleton(ShippingQuoteResolver::class, ModuleShippingQuoteResolver::class);
        $this->app->singleton(OrderFulfillmentPresenter::class, ShippingOrderFulfillmentPresenter::class);
    }
}
