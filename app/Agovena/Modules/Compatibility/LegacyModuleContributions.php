<?php

declare(strict_types=1);

namespace App\Agovena\Modules\Compatibility;

use App\Agovena\Admin\ActiveServiceCounts;
use App\Agovena\Admin\Contracts\ActiveServiceCountSource;
use App\Agovena\Admin\Contracts\GettingStartedStepSource;
use App\Agovena\Admin\GettingStartedItem;
use App\Agovena\Admin\GettingStartedSteps;
use App\Agovena\Imports\Contracts\ImportTarget;
use App\Agovena\Imports\ImportCandidate;
use App\Agovena\Imports\ImportReferences;
use App\Agovena\Imports\ImportTargets;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Recurring\Contracts\SubscriptionResourceSource;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionResources;
use App\Agovena\Security\SensitiveDataRedactor;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * The one place Core names Provisioning, Downloads and Digital Delivery tables and classes. It
 * keeps releases of those Modules that predate the Core contribution registries working: their
 * dashboard count, getting started steps and subscription services are read from their tables,
 * and service instances are imported and rolled back through Provisioning's model, as fallbacks.
 * Each fallback steps aside once its Module registers a source or target of its own. Remove
 * this class once Core requires Module versions that register them: Provisioning 1.1.6,
 * Downloads 1.1.4 and Digital Delivery 1.1.5.
 */
final class LegacyModuleContributions
{
    public const PROVISIONING_SERVICE_INSTANCE = 'Agovena\\Modules\\Provisioning\\Models\\ServiceInstance';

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

    /**
     * Released Provisioning Modules have no import target. This imports and rolls back their
     * service instances exactly as Core did before the registry: the import needs the Module
     * enabled, the rollback only needs its model class.
     */
    public static function registerImportTargets(ImportTargets $registry): void
    {
        $registry->registerFallback(new class implements ImportTarget
        {
            public function moduleId(): string
            {
                return 'provisioning';
            }

            public function entities(): array
            {
                return ['service_instance', 'service'];
            }

            public function create(ImportCandidate $candidate, ImportReferences $references): array
            {
                $serviceClass = LegacyModuleContributions::PROVISIONING_SERVICE_INSTANCE;
                if (! app(ModuleManager::class)->isEnabled('provisioning') || ! class_exists($serviceClass) || ! $this->isModelClass($serviceClass)) {
                    throw new InvalidArgumentException('The provisioning module must be enabled before importing service instances.');
                }

                return DB::transaction(function () use ($candidate, $references, $serviceClass): array {
                    $customer = $references->customer($candidate);
                    $order = $references->optionalOrder($candidate);
                    if ($order !== null && (int) $order->customer_id !== (int) $customer->id) {
                        throw new InvalidArgumentException('Imported service customer does not match its order.');
                    }
                    $product = $references->optionalProduct($candidate);
                    $status = strtolower(trim((string) ($candidate->payload['status'] ?? 'pending')));
                    if (! in_array($status, ['pending', 'provisioning', 'active', 'suspended', 'terminated', 'failed', 'manual_review'], true)) {
                        throw new InvalidArgumentException('Service instance status is invalid.');
                    }
                    $subscriptionId = null;
                    $subscriptionExternalId = trim((string) ($candidate->payload['subscription_external_id'] ?? ''));
                    if ($subscriptionExternalId !== '') {
                        $subscriptionId = $references->importedModelId($candidate, $subscriptionExternalId, Subscription::class);
                        $subscription = Subscription::query()->find($subscriptionId);
                        if ($subscription === null) {
                            throw new InvalidArgumentException('Imported subscription mapping is unavailable.');
                        }
                        if ((int) $subscription->getAttribute('customer_id') !== (int) $customer->id) {
                            throw new InvalidArgumentException('Imported service subscription customer does not match the service customer.');
                        }
                        if ($product === null || (int) $subscription->getAttribute('product_id') !== (int) $product->id) {
                            throw new InvalidArgumentException('Imported service subscription product does not match the service product.');
                        }
                    }
                    $number = trim((string) ($candidate->payload['number'] ?? ''));
                    if ($number === '') {
                        $number = 'IMP-SVC-'.strtoupper(substr(hash('sha256', $candidate->externalId), 0, 16));
                    }
                    if (DB::table('service_instances')->where('number', $number)->exists()) {
                        throw new InvalidArgumentException('Imported service instance number already exists.');
                    }
                    $model = $this->resolve($serviceClass);
                    if (! $model instanceof Model) {
                        throw new InvalidArgumentException('The provisioning provider is invalid.');
                    }
                    $model->fill([
                        'number' => $number,
                        'order_id' => $order?->id,
                        'order_item_id' => null,
                        'product_id' => $product?->id,
                        'customer_id' => $customer->id,
                        'customer_email' => $customer->email,
                        'customer_name' => $customer->name,
                        'subscription_id' => $subscriptionId,
                        'status' => $status,
                        'provider_key' => trim((string) ($candidate->payload['provider_key'] ?? '')) ?: null,
                        'external_ref' => trim((string) ($candidate->payload['external_ref'] ?? '')) ?: null,
                        'meta' => SensitiveDataRedactor::redact(
                            $references->jsonObject($candidate->payload['meta_json'] ?? null, 'Service metadata'),
                        ),
                    ]);
                    $model->save();

                    return [get_class($model), (int) $model->getKey()];
                });
            }

            public function rollsBack(string $modelType): bool
            {
                return $modelType === LegacyModuleContributions::PROVISIONING_SERVICE_INSTANCE && class_exists($modelType);
            }

            /*
             * The Module's class is only known at runtime: these take a plain string so the
             * checks hold for whatever Provisioning release is installed.
             */
            private function isModelClass(string $class): bool
            {
                return is_a($class, Model::class, true);
            }

            private function resolve(string $class): mixed
            {
                return app($class);
            }

            public function rollback(string $modelType, int $id): void
            {
                $serviceClass = LegacyModuleContributions::PROVISIONING_SERVICE_INSTANCE;
                $service = $serviceClass::query()->lockForUpdate()->find($id);
                if ($service === null) {
                    return;
                }

                $status = $service->getAttribute('status');
                $statusValue = $status instanceof BackedEnum ? $status->value : (string) $status;
                if (
                    $statusValue !== 'pending'
                    || $service->getAttribute('order_id') !== null
                    || $service->getAttribute('order_item_id') !== null
                    || $service->getAttribute('subscription_id') !== null
                    || $service->getAttribute('external_ref') !== null
                    || $service->getAttribute('provisioning_server_id') !== null
                    || $service->getAttribute('provisioning_at') !== null
                    || $service->getAttribute('activated_at') !== null
                    || $service->getAttribute('suspended_at') !== null
                    || $service->getAttribute('terminated_at') !== null
                    || $service->getAttribute('failed_at') !== null
                    || $service->getAttribute('failure_message') !== null
                    || ($service->getAttribute('customer_id') !== null && ! $service->customer()->exists())
                    || ($service->getAttribute('product_id') !== null && ! $service->product()->exists())
                ) {
                    throw new RuntimeException('Imported service instance has dependencies or lifecycle history and cannot be rolled back safely.');
                }

                $service->delete();
            }
        });
    }
}
