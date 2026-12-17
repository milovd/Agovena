<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Payments\ChargeRecurringPayment;
use App\Agovena\Payments\CompleteAccountBalancePayment;
use App\Agovena\Payments\RecurringChargeOutcome;
use App\Agovena\Payments\RecurringChargeResult;
use App\Agovena\Recurring\Enums\RenewalStatus;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Events\SubscriptionCancelled;
use App\Agovena\Recurring\Events\SubscriptionRenewalFailed;
use App\Agovena\Recurring\Events\SubscriptionRenewed;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\Models\SubscriptionRenewal;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Charges renewal orders: customer credit, automatic charges, retries, manual payment and paid renewals.
 *
 * @internal Used by SubscriptionService only.
 */
final class RenewalChargeProcessor
{
    public function __construct(
        private readonly ChargeRecurringPayment $chargeRecurring,
        private readonly CustomerCreditLedger $creditLedger,
        private readonly CompleteAccountBalancePayment $completeAccountBalancePayment,
        private readonly SubscriptionSettings $subscriptionSettings,
        private readonly SubscriptionNotifier $notifier,
    ) {}

    public function processRenewalCharge(Subscription $subscription, Order $order, bool $isNewOrder, ?CarbonImmutable $now = null): RecurringChargeResult
    {
        $now ??= CarbonImmutable::now();
        $renewal = SubscriptionRenewal::query()
            ->where('subscription_id', $subscription->id)
            ->where('order_id', $order->id)
            ->where('status', RenewalStatus::Pending)
            ->first();

        if ($renewal === null) {
            return RecurringChargeResult::skipped('no_pending_renewal');
        }

        $order->loadMissing('payment');
        if ($order->payment?->status === PaymentStatus::Paid) {
            return RecurringChargeResult::charged();
        }

        if ($order->payment !== null && (int) $order->payment->amount === 0) {
            $this->completeAccountBalancePayment->handle($order);

            return RecurringChargeResult::charged();
        }

        if ($this->settleRenewalFromCredit($order)) {
            return RecurringChargeResult::charged();
        }

        if ($this->subscriptionSettings->isManualRenewal($subscription) || ! $this->subscriptionSettings->autoChargeEnabled()) {
            $this->markManualPaymentRequiredForOrder($order);
            if ($isNewOrder) {
                $this->notifyRenewalPayableForOrder($order);
            }

            return RecurringChargeResult::skipped('auto_charge_disabled');
        }

        if ($renewal->require_manual_payment) {
            if ($isNewOrder) {
                $this->notifyRenewalPayableForOrder($order);
            }

            return RecurringChargeResult::skipped('manual_required');
        }

        $maxAttempts = $this->subscriptionSettings->retryMax();
        if ((int) $renewal->charge_attempts >= $maxAttempts) {
            $this->applyRetriesExhaustedForOrder($order);

            return RecurringChargeResult::skipped('retries_exhausted');
        }

        $waiting = $renewal->next_retry_at !== null && CarbonImmutable::parse($renewal->next_retry_at)->greaterThan($now);
        if ($waiting) {
            if ($this->hasReconcileableAttempt($order)) {
                $result = $this->chargeRecurring->handle($order);
                $this->applyChargeResult($order, $renewal->fresh() ?? $renewal, $result, false, $now);

                return $result;
            }

            return RecurringChargeResult::skipped('retry_waiting');
        }

        $result = $this->chargeRecurring->handle($order);
        $this->applyChargeResult($order, $renewal->fresh() ?? $renewal, $result, $isNewOrder, $now);

        return $result;
    }

