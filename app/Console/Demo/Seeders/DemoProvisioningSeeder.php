<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use Agovena\Modules\Provisioning\Enums\ServiceInstanceStatus;
use Agovena\Modules\Provisioning\Models\ServiceInstance;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A placeholder Pterodactyl server and active service instance (provisioning Module). No panel is contacted.
 */
final class DemoProvisioningSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(Customer $customer, Product $product, array $orderData): void
    {
        if (! Schema::hasTable('service_instances')) {
            return;
        }

        $now = now();
        $serverId = DB::table('provisioning_servers')->insertGetId([
            'name' => 'Demo Pterodactyl Panel',
            'provider_key' => 'pterodactyl',
            'settings' => json_encode([
                'panel_url' => 'https://panel.demo.invalid',
                'mode' => 'demo',
                'calls_enabled' => false,
                'note' => 'Placeholder server only. No API credential is configured.',
            ], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        ServiceInstance::query()->create([
            'number' => 'SVC-DEMO-MC-001',
            'order_id' => $orderData['order']->id,
            'order_item_id' => $orderData['item']->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'status' => ServiceInstanceStatus::Active,
            'provider_key' => 'pterodactyl',
            'provisioning_server_id' => $serverId,
            'external_ref' => 'demo-minecraft-server-001',
            'meta' => [
                'mode' => 'demo',
                'panel_url' => 'https://panel.demo.invalid',
                'go_to_server_url' => 'https://panel.demo.invalid/server/demo-minecraft-server-001',
                'server_name' => 'Agovena Demo Survival',
                'calls_enabled' => false,
            ],
            'server_settings_snapshot' => [
                'panel_url' => 'https://panel.demo.invalid',
                'node' => 'demo-node-1',
            ],
            'provider_settings_snapshot' => [
                'provider_key' => 'pterodactyl',
                'mode' => 'demo',
                'calls_enabled' => false,
            ],
            'provisioning_at' => $now->copy()->subDays(2),
            'activated_at' => $now->copy()->subDay(),
        ]);
    }
}
