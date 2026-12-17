<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Agovena\Physical\Enums\ShippingMethodType;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A demo shipping zone, method and delivered shipment with synthetic tracking for the physical order.
 */
final class DemoShipmentSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(array $orderData): void
    {
        if (! Schema::hasTable('shipments')) {
            return;
        }

        $now = now();
        $zoneId = DB::table('shipping_zones')->insertGetId([
            'name' => 'Demo Belgium',
            'countries' => json_encode(['BE'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'sort' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $methodId = DB::table('shipping_methods')->insertGetId([
            'name' => 'Demo parcel delivery',
            'code' => 'demo-parcel',
            'type' => ShippingMethodType::Zone->value,
            'zone_id' => $zoneId,
            'config' => json_encode(['amount' => 499], JSON_THROW_ON_ERROR),
            'currency' => 'EUR',
            'is_active' => true,
            'sort' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $shipmentId = DB::table('shipments')->insertGetId([
            'order_id' => $orderData['order']->id,
            'status' => 'delivered',
            'shipping_method_id' => $methodId,
            'shipping_method_label' => 'Demo parcel delivery',
            'shipping_amount' => 499,
            'currency' => 'EUR',
            'carrier_name' => 'Demo Parcel Carrier',
            'tracking_number' => 'DEMO-TRACK-0001',
            'tracking_url' => 'https://tracking.demo.invalid/DEMO-TRACK-0001',
            'shipped_at' => $now->copy()->subDays(3),
            'delivered_at' => $now->copy()->subDay(),
            'notes' => 'Synthetic tracking data. No carrier request was made.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('shipment_items')->insert([
            'shipment_id' => $shipmentId,
            'order_item_id' => $orderData['item']->id,
            'quantity' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