    private function settleRenewalFromCredit(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            if (! $this->automaticallyPayFromCredit($order)) {
                return false;
            }

            $this->completeAccountBalancePayment->handle($order);

            return true;
        });
    }

    private function automaticallyPayFromCredit(Order $order): bool
    {
        $payment = $order->payment;
        if ($payment === null || (int) $payment->amount < 1 || $order->customer_id === null) {
            return false;
        }

        $customer = Customer::query()->find($order->customer_id);
        if ($customer === null) {
            return false;
        }

        $amount = (int) $payment->amount;
        if ($this->creditLedger->available($customer, $order->currency) < $amount) {
            return false;
        }

        try {
            $this->creditLedger->reserve($customer, $amount, $order);
        } catch (ValidationException) {
            // A concurrent checkout may have consumed the balance. Keep the
            // renewal on its configured gateway/manual path in that case.
            return false;
        }

        $order->credit_amount = (int) $order->credit_amount + $amount;
        $order->save();
        $payment->method = 'account_balance';
        $payment->amount = 0;
        $payment->save();

        return true;
    }

    public function applyPaidRenewal(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $renewals = SubscriptionRenewal::query()
                ->where('order_id', $order->id)
                ->where('status', RenewalStatus::Pending)
                ->lockForUpdate()
                ->get();

            if ($renewals->isEmpty()) {
                return;
            }

            $autoCharged = $this->wasAutoCharged($order);
            foreach ($renewals as $renewal) {
                /** @var Subscription $subscription */
                $subscription = Subscription::query()->whereKey($renewal->subscription_id)->firstOrFail();

                $renewal->status = RenewalStatus::Paid;
                $renewal->save();

                $subscription->status = SubscriptionStatus::Active;
                $subscription->current_period_start = $renewal->period_start;
                $subscription->current_period_end = $renewal->period_end;
                $subscription->next_billing_at = $renewal->period_end;
                $subscription->save();
                SubscriptionRenewed::dispatch($subscription, $order);

                if ($autoCharged) {
                    $this->notifier->notifyRenewalPaid($subscription, $order);
                }
            }
        });
    }

    private function wasAutoCharged(Order $order): bool
    {
        $payment = $order->payment;
        if ($payment === null) {
            return false;
        }

        if ($payment->method === 'account_balance') {
            return true;
        }

        return PaymentAttempt::query()
            ->where('payment_id', $payment->id)
            ->where('status', PaymentAttemptStatus::Succeeded)
            ->get()
            ->contains(static function (PaymentAttempt $attempt): bool {
                return ($attempt->request_meta['purpose'] ?? null) === 'recurring';
            });
    }

    public function hasReconcileableAttempt(Order $order): bool
    {
        if ($order->payment === null) {
            return false;
        }

        return PaymentAttempt::query()
            ->where('payment_id', $order->payment->id)
            ->whereIn('status', [PaymentAttemptStatus::Pending, PaymentAttemptStatus::Processing])
            ->whereNotNull('external_id')
            ->where('external_id', '!=', '')
            ->exists();
    }

    /** @return EloquentCollection<int, SubscriptionRenewal> */
    private function pendingRenewalsForOrder(Order $order): EloquentCollection
    {
        return SubscriptionRenewal::query()
            ->where('order_id', $order->id)
            ->where('status', RenewalStatus::Pending)
            ->get();
    }

    private function markManualPaymentRequiredForOrder(Order $order, ?string $message = null): void
    {
        foreach ($this->pendingRenewalsForOrder($order) as $renewal) {
            $this->markManualPaymentRequired($renewal, $message);
        }
    }

    private function applyRetriesExhaustedForOrder(Order $order): void
    {
        foreach ($this->pendingRenewalsForOrder($order) as $renewal) {
            /** @var Subscription $subscription */
            $subscription = Subscription::query()->whereKey($renewal->subscription_id)->firstOrFail();
            $this->applyRetriesExhausted($subscription, $renewal);
        }
    }

    private function notifyRenewalPayableForOrder(Order $order): void
    {
        foreach ($this->pendingRenewalsForOrder($order) as $renewal) {
            $subscription = Subscription::query()->whereKey($renewal->subscription_id)->first();
            if ($subscription !== null) {
                $this->notifier->notifyRenewalPayable($subscription, $order);
            }
        }
    }

    private function applyChargeResult(
        Order $order,
        SubscriptionRenewal $renewal,
        RecurringChargeResult $result,
        bool $isNewOrder,
        CarbonImmutable $now,
    ): void {
        $renewals = $this->pendingRenewalsForOrder($order);
        if ($renewals->isEmpty()) {
            $renewals = new EloquentCollection([$renewal]);
        }

        foreach ($renewals as $currentRenewal) {
            $currentRenewal = $currentRenewal->fresh() ?? $currentRenewal;
            $currentRenewal->last_charged_at = $now;

            if ($result->outcome === RecurringChargeOutcome::Charged) {
                $currentRenewal->auto_charge_attempted = true;
                $currentRenewal->last_error = null;
                $currentRenewal->next_retry_at = null;
                $currentRenewal->save();

                continue;
            }

            if ($result->outcome === RecurringChargeOutcome::Pending) {
                $currentRenewal->auto_charge_attempted = true;
                $currentRenewal->save();

                continue;
            }

            $currentSubscription = Subscription::query()->whereKey($currentRenewal->subscription_id)->firstOrFail();
            if ($result->authorizationMissing || $result->outcome === RecurringChargeOutcome::Skipped) {
                $this->markManualPaymentRequired($currentRenewal, $result->message);
                if ($isNewOrder) {
                    $this->notifier->notifyRenewalPayable($currentSubscription, $order);
                }

                continue;
            }

            $currentRenewal->auto_charge_attempted = true;
            $currentRenewal->charge_attempts = (int) $currentRenewal->charge_attempts + 1;
            $currentRenewal->last_error = $this->safeError($result->message);
            if ((int) $currentRenewal->charge_attempts < $this->subscriptionSettings->retryMax()) {
                $currentRenewal->next_retry_at = $now->addHours($this->subscriptionSettings->retryHours());
                $currentRenewal->save();
            } else {
                $currentRenewal->next_retry_at = null;
                $currentRenewal->require_manual_payment = true;
                $currentRenewal->save();
                $this->applyRetriesExhaustedPolicy($currentSubscription);
            }

            SubscriptionRenewalFailed::dispatch(
                $currentSubscription,
                $order,
                (int) $currentRenewal->charge_attempts,
                $currentRenewal->next_retry_at !== null,
                $currentRenewal->next_retry_at,
            );

            if ($currentRenewal->failure_notified_at === null) {
                $this->notifier->notifyRenewalFailed($currentSubscription, $order);
                $currentRenewal->failure_notified_at = $now;
                $currentRenewal->save();
            }
        }
    }

    private function applyRetriesExhausted(
        Subscription $subscription,
        SubscriptionRenewal $renewal,
    ): void {
        $renewal = $renewal->fresh() ?? $renewal;
        if (! $renewal->require_manual_payment) {
            $this->markManualPaymentRequired($renewal);
        }

        $this->applyRetriesExhaustedPolicy($subscription);
    }

    private function applyRetriesExhaustedPolicy(Subscription $subscription): void
    {
        if ($this->subscriptionSettings->retryExhaustedAction() !== 'cancel_at_period_end') {
            return;
        }

        $subscription = $subscription->fresh() ?? $subscription;
        if ($subscription->cancel_at_period_end) {
            return;
        }

        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            return;
        }

        $subscription->cancel_at_period_end = true;
        $subscription->cancelled_at = $subscription->cancelled_at ?? now();
        $subscription->save();
        $this->notifier->notifyCancellation($subscription, true);
        event(new SubscriptionCancelled($subscription, true));
    }

    private function markManualPaymentRequired(SubscriptionRenewal $renewal, ?string $message = null): void
    {
        $renewal->require_manual_payment = true;
        $renewal->next_retry_at = null;
        if ($message !== null && $message !== '') {
            $renewal->last_error = $this->safeError($message);
        }
        $renewal->save();
    }

    private function safeError(?string $message): ?string
    {
        if ($message === null || $message === '') {
            return null;
        }

        $trimmed = trim($message);
        if (strlen($trimmed) > 255) {
            $trimmed = substr($trimmed, 0, 252).'...';
        }

        return $trimmed;
    }
}
