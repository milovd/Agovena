<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Orders\CancelUnpaidOrder;
use App\Agovena\Orders\UnpaidOrderCancelSource;
use App\Agovena\PlanChanges\ApplyPlanChange;
use App\Agovena\Recurring\ConsolidatedBillingLine;
use App\Agovena\Recurring\ConsolidatedRenewalOrderBuilder;
use App\Agovena\Recurring\Enums\RenewalStatus;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\Models\SubscriptionRenewal;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductPlanChangeRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Processes due subscriptions: plan changes, consolidated renewals, single renewals and period ends.
 *
 * @internal Used by SubscriptionService only.
 */
final class DueRenewalProcessor
{
    public function __construct(
        private readonly ConsolidatedRenewalOrderBuilder $consolidatedOrderBuilder,
        private readonly ApplyPlanChange $applyPlanChange,
        private readonly CancelUnpaidOrder $cancelUnpaidOrder,
        private readonly SubscriptionSettings $subscriptionSettings,
        private readonly SubscriptionNotifier $notifier,
        private readonly ProviderSubscriptionSync $providerSync,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly RenewalOrderFactory $renewalOrders,
        private readonly RenewalChargeProcessor $charges,
    ) {}

    /**
     * Create at most one renewal order per due period. Safe under overlapping scheduler runs.
     */
    public function processDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $processed = 0;
        $windowEnd = $now->addDays($this->subscriptionSettings->consolidationWindowDays());

        $lock = Cache::lock('agovena.subscriptions.process-due', 120);
        if (! $lock->get()) {
            return 0;
        }

        try {
            $ids = Subscription::query()
                ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
                ->where(function ($query) use ($now, $windowEnd): void {
                    $query->where(function ($candidate) use ($windowEnd): void {
                        $candidate->whereNotNull('next_billing_at')
                            ->where('next_billing_at', '<=', $windowEnd);
                    })->orWhere(function ($overdue) use ($now): void {
                        $overdue->whereNotNull('current_period_end')
                            ->where('current_period_end', '<=', $now);
                    });
                })
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $id) {
                DB::transaction(function () use ($id): void {
                    /** @var Subscription|null $subscription */
                    $subscription = Subscription::query()->whereKey($id)->lockForUpdate()->first();
                    if ($subscription !== null) {
                        $this->applyDuePlanChanges($subscription);
                    }
                });
            }

            $subscriptions = Subscription::query()
                ->whereIn('id', $ids)
                ->with('product')
                ->get()
                ->reject(fn (Subscription $subscription): bool => $this->providerSync->providerManagesSubscription($subscription));
            $processedSubscriptionIds = [];

            foreach ($subscriptions->groupBy(fn (Subscription $subscription): string => $this->consolidationKey($subscription)) as $group) {
                /** @var EloquentCollection<int, Subscription> $group */
                $consolidated = $this->processConsolidatedGroup($group, $now, $windowEnd);
                if ($consolidated === []) {
                    continue;
                }

                $processedSubscriptionIds = array_merge($processedSubscriptionIds, $consolidated);
                $processed += count($consolidated);
            }

