<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Notifications\SendsCataloguedMail;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Events\SubscriptionCancelled;
use App\Agovena\Recurring\Events\SubscriptionEnded;
use App\Agovena\Recurring\Models\Subscription;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Moves a subscription between statuses: cancel, resume, past due and ended.
 *
 * @internal Used by SubscriptionService only.
 */
final class SubscriptionLifecycle
{
    public function __construct(
        private readonly ProviderSubscriptionSync $providerSync,
        private readonly SubscriptionNotifier $notifier,
    ) {}

    public function cancel(Subscription $subscription, bool $atPeriodEnd = true): Subscription
    {
        if (! $subscription->canCancel()) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_cancel'),
            ]);
        }

        if ($atPeriodEnd && $subscription->status === SubscriptionStatus::Active) {
            $this->providerSync->cancelProviderSubscription($subscription, atPeriodEnd: true);
            $subscription->cancel_at_period_end = true;
            $subscription->cancelled_at = now();
            $subscription->save();
            $this->notifier->notifyCancellation($subscription, true);
            event(new SubscriptionCancelled($subscription, true));

            return $subscription->fresh() ?? $subscription;
        }

        $this->providerSync->cancelProviderSubscription($subscription, atPeriodEnd: false);
        $subscription->status = SubscriptionStatus::Cancelled;
        $subscription->cancel_at_period_end = false;
        $subscription->cancelled_at = now();
        $subscription->ended_at = now();
        $subscription->next_billing_at = null;
        $subscription->save();
        $this->notifier->notifyCancellation($subscription, false);
        $fresh = $subscription->fresh() ?? $subscription;
        event(new SubscriptionCancelled($fresh, false));
        event(new SubscriptionEnded($fresh));

        return $fresh;
    }

    public function resume(Subscription $subscription): Subscription
    {
        if (! $subscription->cancel_at_period_end || $subscription->status !== SubscriptionStatus::Active) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_resume'),
            ]);
        }

        $this->providerSync->resumeProviderSubscription($subscription);
        $subscription->cancel_at_period_end = false;
        $subscription->cancelled_at = null;
        $subscription->save();

        return $subscription->fresh() ?? $subscription;
    }

    public function markPastDue(Subscription $subscription): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Active) {
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_mark_past_due'),
            ]);
        }

        $subscription->status = SubscriptionStatus::PastDue;
        $subscription->save();

        $fresh = $subscription->fresh() ?? $subscription;
        app(SendsCataloguedMail::class)->toOrderCustomer(
            $fresh->customer_id,
            (string) $fresh->customer_email,
            'subscription_past_due',
            [
                'name' => (string) ($fresh->customer_name ?? $fresh->customer_email),
                'number' => $fresh->number,
                'detail' => $fresh->number,
                'action_url' => Route::has('customer.subscriptions') ? route('customer.subscriptions') : url('/'),
                'action_label' => __('notifications.subscription_past_due.action'),
            ],
        );

        return $fresh;
    }

    public function end(Subscription $subscription): Subscription
    {
        if ($subscription->status === SubscriptionStatus::Ended) {
            return $subscription;
        }

        $subscription->status = SubscriptionStatus::Ended;
        $subscription->ended_at = now();
        $subscription->next_billing_at = null;
        $subscription->save();

        $fresh = $subscription->fresh() ?? $subscription;
        event(new SubscriptionEnded($fresh));

        return $fresh;
    }
}
