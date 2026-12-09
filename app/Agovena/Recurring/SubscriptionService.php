<?php

declare(strict_types=1);

namespace App\Agovena\Recurring;

use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Orders\CancelUnpaidOrder;
use App\Agovena\Payments\ChargeRecurringPayment;
use App\Agovena\Payments\CompleteAccountBalancePayment;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Payments\RecurringChargeResult;
use App\Agovena\PlanChanges\ApplyPlanChange;
use App\Agovena\Recurring\Contracts\ProcessesSubscriptionRenewals;
use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\Models\SubscriptionRenewal;
use App\Agovena\Recurring\Subscriptions\DueRenewalProcessor;
use App\Agovena\Recurring\Subscriptions\ProviderSubscriptionSync;
use App\Agovena\Recurring\Subscriptions\RenewalChargeProcessor;
use App\Agovena\Recurring\Subscriptions\RenewalOrderFactory;
use App\Agovena\Recurring\Subscriptions\SubscriptionLifecycle;
use App\Agovena\Recurring\Subscriptions\SubscriptionNotifier;
use App\Agovena\Recurring\Subscriptions\SubscriptionSettings;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public entry point for subscription lifecycle and renewals. The work is done by the
 * internal collaborators in App\Agovena\Recurring\Subscriptions, which are created here
 * so they share one instance per coordinator.
 */
final class SubscriptionService implements ProcessesSubscriptionRenewals
{
    private readonly SubscriptionSettings $subscriptionSettings;

    private readonly ProviderSubscriptionSync $providerSync;

    private readonly SubscriptionLifecycle $lifecycle;

    private readonly RenewalOrderFactory $renewalOrders;

    private readonly RenewalChargeProcessor $charges;

    private readonly DueRenewalProcessor $dueRenewals;

    public function __construct(
        IssueInvoiceFromOrder $issueInvoice,
        ConsolidatedRenewalOrderBuilder $consolidatedOrderBuilder,
        ApplyPlanChange $applyPlanChange,
        CancelUnpaidOrder $cancelUnpaidOrder,
        ChargeRecurringPayment $chargeRecurring,
        CustomerCreditLedger $creditLedger,
        CompleteAccountBalancePayment $completeAccountBalancePayment,
        PaymentGatewayRegistry $gateways,
        SettingsRepository $settings,
    ) {
        $notifier = new SubscriptionNotifier;
        $this->subscriptionSettings = new SubscriptionSettings($settings);
        $this->providerSync = new ProviderSubscriptionSync($gateways);
        $this->lifecycle = new SubscriptionLifecycle($this->providerSync, $notifier);
        $this->renewalOrders = new RenewalOrderFactory($issueInvoice, $this->providerSync);
        $this->charges = new RenewalChargeProcessor(
            $chargeRecurring,
            $creditLedger,
            $completeAccountBalancePayment,
            $this->subscriptionSettings,
            $notifier,
        );
        $this->dueRenewals = new DueRenewalProcessor(
            $consolidatedOrderBuilder,
            $applyPlanChange,
            $cancelUnpaidOrder,
            $this->subscriptionSettings,
            $notifier,
            $this->providerSync,
            $this->lifecycle,
            $this->renewalOrders,
            $this->charges,
        );
    }