            foreach ($ids as $id) {
                if (in_array((int) $id, $processedSubscriptionIds, true)) {
                    continue;
                }

                DB::transaction(function () use ($id, $now, &$processed): void {
                    /** @var Subscription|null $subscription */
                    $subscription = Subscription::query()->whereKey($id)->lockForUpdate()->first();
                    if ($subscription === null) {
                        return;
                    }

                    if ($subscription->cancel_at_period_end) {
                        $periodEnd = $subscription->current_period_end;
                        if ($periodEnd !== null && CarbonImmutable::parse($periodEnd)->lessThanOrEqualTo($now)) {
                            $this->cancelPendingRenewals($subscription);
                            $this->lifecycle->end($subscription);
                            $processed++;
                        }

                        return;
                    }

                    $dueAt = $subscription->next_billing_at;
                    if ($dueAt !== null && $this->subscriptionSettings->isManualRenewal($subscription)
                        && CarbonImmutable::parse($dueAt)->lessThanOrEqualTo($now->addDays($this->subscriptionSettings->invoiceLeadDays()))) {
                        $created = ! $this->hasPendingRenewal($subscription);
                        $order = $this->renewalOrders->ensureRenewalOrder($subscription);
                        if ($created) {
                            $this->notifier->notifyRenewalPayable($subscription, $order);
                        }
                        if (CarbonImmutable::parse($dueAt)->lessThanOrEqualTo($now)) {
                            $this->lifecycle->markPastDue($subscription->fresh() ?? $subscription);
                        }
                        $processed++;

                        return;
                    }
                    if ($dueAt !== null && CarbonImmutable::parse($dueAt)->lessThanOrEqualTo($now)) {
                        $created = ! $this->hasPendingRenewal($subscription);
                        $order = $this->renewalOrders->ensureRenewalOrder($subscription);
                        $this->charges->processRenewalCharge($subscription->fresh() ?? $subscription, $order, $created, $now);
                        $this->markPastDueIfUnpaid($subscription->fresh() ?? $subscription, $now);
                        $processed++;
                    }
                });
            }
        } finally {
            $lock->release();
        }

        return $processed;
    }

    /**
     * @param  EloquentCollection<int, Subscription>  $group
     * @return list<int>
     */
    private function processConsolidatedGroup(
        EloquentCollection $group,
        CarbonImmutable $now,
        CarbonImmutable $windowEnd,
    ): array {
        if ($group->count() < 2 || $group->first()?->renewal_mode === 'manual') {
            return [];
        }

        $ids = array_map('intval', $group->modelKeys());
        $result = DB::transaction(function () use ($ids, $now, $windowEnd): ?array {
            $locked = Subscription::query()
                ->whereIn('id', $ids)
                ->with('product')
                ->lockForUpdate()
                ->get();
            $eligible = $locked->filter(function (Subscription $subscription) use ($windowEnd): bool {
                if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
                    return false;
                }

                if ($subscription->cancel_at_period_end || $subscription->next_billing_at === null) {
                    return false;
                }

                if (CarbonImmutable::parse($subscription->next_billing_at)->greaterThan($windowEnd)) {
                    return false;
                }

                return ! $this->hasPendingRenewal($subscription);
            })->values();
            $due = $eligible->filter(fn (Subscription $subscription): bool => $this->isDue($subscription, $now));

            if ($eligible->count() < 2 || $due->isEmpty()) {
                return null;
            }

            $earliestDue = null;
            foreach ($eligible as $subscription) {
                $dueAt = CarbonImmutable::parse($subscription->next_billing_at);
                if ($earliestDue === null || $dueAt->lessThan($earliestDue)) {
                    $earliestDue = $dueAt;
                }
            }

            if ($earliestDue === null) {
                return null;
            }

            $lines = [];
            $periodEnds = [];
            foreach ($eligible as $subscription) {
                $dueAt = CarbonImmutable::parse($subscription->next_billing_at);
                $periodEnd = $this->renewalOrders->addInterval($earliestDue, $subscription->interval, $subscription->interval_count);
                $periodStart = $subscription->current_period_start !== null
                    ? CarbonImmutable::parse($subscription->current_period_start)
                    : $dueAt->subDays(max(1, (int) $dueAt->diffInDays($periodEnd)));
                $periodDays = max(1, (int) $periodStart->diffInDays(CarbonImmutable::parse($subscription->current_period_end ?? $dueAt)));
                $originItem = $subscription->order_item_id !== null
                    ? OrderItem::query()->find($subscription->order_item_id)
                    : null;
                $product = $subscription->product;
                /** @var array<string, mixed> $optionsSnapshot The array cast always decodes the stored option map. */
                $optionsSnapshot = $originItem->options_snapshot ?? [];

                $lines[] = new ConsolidatedBillingLine(
                    sourceType: 'subscription',
                    sourceId: (int) $subscription->id,
                    customerId: $subscription->customer_id,
                    customerName: (string) ($subscription->customer_name ?? $subscription->customer_email),
                    customerEmail: (string) $subscription->customer_email,
                    currency: strtoupper((string) $subscription->currency),
                    gatewayId: $this->providerSync->gatewayIdFromSubscription($subscription),
                    productId: $subscription->product_id,
                    originOrderItemId: $subscription->order_item_id,
                    label: $product !== null ? $product->name : (string) __('subscriptions::admin.renewal_item'),
                    quantity: max(1, (int) $subscription->quantity),
                    unitAmount: max(0, (int) $subscription->price_amount),
                    dueAt: $dueAt,
                    nextPeriodEnd: $periodEnd,
                    periodDays: $periodDays,
                    daysAlreadyPaid: max(0, (int) $earliestDue->diffInDays($dueAt)),
                    optionsSnapshot: $optionsSnapshot,
                );
                $periodEnds[(int) $subscription->id] = $periodEnd;
            }

            $order = $this->consolidatedOrderBuilder->create($lines);
            foreach ($eligible as $subscription) {
                SubscriptionRenewal::query()->firstOrCreate(
                    [
                        'subscription_id' => $subscription->id,
                        'period_start' => $earliestDue,
                    ],
                    [
                        'order_id' => $order->id,
                        'period_end' => $periodEnds[(int) $subscription->id],
                        'status' => RenewalStatus::Pending,
                    ],
                );
            }

            return [
                'subscription_ids' => array_values(array_map('intval', $eligible->modelKeys())),
                'order_id' => (int) $order->id,
            ];
        });

        if ($result === null) {
            return [];
        }

        $order = Order::query()->with('payment')->findOrFail($result['order_id']);
        $primary = Subscription::query()->findOrFail($result['subscription_ids'][0]);
        $this->charges->processRenewalCharge($primary, $order, true, $now);
        foreach ($result['subscription_ids'] as $subscriptionId) {
            $subscription = Subscription::query()->find($subscriptionId);
            if ($subscription !== null) {
                $this->markPastDueIfUnpaid($subscription, $now);
            }
        }

        return $result['subscription_ids'];
    }

    private function isDue(Subscription $subscription, CarbonImmutable $now): bool
    {
        $nextBillingAt = $subscription->next_billing_at;
        if ($nextBillingAt !== null && CarbonImmutable::parse($nextBillingAt)->lessThanOrEqualTo($now)) {
            return true;
        }

        $periodEnd = $subscription->current_period_end;

        return $periodEnd !== null && CarbonImmutable::parse($periodEnd)->lessThanOrEqualTo($now);
    }

    private function consolidationKey(Subscription $subscription): string
    {
        return implode('|', [
            (string) $subscription->customer_id,
            strtolower(trim((string) $subscription->customer_email)),
            strtoupper((string) $subscription->currency),
            $this->providerSync->gatewayIdFromSubscription($subscription),
            (string) ($subscription->renewal_mode ?? 'automatic'),
            $subscription->interval->value,
            (string) $subscription->interval_count,
        ]);
    }

    private function applyDuePlanChanges(Subscription $subscription): void
    {
        $pending = ProductPlanChangeRequest::query()
            ->where('subscription_id', $subscription->id)
            ->where('timing', 'next_period')
            ->where('status', 'pending')
            ->orderBy('id')
            ->get();

        foreach ($pending as $request) {
            $this->applyPlanChange->handle($request);
        }

        $subscription->refresh();
    }

    private function cancelPendingRenewals(Subscription $subscription): void
    {
        $renewals = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->get();

        foreach ($renewals as $renewal) {
            $renewal->status = RenewalStatus::Cancelled;
            $renewal->save();

            if ($renewal->order_id === null) {
                continue;
            }

            $order = Order::query()->with(['invoice', 'payment'])->whereKey($renewal->order_id)->lockForUpdate()->first();
            if ($order !== null && $order->isAwaitingPayment()) {
                $this->cancelUnpaidOrder->handle($order, UnpaidOrderCancelSource::Scheduler);
            }
        }
    }

    private function markPastDueIfUnpaid(Subscription $subscription, CarbonImmutable $now): void
    {
        if ($subscription->status !== SubscriptionStatus::Active) {
            return;
        }

        $periodEnd = $subscription->current_period_end;
        if ($periodEnd === null || CarbonImmutable::parse($periodEnd)->greaterThan($now)) {
            return;
        }

        $unpaid = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->exists();

        if ($unpaid) {
            $order = $this->pendingRenewalOrder($subscription);
            if ($order === null || ! $this->charges->hasReconcileableAttempt($order)) {
                $this->lifecycle->markPastDue($subscription);
            }
        }
    }

    private function pendingRenewalOrder(Subscription $subscription): ?Order
    {
        $renewal = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->first();

        if ($renewal?->order_id === null) {
            return null;
        }

        return Order::query()->with('payment')->find($renewal->order_id);
    }

    private function hasPendingRenewal(Subscription $subscription): bool
    {
        return SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', RenewalStatus::Pending)
            ->exists();
    }
}
