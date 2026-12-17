<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orders are history. A paid order is marked paid without a payment attempt; an unpaid one stays
 * pending without a payment record, so a customer cannot pay it from the storefront and no
 * fulfilment (subscriptions, provisioning) ever starts for it. The invoice writer adds the
 * historical payment of a paid invoice.
 */
final class OrderWriter implements RecordWriter
{
    public function entity(): string
    {
        return 'order';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $customer = $context->references->customer($data['customer'] ?? null);
        $status = OrderStatus::tryFrom((string) ($data['status'] ?? ''));
        if ($status === null) {
            throw new InvalidArgumentException('Order status is invalid.');
        }

        $items = [];
        foreach (RecordValues::list($data, 'items', 'Order items', required: true) as $item) {
            $items[] = [
                'product_id' => $context->references->optionalProduct($item['product'] ?? null)?->id,
                'label' => RecordValues::string($item, 'label', 'Order item label'),
                'quantity' => RecordValues::int($item, 'quantity', 'Order item quantity', 1),
                'unit_amount' => RecordValues::int($item, 'unit_amount', 'Order item amount'),
                'options' => self::options(RecordValues::list($item, 'options', 'Order item options')),
            ];
        }

        $order = $this->create(
            $customer,
            RecordValues::string($data, 'number', 'Order number', 64),
            RecordValues::currency($data, 'currency', 'Order currency'),
            $status,
            RecordValues::date($data, 'created_at', 'Order date'),
            $items,
            $context->externalId('order:'.$record->id),
        );

        return new WrittenRecord(Order::class, (int) $order->id);
    }

    /**
     * @param  list<array{product_id: int|null, label: string, quantity: int, unit_amount: int, options: list<array{label: string, value: string}>}>  $items
     * @param  array<string, string|null>  $billing
     */
    public function create(
        Customer $customer,
        string $number,
        string $currency,
        OrderStatus $status,
        ?CarbonInterface $createdAt,
        array $items,
        string $idempotencyKey,
        array $billing = [],
    ): Order {
        if (Order::query()->where('number', $number)->exists()) {
            throw new ImportConflict('order_number', 'An order with this number already exists.');
        }
        $total = 0;
        foreach ($items as $item) {
            $total += $item['quantity'] * $item['unit_amount'];
        }
        $billingColumns = $this->billing($customer, $billing);

        $order = Order::query()->create([
            'number' => $number,
            'status' => $status,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            ...$billingColumns,
            'shipping_same_as_billing' => true,
            'subtotal_amount' => $total,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'payment_fee_amount' => 0,
            'credit_amount' => 0,
            'total_amount' => $total,
            'currency' => $currency,
            'idempotency_key' => 'import:'.$idempotencyKey,
        ]);
        if ($createdAt !== null) {
            $order->forceFill(['created_at' => $createdAt])->saveQuietly();
        }

        foreach ($items as $item) {
            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $item['product_id'],
                'label' => mb_substr($item['label'], 0, 255),
                'quantity' => $item['quantity'],
                'unit_amount' => $item['unit_amount'],
                'line_total_amount' => $item['quantity'] * $item['unit_amount'],
                'currency' => $currency,
                'options_snapshot' => $item['options'] === [] ? null : $item['options'],
            ]);
        }

        return $order;
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $order = Order::query()->find($modelId);
        if ($order === null) {
            return;
        }
        if (! RecordValues::unchangedSince($order, $importedAt)
            || $order->payment()->exists()
            || $order->invoices()->exists()
            || $order->refunds()->exists()
            || $order->creditNotes()->exists()
            || DB::table('subscriptions')->where('order_id', $order->id)->exists()
            || DB::table('shipments')->where('order_id', $order->id)->exists()
            || DB::table('tickets')->where('order_id', $order->id)->exists()) {
            RecordValues::refuse('Order '.$order->number);
        }
        $order->items()->delete();
        $order->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<array{label: string, value: string}>
     */
    public static function options(array $options): array
    {
        $rows = [];
        foreach ($options as $option) {
            $label = RecordValues::optionalString($option, 'label');
            $value = RecordValues::optionalString($option, 'value', 1000);
            if ($label !== null && $value !== null) {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        return $rows;
    }

    /**
     * Billing columns from the record, or the customer's default billing address.
     *
     * @param  array<string, string|null>  $billing
     * @return array<string, string|null>
     */
    private function billing(Customer $customer, array $billing): array
    {
        $address = $customer->addresses()->where('is_default_billing', true)->first();

        return [
            'billing_name' => $billing['name'] ?? $address->name ?? $customer->name,
            'billing_company' => $billing['company'] ?? $address?->company,
            'billing_line1' => $billing['line1'] ?? $address?->line1,
            'billing_line2' => $billing['line2'] ?? $address?->line2,
            'billing_city' => $billing['city'] ?? $address?->city,
            'billing_region' => $billing['region'] ?? $address?->region,
            'billing_postal_code' => $billing['postal_code'] ?? $address?->postal_code,
            'billing_country' => $billing['country'] ?? $address?->country,
            'billing_phone' => $billing['phone'] ?? $address?->phone,
            'shipping_name' => $billing['name'] ?? $address->name ?? $customer->name,
            'shipping_company' => $billing['company'] ?? $address?->company,
            'shipping_line1' => $billing['line1'] ?? $address?->line1,
            'shipping_line2' => $billing['line2'] ?? $address?->line2,
            'shipping_city' => $billing['city'] ?? $address?->city,
            'shipping_region' => $billing['region'] ?? $address?->region,
            'shipping_postal_code' => $billing['postal_code'] ?? $address?->postal_code,
            'shipping_country' => $billing['country'] ?? $address?->country,
            'shipping_phone' => $billing['phone'] ?? $address?->phone,
        ];
    }
}
