<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Recurring\Enums\RenewalStatus;
use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\Models\SubscriptionRenewal;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates the pending renewal order of a single subscription period.
 *
 * @internal Used by SubscriptionService only.
 */
final class RenewalOrderFactory
{
    public function __construct(
        private readonly IssueInvoiceFromOrder $issueInvoice,
        private readonly ProviderSubscriptionSync $providerSync,
    ) {}

    public function ensureRenewalOrder(Subscription $subscription): Order
    {
        $pending = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->first();

        if ($pending !== null && $pending->order_id !== null) {
            $existing = Order::query()->with(['items', 'payment'])->find($pending->order_id);
            if ($existing !== null) {
                return $existing;
            }
        }

        return $this->createRenewalOrder($subscription);
    }

    /**
     * Create a pending renewal Order for the next billing period.
     */
    public function createRenewalOrder(Subscription $subscription): Order
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_renew'),
            ]);
        }

        if ($subscription->cancel_at_period_end) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.renew_cancelled'),
            ]);
        }

        $pending = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.renewal_pending'),
            ]);
        }

        $periodStart = CarbonImmutable::parse($subscription->current_period_end ?? now());
        $periodEnd = $this->addInterval($periodStart, $subscription->interval, $subscription->interval_count);

        $existingPeriod = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('period_start', $periodStart)
            ->first();
        if ($existingPeriod !== null && $existingPeriod->order_id !== null) {
            $existingOrder = Order::query()->with(['items', 'payment'])->find($existingPeriod->order_id);
            if ($existingOrder !== null) {
                return $existingOrder;
            }
        }

        $lineTotal = $subscription->price_amount * $subscription->quantity;
        $gatewayId = $this->providerSync->gatewayIdFromSubscription($subscription);

        try {
            return DB::transaction(function () use ($subscription, $periodStart, $periodEnd, $lineTotal, $gatewayId): Order {
                $order = Order::query()->create([
                    'number' => $this->generateOrderNumber(),
                    'status' => OrderStatus::Pending,
                    'customer_id' => $subscription->customer_id,
                    'customer_name' => $subscription->customer_name ?? $subscription->customer_email,
                    'customer_email' => $subscription->customer_email,
                    'currency' => $subscription->currency,
                    'subtotal_amount' => $lineTotal,
                    'shipping_amount' => 0,
                    'total_amount' => $lineTotal,
                    'shipping_same_as_billing' => true,
                ]);

                $product = $subscription->product;
                $label = $product !== null
                    ? $product->name
                    : (string) __('subscriptions::admin.renewal_item');
                $originItem = $subscription->order_item_id !== null
                    ? OrderItem::query()->find($subscription->order_item_id)
                    : null;
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $subscription->product_id,
                    'label' => $label,
                    'quantity' => $subscription->quantity,
                    'unit_amount' => $subscription->price_amount,
                    'line_total_amount' => $lineTotal,
                    'currency' => $subscription->currency,
                    'options_snapshot' => $originItem->options_snapshot ?? [],
                ]);

                Payment::query()->create([
                    'order_id' => $order->id,
                    'method' => $gatewayId,
                    'status' => PaymentStatus::Pending,
                    'amount' => $lineTotal,
                    'currency' => $subscription->currency,
                ]);

                SubscriptionRenewal::query()->create([
                    'subscription_id' => $subscription->id,
                    'order_id' => $order->id,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'status' => RenewalStatus::Pending,
                ]);

                $created = $order->fresh(['items', 'payment']) ?? $order;
                $this->issueInvoice->handle($created);

                return $created;
            });
        } catch (UniqueConstraintViolationException $e) {
            $winner = SubscriptionRenewal::query()
                ->where('subscription_id', $subscription->id)
                ->where('period_start', $periodStart)
                ->first();
            if ($winner?->order_id !== null) {
                $existingOrder = Order::query()->with(['items', 'payment'])->find($winner->order_id);
                if ($existingOrder !== null) {
                    return $existingOrder;
                }
            }

            throw $e;
        }
    }

    public function addInterval(CarbonImmutable $from, SubscriptionInterval $interval, int $count): CarbonImmutable
    {
        return match ($interval) {
            SubscriptionInterval::Day => $from->addDays($count),
            SubscriptionInterval::Week => $from->addWeeks($count),
            SubscriptionInterval::Month => $from->addMonthsNoOverflow($count),
            SubscriptionInterval::Year => $from->addYearsNoOverflow($count),
        };
    }

    private function generateOrderNumber(): string
    {
        do {
            $number = 'REN-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Order::query()->where('number', $number)->exists());

        return $number;
    }
}