    public function createFromPaidOrder(Order $order): void
    {
        $order->loadMissing('items', 'payment');

        if (($order->custom_properties_snapshot['origin'] ?? null) === 'plan_change_surcharge') {
            return;
        }

        if (SubscriptionRenewal::query()->where('order_id', $order->id)->exists()) {
            return;
        }

        foreach ($order->items as $item) {
            if ($item->product_id === null) {
                continue;
            }

            $product = Product::query()->with('capabilities')->find($item->product_id);
            if ($product === null || ! $product->hasCapability('subscribable')) {
                continue;
            }

            DB::transaction(function () use ($order, $item, $product): void {
                $lockedItem = OrderItem::query()
                    ->whereKey($item->id)
                    ->lockForUpdate()
                    ->first();
                if ($lockedItem === null || Subscription::query()->where('order_item_id', $lockedItem->id)->exists()) {
                    return;
                }

                $capability = $product->capability('subscribable');
                $config = $capability !== null ? ($capability->config ?? []) : [];
                $interval = SubscriptionInterval::tryFrom((string) ($config['interval'] ?? 'month'))
                    ?? SubscriptionInterval::Month;
                $intervalCount = max(1, (int) ($config['interval_count'] ?? 1));
                $trialDays = max(0, (int) ($config['trial_days'] ?? 0));

                $now = CarbonImmutable::now();
                $trialEnds = $trialDays > 0 ? $now->addDays($trialDays) : null;
                $periodStart = $trialEnds ?? $now;
                $periodEnd = $this->addInterval($periodStart, $interval, $intervalCount);

                $attributes = [
                    'number' => $this->generateNumber(),
                    'customer_id' => $order->customer_id,
                    'customer_email' => $order->customer_email,
                    'customer_name' => $order->customer_name,
                    'product_id' => $product->id,
                    'order_id' => $order->id,
                    'order_item_id' => $lockedItem->id,
                    'status' => SubscriptionStatus::Active,
                    'interval' => $interval,
                    'interval_count' => $intervalCount,
                    'price_amount' => $lockedItem->unit_amount,
                    'currency' => $lockedItem->currency,
                    'quantity' => $lockedItem->quantity,
                    'trial_ends_at' => $trialEnds,
                    'current_period_start' => $periodStart,
                    'current_period_end' => $periodEnd,
                    'next_billing_at' => $periodEnd,
                    'cancel_at_period_end' => false,
                ];
                if (Schema::hasColumn('subscriptions', 'payment_gateway')) {
                    $attributes['payment_gateway'] = $this->gatewayIdFromOrder($order);
                }
                if (Schema::hasColumn('subscriptions', 'renewal_mode')) {
                    $attributes['renewal_mode'] = $this->renewalModeFromOrder($order);
                }
                if (Schema::hasColumn('subscriptions', 'provider_reference')) {
                    $providerReference = $this->providerReferenceFromOrder($order);
                    if ($providerReference !== null) {
                        $attributes['provider_reference'] = $providerReference;
                    }
                }

                $subscription = Subscription::query()->create($attributes);
                $this->linkServiceInstances((int) $subscription->id, $lockedItem->id);
            });
        }
    }

    public function cancel(Subscription $subscription, bool $atPeriodEnd = true): Subscription
    {
        return $this->lifecycle->cancel($subscription, $atPeriodEnd);
    }

    public function resume(Subscription $subscription): Subscription
    {
        return $this->lifecycle->resume($subscription);
    }

    /**
     * Create at most one renewal order per due period. Safe under overlapping scheduler runs.
     */
    public function processDue(?CarbonImmutable $now = null): int
    {
        return $this->dueRenewals->processDue($now);
    }

    public function ensureRenewalOrder(Subscription $subscription): Order
    {
        return $this->renewalOrders->ensureRenewalOrder($subscription);
    }

    public function markPastDue(Subscription $subscription): Subscription
    {
        return $this->lifecycle->markPastDue($subscription);
    }

    public function end(Subscription $subscription): Subscription
    {
        return $this->lifecycle->end($subscription);
    }

    /**
     * Create a pending renewal Order for the next billing period.
     */
    public function createRenewalOrder(Subscription $subscription): Order
    {
        return $this->renewalOrders->createRenewalOrder($subscription);
    }

    public function processRenewalCharge(Subscription $subscription, Order $order, bool $isNewOrder, ?CarbonImmutable $now = null): RecurringChargeResult
    {
        return $this->charges->processRenewalCharge($subscription, $order, $isNewOrder, $now);
    }

    public function applyPaidRenewal(Order $order): void
    {
        $this->charges->applyPaidRenewal($order);
    }

    public function addInterval(CarbonImmutable $from, SubscriptionInterval $interval, int $count): CarbonImmutable
    {
        return $this->renewalOrders->addInterval($from, $interval, $count);
    }

    private function generateNumber(): string
    {
        do {
            $number = 'SUB-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Subscription::query()->where('number', $number)->exists());

        return $number;
    }

    private function gatewayIdFromOrder(Order $order): string
    {
        return $this->providerSync->gatewayIdFromOrder($order);
    }

    private function renewalModeFromOrder(Order $order): string
    {
        return $this->subscriptionSettings->renewalModeFromOrder($order);
    }

    private function providerReferenceFromOrder(Order $order): ?string
    {
        return $this->providerSync->providerReferenceFromOrder($order);
    }

    private function linkServiceInstances(int $subscriptionId, int $orderItemId): void
    {
        if (! Schema::hasTable('service_instances')) {
            return;
        }

        DB::table('service_instances')
            ->where('order_item_id', $orderItemId)
            ->whereNull('subscription_id')
            ->update([
                'subscription_id' => $subscriptionId,
                'updated_at' => now(),
            ]);
    }
}
