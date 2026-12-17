<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use Agovena\Modules\DigitalDelivery\Models\DigitalSecretDelivery;
use Agovena\Modules\DigitalDelivery\Models\DigitalSecretItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\Schema;

/**
 * An allocated demo license and its delivery to the customer (digital-delivery Module).
 */
final class DemoLicenseSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(Customer $customer, Product $product, array $orderData): void
    {
        if (! Schema::hasTable('digital_secret_items')) {
            return;
        }

        $demoLicense = 'DEMO-LICENSE-NOT-A-REAL-KEY-001';
        $item = new DigitalSecretItem;
        $item->forceFill([
            'product_id' => $product->id,
            'value_fingerprint' => DigitalSecretItem::fingerprint($demoLicense),
            'label' => 'Demo license for Agovena Pro License',
            'status' => DigitalSecretItem::STATUS_ALLOCATED,
            'allocated_at' => now()->subDay(),
        ]);
        $item->setPlainValue($demoLicense);
        $item->save();

        $delivery = new DigitalSecretDelivery;
        $delivery->forceFill([
            'order_id' => $orderData['order']->id,
            'order_item_id' => $orderData['item']->id,
            'product_id' => $product->id,
            'digital_secret_item_id' => $item->id,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'source' => DigitalSecretDelivery::SOURCE_POOL,
            'status' => DigitalSecretDelivery::STATUS_DELIVERED,
            'granted_at' => now()->subDay(),
        ]);
        $delivery->setPlainValue($demoLicense);
        $delivery->save();
    }
}
