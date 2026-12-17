<?php

declare(strict_types=1);

namespace App\Console\Demo\Seeders;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * One paid order per demo product, plus a failed and an unpaid order, each with payment and invoice.
 */
final class DemoOrderSeeder
{
    /**
     * @param  array{categories: array<string, Category>, products: array<string, Product>}  $catalog
     * @return array<string, array{order: Order, item: OrderItem}>
     */
    public function seed(Customer $customer, array $catalog): array
    {
        $snapshots = [
            'minecraft' => [
                ['key' => 'memory', 'label' => 'Memory', 'value' => '8gb', 'display' => '8 GB'],
                ['key' => 'region', 'label' => 'Server region', 'value' => 'eu-central', 'display' => 'EU Central'],
            ],
            'domain' => [
                ['key' => 'domain_name', 'label' => 'Domain name', 'value' => 'demo.agovena.test', 'display' => 'demo.agovena.test'],
                ['key' => 'dns_management', 'label' => 'Include DNS zone management', 'value' => true, 'display' => 'Yes'],
            ],
            'physical' => [
                ['key' => 'size', 'label' => 'Size', 'value' => 'm', 'display' => 'Medium'],
                ['key' => 'color', 'label' => 'Color', 'value' => 'ink', 'display' => 'Ink black'],
            ],
            'download' => [
                ['key' => 'edition', 'label' => 'Edition', 'value' => 'annotated', 'display' => 'Annotated script'],
            ],
            'license' => [
                ['key' => 'seats', 'label' => 'Seats', 'value' => '5', 'display' => '5 seats'],
                ['key' => 'support', 'label' => 'Include priority support', 'value' => true, 'display' => 'Yes'],
            ],
            'event' => [
                ['key' => 'ticket_tier', 'label' => 'Ticket tier', 'value' => 'front-row', 'display' => 'Front row'],
            ],
        ];

        $orders = [];
        $orderNumber = 1001;
        foreach ($snapshots as $key => $options) {
            $number = 'DEMO-'.$orderNumber++;
            if (! isset($catalog['products'][$key])) {
                continue;
            }

            $orders[$key] = $this->createOrder(
                $customer,
                $catalog['products'][$key],
                $options,
                $number,
                OrderStatus::Paid->value,
                PaymentStatus::Paid->value,
                InvoiceStatus::Paid->value,
            );
        }

        if (isset($catalog['products']['minecraft'])) {
            $orders['failed'] = $this->createOrder(
                $customer,
                $catalog['products']['minecraft'],
                $snapshots['minecraft'],
                'DEMO-FAILED-1007',
                OrderStatus::Cancelled->value,
                PaymentStatus::Failed->value,
                InvoiceStatus::Issued->value,
            );
        }
        if (isset($catalog['products']['domain'])) {
            $orders['unpaid'] = $this->createOrder(
                $customer,
                $catalog['products']['domain'],
                $snapshots['domain'],
                'DEMO-UNPAID-1008',
                OrderStatus::Pending->value,
                PaymentStatus::Pending->value,
                InvoiceStatus::Issued->value,
            );
        }

        return $orders;
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return array{order: Order, item: OrderItem}
     */
    private function createOrder(
        Customer $customer,
        Product $product,
        array $options,
        string $number,
        string $orderStatus,
        string $paymentStatus,
        string $invoiceStatus,
    ): array {
        $shippingAmount = $product->slug === 'agovena-essential-tee' ? 499 : 0;
        $total = $product->price_amount + $shippingAmount;
        $now = now();

        $order = Order::query()->create([
            'number' => $number,
            'status' => $orderStatus,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_id' => $customer->id,
            'billing_name' => $customer->name,
            'billing_line1' => 'Demo Street 1',
            'billing_city' => 'Brussels',
            'billing_postal_code' => '1000',
            'billing_country' => 'BE',
            'billing_phone' => '+32 2 000 00 00',
            'shipping_name' => $customer->name,
            'shipping_line1' => 'Demo Street 1',
            'shipping_city' => 'Brussels',
            'shipping_postal_code' => '1000',
            'shipping_country' => 'BE',
            'shipping_phone' => '+32 2 000 00 00',
            'shipping_same_as_billing' => true,
            'subtotal_amount' => $product->price_amount,
            'shipping_amount' => $shippingAmount,
            'shipping_method_label' => $shippingAmount > 0 ? 'Demo parcel delivery' : null,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'payment_fee_amount' => 0,
            'credit_amount' => 0,
            'total_amount' => $total,
            'currency' => 'EUR',
            'due_at' => $invoiceStatus === InvoiceStatus::Issued->value ? $now->copy()->addDays(14) : null,
            'custom_properties_snapshot' => [],
        ]);

        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'label' => $product->name,
            'quantity' => 1,
            'unit_amount' => $product->price_amount,
            'line_total_amount' => $product->price_amount,
            'currency' => 'EUR',
            'options_snapshot' => $options,
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'amount' => $total,
            'currency' => 'EUR',
            'method' => 'manual',
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === PaymentStatus::Paid->value ? $now : null,
            'reference' => 'DEMO-'.$paymentStatus.'-'.$number,
        ]);

        $invoice = Invoice::query()->create([
            'number' => 'INV-'.$number,
            'status' => $invoiceStatus,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'billing_name' => $customer->name,
            'billing_line1' => 'Demo Street 1',
            'billing_city' => 'Brussels',
            'billing_postal_code' => '1000',
            'billing_country' => 'BE',
            'merchant_name' => 'Agovena Demo Store',
            'merchant_address' => 'Demo environment only',
            'issued_at' => $now->toDateString(),
            'due_at' => $invoiceStatus === InvoiceStatus::Issued->value ? $now->copy()->addDays(14)->toDateString() : null,
            'subtotal_amount' => $product->price_amount,
            'tax_amount' => 0,
            'total_amount' => $total,
            'currency' => 'EUR',
            'paid_at' => $invoiceStatus === InvoiceStatus::Paid->value ? $now : null,
        ]);

        DB::table('invoice_items')->insert([
            'invoice_id' => $invoice->id,
            'label' => $product->name,
            'quantity' => 1,
            'unit_amount' => $product->price_amount,
            'line_total_amount' => $product->price_amount,
            'currency' => 'EUR',
            'kind' => 'product',
            'options_snapshot' => json_encode($options, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return ['order' => $order, 'item' => $item];
    }
}
