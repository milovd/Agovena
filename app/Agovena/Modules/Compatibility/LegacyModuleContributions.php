<?php

declare(strict_types=1);

namespace App\Agovena\Modules\Compatibility;

use App\Agovena\Admin\ActiveServiceCounts;
use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Agovena\Admin\Contracts\GettingStartedStepSource;
use App\Agovena\Admin\GettingStartedItem;
use App\Agovena\Admin\GettingStartedSteps;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Recurring\Contracts\SubscriptionResourceSource;
use App\Agovena\Recurring\SubscriptionResources;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The one place Core names Provisioning, Downloads and Digital Delivery tables. It keeps
 * releases of those Modules that predate the Core contribution registries working: their
 * dashboard count, getting started steps and subscription services are read from their
 * tables as fallbacks, and each fallback steps aside once its Module registers a source of
 * its own. Remove this class once Core requires Module versions that register them.
 */
final class LegacyModuleContributions
{
    public const PROVISIONING_POSITION = 100;

    public const DOWNLOADS_POSITION = 200;

    public const DIGITAL_DELIVERY_POSITION = 300;

    public static function registerActiveServiceCounts(ActiveServiceCounts $registry): void
    {
        $registry->registerFallback(new class implements ActiveServiceCountSource
        {
            public function moduleId(): string
            {
                return 'provisioning';
            }

            public function count(): ?int
            {
                return app(ModuleManager::class)->isEnabled('provisioning') && Schema::hasTable('service_instances')
                    ? DB::table('service_instances')->where('status', 'active')->count()
                    : null;
            }

            public function href(?User $user): ?string
            {
                return $user?->can('provisioning.view') ? route('admin.provisioning.index') : null;
            }
        });
    }

    public static function registerGettingStartedSteps(GettingStartedSteps $registry): void
    {
        $registry->registerFallback(new class implements GettingStartedStepSource
        {
            public function moduleId(): string
            {
                return 'provisioning';
            }

            public function position(): int
            {
                return LegacyModuleContributions::PROVISIONING_POSITION;
            }

            public function item(): ?GettingStartedItem
            {
                if (! app(ModuleManager::class)->isEnabled('provisioning')) {
                    return null;
                }

                return new GettingStartedItem(
                    id: 'provisioning',
                    labelKey: 'admin.dashboard.getting_started.provisioning',
                    href: Route::has('admin.provisioning.servers')
                        ? route('admin.provisioning.servers')
                        : route('admin.extensions.index'),
                    done: Schema::hasTable('provisioning_servers')
                        && DB::table('provisioning_servers')->where('is_active', true)->exists(),
                    descriptionKey: 'admin.dashboard.getting_started.provisioning_description',
                );
            }
        });

        $registry->registerFallback(new class implements GettingStartedStepSource
        {
            public function moduleId(): string
            {
                return 'downloads';
            }

            public function position(): int
            {
                return LegacyModuleContributions::DOWNLOADS_POSITION;
            }

            public function item(): ?GettingStartedItem
            {
                if (! app(ModuleManager::class)->isEnabled('downloads')) {
                    return null;
                }

                return new GettingStartedItem(
                    id: 'downloads',
                    labelKey: 'admin.dashboard.getting_started.downloads',
                    href: Route::has('admin.digital.assets')
                        ? route('admin.digital.assets')
                        : route('admin.modules.index'),
                    done: Schema::hasTable('digital_assets') && DB::table('digital_assets')->exists(),
                    descriptionKey: 'admin.dashboard.getting_started.downloads_description',
                );
            }
        });

        $registry->registerFallback(new class implements GettingStartedStepSource
        {
            public function moduleId(): string
            {
                return 'digital-delivery';
            }

            public function position(): int
            {
                return LegacyModuleContributions::DIGITAL_DELIVERY_POSITION;
            }

            public function item(): ?GettingStartedItem
            {
                if (! app(ModuleManager::class)->isEnabled('digital-delivery')) {
                    return null;
                }

                return new GettingStartedItem(
                    id: 'digital_delivery',
                    labelKey: 'admin.dashboard.getting_started.digital_delivery',
                    href: Route::has('admin.digital-delivery.secrets')
                        ? route('admin.digital-delivery.secrets')
                        : route('admin.modules.index'),
                    done: Schema::hasTable('digital_secret_items') && DB::table('digital_secret_items')->exists(),
                    descriptionKey: 'admin.dashboard.getting_started.digital_delivery_description',
                );
            }
        });
    }

    /**
     * Released Provisioning Modules keep their services in service_instances. Like Core before
     * the registry, this reads the table whenever it exists, also while the Module is disabled.
     */
    public static function registerSubscriptionResources(SubscriptionResources $registry): void
    {
        $registry->registerFallback(new class implements SubscriptionResourceSource
        {
            public function moduleId(): string
            {
                return 'provisioning';
            }

            public function linkOrderItem(int $subscriptionId, int $orderItemId): void
            {
                if (! Schema::hasTable('service_instances')) {
                    return;
                }

                DB::table('service_instances')
                    ->where('order_item_id', $orderItemId)
                    ->whereNull('subscription_id')
                    ->update([
                        'subscription_id' => $subscriptionId,
                        'updated_at' => now(),
                    ]);
            }

            public function forSubscription(int $subscriptionId): Collection
            {
                if (! Schema::hasTable('service_instances')) {
                    return collect();
                }

                return DB::table('service_instances')
                    ->where('subscription_id', $subscriptionId)
                    ->orderByDesc('id')
                    ->get(['id', 'number', 'status', 'product_id']);
            }
        });
    }
}
