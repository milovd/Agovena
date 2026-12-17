<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Agovena\Availability\AvailabilityMode;
use App\Agovena\Availability\Models\InventoryStock;
use App\Agovena\Recurring\Events\SubscriptionCancelled;
use App\Agovena\Recurring\Events\SubscriptionCreated;
use App\Agovena\Recurring\Events\SubscriptionEnded;
use App\Agovena\Recurring\Events\SubscriptionRenewalFailed;
use App\Agovena\Recurring\Events\SubscriptionRenewed;
use App\Enums\PaymentStatus;
use App\Events\BackupFailed;
use App\Events\CreditNoteIssued;
use App\Events\CustomerRegistered;
use App\Events\InvoiceIssued;
use App\Events\InvoicePaid;
use App\Events\InvoiceVoided;
use App\Events\MaintenanceModeChanged;
use App\Events\OrderCancelled;
use App\Events\OrderCreated;
use App\Events\OrderPaid;
use App\Events\PackageUpdateFound;
use App\Events\PaymentFailed;
use App\Events\PaymentRecorded;
use App\Events\ProductStockChanged;
use App\Events\RefundRecorded;
use App\Events\TicketClosed;
use App\Events\TicketCustomerReplied;
use App\Events\TicketOpened;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Events\Dispatcher;

/**
 * Turns Core domain events into webhook events. Module events are published by the Modules.
 */
