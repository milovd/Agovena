<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;

/**
 * What happened after payment for each demo order, per selling intent, in a fixed order.
 */
final class DemoFulfilmentSeeder
{
    public function __construct(
        private readonly DemoShipmentSeeder $shipment,
        private readonly DemoProvisioningSeeder $provisioning,
        private readonly DemoDomainSeeder $domain,
        private readonly DemoDownloadSeeder $download,
        private readonly DemoLicenseSeeder $license,
        private readonly DemoEventSeeder $event,
    ) {}

    /**
     * @param  array{categories: array<string, Category>, products: array<string, Product>}  $catalog
     * @param  array<string, array{order: Order, item: OrderItem}>  $orders
     */
    public function seed(Customer $customer, array $catalog, array $orders): void
    {
        $this->shipment->seed($orders['physical']);
        if (isset($orders['minecraft'])) {
            $this->provisioning->seed($customer, $catalog['products']['minecraft'], $orders['minecraft']);
        }
        if (isset($orders['domain'])) {
            $this->domain->seed($customer, $catalog['products']['domain'], $orders['domain']);
        }
        $this->download->seed($customer, $catalog['products']['download'], $orders['download']);
        $this->license->seed($customer, $catalog['products']['license'], $orders['license']);
        $this->event->seed($customer, $catalog['products']['event'], $orders['event']);
    }
}
