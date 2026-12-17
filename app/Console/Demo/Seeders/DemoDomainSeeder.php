<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use Agovena\Modules\Domains\Enums\DomainRegistrationStatus;
use Agovena\Modules\Domains\Models\DomainRegistration;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\Schema;

/**
 * An active registration of the reserved demo domain with a DNS zone (domains Module). No registrar is contacted.
 */
final class DemoDomainSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(Customer $customer, Product $product, array $orderData): void
    {
        if (! Schema::hasTable('domain_registrations')) {
            return;
        }

        $now = now();
        DomainRegistration::query()->create([
            'number' => 'DOM-DEMO-001',
            'order_id' => $orderData['order']->id,
            'order_item_id' => $orderData['item']->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'unit_index' => 1,
            'domain_name' => 'demo.agovena.test',
            'status' => DomainRegistrationStatus::Active,
            'provider_key' => 'demo-registrar',
            'registrar_key' => 'demo-registrar',
            'dns_provider_key' => 'demo-dns',
            'provider_reference' => 'demo-domain-reference-001',
            'auto_renew' => true,
            'meta' => [
                'mode' => 'demo',
                'calls_enabled' => false,
                'dns_zone' => [
                    'zone_reference' => 'demo-zone-001',
                    'nameservers' => ['ns1.demo.invalid', 'ns2.demo.invalid'],
                    'status' => 'ready',
                    'records' => [
                        ['type' => 'A', 'name' => '@', 'content' => '192.0.2.10', 'ttl' => 300],
                        ['type' => 'CNAME', 'name' => 'www', 'content' => 'demo.agovena.invalid', 'ttl' => 300],
                    ],
                ],
                'dns_records' => [
                    ['id' => 'demo-record-a', 'type' => 'A', 'name' => '@', 'content' => '192.0.2.10', 'ttl' => 300, 'proxied' => false],
                    ['id' => 'demo-record-cname', 'type' => 'CNAME', 'name' => 'www', 'content' => 'demo.agovena.invalid', 'ttl' => 300, 'proxied' => false],
                ],
            ],
            'registered_at' => $now->copy()->subDay(),
            'expires_at' => $now->copy()->addYear(),
        ]);
    }
}