final class WebhookEventSubscriber
{
    public function __construct(private readonly WebhookEventPublisher $publisher) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(OrderCreated::class, [self::class, 'orderCreated']);
        $events->listen(OrderPaid::class, [self::class, 'orderPaid']);
        $events->listen(OrderCancelled::class, [self::class, 'orderCancelled']);
        $events->listen(PaymentRecorded::class, [self::class, 'paymentRecorded']);
        $events->listen(PaymentFailed::class, [self::class, 'paymentFailed']);
        $events->listen(RefundRecorded::class, [self::class, 'refundRecorded']);
        $events->listen(CreditNoteIssued::class, [self::class, 'creditNoteIssued']);
        $events->listen(InvoiceIssued::class, [self::class, 'invoiceIssued']);
        $events->listen(InvoicePaid::class, [self::class, 'invoicePaid']);
        $events->listen(InvoiceVoided::class, [self::class, 'invoiceVoided']);
        $events->listen(CustomerRegistered::class, [self::class, 'customerRegistered']);
        $events->listen(SubscriptionCreated::class, [self::class, 'subscriptionCreated']);
        $events->listen(SubscriptionRenewed::class, [self::class, 'subscriptionRenewed']);
        $events->listen(SubscriptionRenewalFailed::class, [self::class, 'subscriptionRenewalFailed']);
        $events->listen(SubscriptionCancelled::class, [self::class, 'subscriptionCancelled']);
        $events->listen(SubscriptionEnded::class, [self::class, 'subscriptionEnded']);
        $events->listen(TicketOpened::class, [self::class, 'ticketOpened']);
        $events->listen(TicketCustomerReplied::class, [self::class, 'ticketCustomerReplied']);
        $events->listen(TicketClosed::class, [self::class, 'ticketClosed']);
        $events->listen(ProductStockChanged::class, [self::class, 'stockChanged']);
        $events->listen(BackupFailed::class, [self::class, 'backupFailed']);
        $events->listen(PackageUpdateFound::class, [self::class, 'packageUpdateFound']);
        $events->listen(MaintenanceModeChanged::class, [self::class, 'maintenanceModeChanged']);
    }

    public function orderCreated(OrderCreated $event): void
    {
        $this->publisher->publish('order.created', WebhookPayloads::order($event->order));
    }

    public function orderPaid(OrderPaid $event): void
    {
        $this->publisher->publish('order.paid', WebhookPayloads::order($event->order));
    }

    public function orderCancelled(OrderCancelled $event): void
    {
        $this->publisher->publish('order.cancelled', WebhookPayloads::order($event->order));
    }

    public function paymentRecorded(PaymentRecorded $event): void
    {
        $payment = $event->payment;
        $this->publisher->publish('payment.recorded', [
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'order_number' => $this->orderNumber($payment->order_id),
            'status' => $payment->status->value,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'gateway' => $payment->method,
        ]);
    }

    public function paymentFailed(PaymentFailed $event): void
    {
        $payment = $event->payment;
        $this->publisher->publish('payment.failed', [
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'order_number' => $this->orderNumber($payment->order_id),
            'amount' => $event->attempt->amount,
            'currency' => $event->attempt->currency,
            'gateway' => $event->attempt->gateway_id,
        ]);
    }

    public function refundRecorded(RefundRecorded $event): void
    {
        $refund = $event->refund;
        $orderNumber = $this->orderNumber($refund->order_id);
        $this->publisher->publish('refund.recorded', [
            'refund_id' => $refund->id,
            'order_id' => $refund->order_id,
            'order_number' => $orderNumber,
            'amount' => $refund->amount,
            'currency' => $refund->currency,
            'status' => $refund->status->value,
        ]);

        $payment = Payment::query()->find($refund->payment_id);
        $order = Order::query()->find($refund->order_id);
        if ($payment?->status !== PaymentStatus::Refunded || $order === null) {
            return;
        }

        $this->publisher->publish('order.refunded', [
            'order_id' => $order->id,
            'order_number' => $order->number,
            'refunded_total' => (int) $payment->refunds()->where('status', 'completed')->sum('amount'),
            'total' => $order->total_amount,
            'currency' => $order->currency,
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
        ]);
    }

    public function creditNoteIssued(CreditNoteIssued $event): void
    {
        $creditNote = $event->creditNote;
        $creditNote->loadMissing('invoice');
        $this->publisher->publish('credit_note.issued', [
            'credit_note_id' => $creditNote->id,
            'credit_note_number' => $creditNote->number,
            'invoice_id' => $creditNote->invoice_id,
            'invoice_number' => $creditNote->invoice->number,
            'order_id' => $creditNote->order_id,
            'amount' => $creditNote->total_amount,
            'currency' => $creditNote->currency,
        ]);
    }

    public function invoiceIssued(InvoiceIssued $event): void
    {
        $this->publisher->publish('invoice.issued', WebhookPayloads::invoice($event->invoice));
    }

    public function invoicePaid(InvoicePaid $event): void
    {
        $this->publisher->publish('invoice.paid', WebhookPayloads::invoice($event->invoice));
    }

    public function invoiceVoided(InvoiceVoided $event): void
    {
        $this->publisher->publish('invoice.voided', WebhookPayloads::invoice($event->invoice));
    }

    public function customerRegistered(CustomerRegistered $event): void
    {
        $this->publisher->publish('customer.registered', WebhookPayloads::customer($event->customer, $event->source));
    }

    public function subscriptionCreated(SubscriptionCreated $event): void
    {
        $this->publisher->publish('subscription.created', WebhookPayloads::subscription($event->subscription));
    }

    public function subscriptionRenewed(SubscriptionRenewed $event): void
    {
        $this->publisher->publish('subscription.renewed', WebhookPayloads::subscription($event->subscription) + [
            'order_id' => $event->order->id,
        ]);
    }

    public function subscriptionRenewalFailed(SubscriptionRenewalFailed $event): void
    {
        $this->publisher->publish('subscription.renewal_failed', WebhookPayloads::subscription($event->subscription) + [
            'order_id' => $event->order->id,
            'attempt' => $event->attempt,
            'will_retry' => $event->willRetry,
            'next_retry_at' => $event->nextRetryAt,
        ]);
    }

    public function subscriptionCancelled(SubscriptionCancelled $event): void
    {
        $this->publisher->publish('subscription.cancelled', WebhookPayloads::subscription($event->subscription) + [
            'at_period_end' => $event->atPeriodEnd,
        ]);
    }

    public function subscriptionEnded(SubscriptionEnded $event): void
    {
        $this->publisher->publish('subscription.ended', WebhookPayloads::subscription($event->subscription));
    }

    public function ticketOpened(TicketOpened $event): void
    {
        $this->publisher->publish('ticket.created', WebhookPayloads::ticket($event->ticket));
    }

    public function ticketCustomerReplied(TicketCustomerReplied $event): void
    {
        $this->publisher->publish('ticket.customer_replied', WebhookPayloads::ticket($event->ticket));
    }

    public function ticketClosed(TicketClosed $event): void
    {
        $this->publisher->publish('ticket.closed', WebhookPayloads::ticket($event->ticket));
    }

    /**
     * Low and out of stock are crossings: stock that stays low does not send again until it has
     * been above the threshold (or above zero) in between.
     */
    public function stockChanged(ProductStockChanged $event): void
    {
        if ($event->quantity >= $event->previousQuantity) {
            return;
        }

        $stock = InventoryStock::query()->where('product_id', $event->product->id)->first();
        if ($stock === null || ! $stock->track_stock || $stock->availability_mode !== AvailabilityMode::Finite) {
            return;
        }

        $threshold = (int) config('agovena.inventory.low_stock_threshold', 5);
        $data = [
            'product_id' => $event->product->id,
            'product_name' => $event->product->name,
            'sku' => $event->product->sku,
            'quantity' => $event->quantity,
            'threshold' => $threshold,
        ];

        if ($event->quantity <= 0 && $event->previousQuantity > 0) {
            $this->publisher->publish('product.out_of_stock', $data);

            return;
        }

        if ($event->quantity > 0 && $event->quantity <= $threshold && $event->previousQuantity > $threshold) {
            $this->publisher->publish('product.low_stock', $data);
        }
    }

    /**
     * A backup often fails because the database itself is unreachable. Queueing the webhook then
     * fails too, and that must not turn the clean backup failure into a crash of the command.
     */
    public function backupFailed(BackupFailed $event): void
    {
        try {
            $this->publisher->publish('backup.failed', ['error_code' => $event->errorCode]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function packageUpdateFound(PackageUpdateFound $event): void
    {
        $this->publisher->publishOnce('package.update_available', $event->kind.':'.$event->packageId.'@'.$event->availableVersion, [
            'package_id' => $event->packageId,
            'package_kind' => $event->kind,
            'installed_version' => $event->installedVersion,
            'available_version' => $event->availableVersion,
        ]);
    }

    public function maintenanceModeChanged(MaintenanceModeChanged $event): void
    {
        $this->publisher->publish(
            $event->enabled ? 'maintenance.enabled' : 'maintenance.disabled',
            ['ends_at' => $event->endsAt],
        );
    }

    private function orderNumber(?int $orderId): ?string
    {
        if ($orderId === null) {
            return null;
        }

        $number = Order::query()->whereKey($orderId)->value('number');

        return is_string($number) ? $number : null;
    }
}
