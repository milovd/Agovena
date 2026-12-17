<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Agovena\Recurring\Models\Subscription;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;

/**
 * Builds the raw data of Core webhook events from models. The publisher keeps only the fields
 * the event declares, so a key added here without a schema field is never sent.
 */
final class WebhookPayloads
{
    /** @return array<string, mixed> */
    public static function order(Order $order): array
    {
        $order->loadMissing('payment');

        return [
            'order_id' => $order->id,
            'order_number' => $order->number,
            'status' => $order->status->value,
            'payment_status' => $order->payment?->status->value,
            'total' => $order->total_amount,
            'currency' => $order->currency,
            'item_count' => (int) $order->items()->sum('quantity'),
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
        ];
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $invoice): array
    {
        return [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->number,
            'order_id' => $invoice->order_id,
            'status' => $invoice->status->value,
            'total' => $invoice->total_amount,
            'currency' => $invoice->currency,
            'due_date' => $invoice->due_at,
            'customer_id' => $invoice->customer_id,
            'customer_name' => $invoice->customer_name,
            'customer_email' => $invoice->customer_email,
        ];
    }

    /** @return array<string, mixed> */
    public static function subscription(Subscription $subscription): array
    {
        $subscription->loadMissing('product');

        return [
            'subscription_id' => $subscription->id,
            'subscription_number' => $subscription->number,
            'status' => $subscription->status->value,
            'product_id' => $subscription->product_id,
            'product_name' => $subscription->product?->name,
            'price' => $subscription->price_amount,
            'currency' => $subscription->currency,
            'interval' => $subscription->interval->value,
            'interval_count' => $subscription->interval_count,
            'current_period_end' => $subscription->current_period_end,
            'customer_id' => $subscription->customer_id,
            'customer_name' => $subscription->customer_name,
            'customer_email' => $subscription->customer_email,
        ];
    }

    /** @return array<string, mixed> */
    public static function ticket(Ticket $ticket): array
    {
        $ticket->loadMissing('customer');

        return [
            'ticket_id' => $ticket->id,
            'ticket_number' => $ticket->getAttribute('number'),
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'department' => $ticket->getAttribute('department'),
            'order_id' => $ticket->getAttribute('order_id'),
            'subject' => $ticket->getAttribute('subject'),
            'customer_id' => $ticket->customer_id,
            'customer_name' => $ticket->customer?->name,
            'customer_email' => $ticket->customer?->email,
        ];
    }

    /** @return array<string, mixed> */
    public static function customer(Customer $customer, string $source): array
    {
        return [
            'customer_id' => $customer->id,
            'source' => $source,
            'email_verified' => $customer->hasVerifiedEmail(),
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
        ];
    }
}
