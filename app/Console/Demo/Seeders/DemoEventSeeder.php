<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use Agovena\Modules\Events\Models\EventTicket;
use Agovena\Modules\Events\Models\EventTicketType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A demo concert with one performance, a ticket type and an issued ticket (events Module).
 */
final class DemoEventSeeder
{
    /** @param array{order: Order, item: OrderItem} $orderData */
    public function seed(Customer $customer, Product $product, array $orderData): void
    {
        if (! Schema::hasTable('events')) {
            return;
        }

        $now = now();
        $eventId = DB::table('events')->insertGetId([
            'name' => 'Concert Demo',
            'slug' => 'agovena-launch-night',
            'description' => 'A fictional concert example for the Agovena demo catalog. This is not a real event.',
            'status' => 'published',
            'venue' => 'Demo Venue',
            'starts_at' => $now->copy()->addMonth()->setTime(19, 30),
            'ends_at' => $now->copy()->addMonth()->setTime(23, 30),
            'sales_starts_at' => $now->copy()->subMonth(),
            'sales_ends_at' => $now->copy()->addWeeks(3),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $performanceId = DB::table('event_performances')->insertGetId([
            'event_id' => $eventId,
            'starts_at' => $now->copy()->addMonth()->setTime(20, 0),
            'ends_at' => $now->copy()->addMonth()->setTime(23, 0),
            'capacity' => 600,
            'venue' => 'The Foundry, Brussels',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ticketType = EventTicketType::query()->create([
            'event_id' => $eventId,
            'performance_id' => $performanceId,
            'product_id' => $product->id,
            'name' => 'Front row',
            'capacity' => 120,
        ]);

        EventTicket::query()->create([
            'number' => 'TKT-DEMO-0001',
            'token' => hash('sha256', 'agovena-demo-ticket-'.$orderData['order']->number),
            'event_id' => $eventId,
            'performance_id' => $performanceId,
            'ticket_type_id' => $ticketType->id,
            'product_id' => $product->id,
            'order_id' => $orderData['order']->id,
            'order_item_id' => $orderData['item']->id,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'status' => 'issued',
        ]);
    }
}
