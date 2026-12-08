<?php

declare(strict_types=1);

namespace App\Providers;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\InMemoryAdminRegistrar;
use App\Agovena\Availability\AvailabilityCapability;
use App\Agovena\Availability\AvailabilityServiceProvider;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Catalog\Pricing\ProductPriceResolverRegistry;
use App\Agovena\Customer\CustomerAccountNav;
use App\Agovena\Customer\CustomerAccountOverview;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Mail\ApplyMailSettings;
use App\Agovena\Modules\ModuleContext;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Physical\PhysicalCapability;
use App\Agovena\Physical\PhysicalServiceProvider;
use App\Agovena\Recurring\RecurringCapability;
use App\Agovena\Recurring\RecurringServiceProvider;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeSurface;
use App\Agovena\Theme\ThemeViews;
use App\Models\User;
use App\Providers\Agovena\CheckoutBindings;
use App\Providers\Agovena\CoreAdminNavigation;
use App\Providers\Agovena\CoreDashboardWidgets;
use App\Providers\Agovena\CoreEventListeners;
use App\Providers\Agovena\CorePermissions;
use App\Providers\Agovena\CoreRegistryBindings;
use App\Providers\Agovena\CoreServiceBindings;
use App\Providers\Agovena\CoreSettings;
use App\Providers\Agovena\CoreViewComposers;
use App\Providers\Agovena\InstallationBindings;
use App\Providers\Agovena\PackageBindings;
use App\Providers\Agovena\ThemeBindings;
use App\Providers\Agovena\ThemePreviewDirectives;
use App\Queue\AfterCommitFailoverConnector;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AgovenaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdminRegistrar::class, InMemoryAdminRegistrar::class);
        $this->app->register(AvailabilityServiceProvider::class);
        $this->app->register(PhysicalServiceProvider::class);
        $this->app->register(RecurringServiceProvider::class);
        (new CoreRegistryBindings($this->app))->register();
        (new PackageBindings($this->app))->register();
        (new ThemeBindings($this->app))->register();
        (new CoreServiceBindings($this->app))->register();
        (new InstallationBindings($this->app))->register();
        (new CheckoutBindings($this->app))->register();

        $this->mergeConfigFrom(__DIR__.'/../../config/agovena.php', 'agovena');
    }

    public function boot(): void
    {
        Queue::extend('after_commit_failover', fn (): AfterCommitFailoverConnector => new AfterCommitFailoverConnector(
            $this->app->make('queue'),
            $this->app->make('events'),
        ));

        Gate::before(static function (User $user, string $ability): ?bool {
            if ($ability !== 'customers.view') {
                return null;
            }

            return $user->hasPermissionTo('customers.view', User::GUARD)
                || $user->hasPermissionTo('users.view', User::GUARD);
        });

        (new ThemePreviewDirectives)->register();

        (new CoreEventListeners)->register();

        $this->app->make(ApplyMailSettings::class)();

        /** @var AdminRegistrar $admin */
        $admin = $this->app->make(AdminRegistrar::class);

        (new CoreAdminNavigation)->register($admin);
        (new CorePermissions)->register($admin);
        (new CoreSettings)->register($admin);
        (new CoreDashboardWidgets)->register($admin);

        // Feature tests rebuild the schema after the application boots. Persistent
        // databases still contain the previous test's enabled packages at this
        // point; booting them here would bind real provider clients before fakes.
        $context = new ModuleContext(
            $this->app->make(AdminRegistrar::class),
            $this->app->make(ProductCapabilityRegistry::class),
            $this->app->make(ProductPriceResolverRegistry::class),
            $this->app->make(CustomerAccountNav::class),
            $this->app->make(CustomerAccountOverview::class),
            $this->app->make('events'),
            'core',
        );
        $this->app->make(AvailabilityCapability::class)->register($context);
        $this->app->make(PhysicalCapability::class)->register($context);
        $this->app->make(RecurringCapability::class)->register($context);

        if (! $this->app->runningUnitTests()) {
            $this->app->make(ModuleManager::class)->bootEnabled();
            $this->app->make(ExtensionManager::class)->bootEnabled();
        }

        $themes = $this->app->make(ThemeManager::class);
        $theme = $themes->active();
        $this->app->make(ThemeViews::class)->register($theme);

        $adminTheme = $themes->themeFor(ThemeSurface::Admin);
        View::prependLocation($adminTheme->viewsPath);

        (new CoreViewComposers($this->app))->register();
    }
}
