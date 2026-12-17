<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use Agovena\Modules\Digital\Models\DigitalAsset;
use Agovena\Modules\Digital\Models\DigitalEntitlement;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The demo Python script as a downloadable asset and the customer entitlement to it (downloads Module).
 */
final class DemoDownloadSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(Customer $customer, Product $product, array $orderData): void
    {
        if (! Schema::hasTable('digital_assets')) {
            return;
        }

        Storage::disk('local')->put('demo/downloads/agovena_automation_starter.py', $this->demoPythonScript());
        $asset = DigitalAsset::query()->create([
            'product_id' => $product->id,
            'label' => 'Agovena Automation Starter Python script',
            'disk' => 'local',
            'path' => 'demo/downloads/agovena_automation_starter.py',
            'filename' => 'agovena_automation_starter.py',
            'download_limit' => 5,
            'is_active' => true,
        ]);

        DigitalEntitlement::query()->create([
            'order_id' => $orderData['order']->id,
            'order_item_id' => $orderData['item']->id,
            'product_id' => $product->id,
            'digital_asset_id' => $asset->id,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'token' => hash('sha256', 'agovena-demo-download-'.$orderData['order']->number),
            'download_limit' => 5,
            'download_count' => 1,
            'granted_at' => now()->subDay(),
        ]);
    }

    private function demoPythonScript(): string
    {
        return <<<'PY'
"""Agovena demo download: a safe local automation starter."""

from datetime import datetime, timezone


def build_status_message(service_name: str) -> str:
    timestamp = datetime.now(timezone.utc).isoformat()
    return f"{service_name}: demo status generated at {timestamp}"


if __name__ == "__main__":
    print(build_status_message("Agovena demo service"))
PY;
    }
}
