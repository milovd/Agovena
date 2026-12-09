<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Notifications\SendsCataloguedMail;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;
use App\Notifications\SubscriptionCancelledNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Sends the customer notifications for cancellations and renewal orders.
 *
 * @internal Used by SubscriptionService only.
 */
final class SubscriptionNotifier
{
    public function notifyCancellation(Subscription $subscription, bool $atPeriodEnd): void
    {
        $customer = $subscription->customer;
        $name = $customer !== null
            ? (string) $customer->name
            : (string) ($subscription->customer_name ?? '');
        $notification = new SubscriptionCancelledNotification(
            $subscription->number,
            $atPeriodEnd,
            $name,
        );

        if ($customer !== null) {
            $customer->notify($notification);

            return;
        }

        Notification::route('mail', $subscription->customer_email)->notify($notification);
    }

    public function notifyRenewalPayable(Subscription $subscription, Order $order): void
    {
        app(SendsCataloguedMail::class)->toOrderCustomer(
            $subscription->customer_id,
            (string) $subscription->customer_email,
            'subscription_renewal',
            [
                'name' => (string) ($subscription->customer_name ?? $subscription->customer_email),
                'number' => $subscription->number,
                'detail' => $order->number,
                'action_url' => route('customer.orders.show', $order),
                'action_label' => __('notifications.subscription_renewal.action'),
            ],
        );
    }

    public function notifyRenewalFailed(Subscription $subscription, Order $order): void
    {
        app(SendsCataloguedMail::class)->toOrderCustomer(
            $subscription->customer_id,
            (string) $subscription->customer_email,
            'subscription_renewal_failed',
            [
                'name' => (string) ($subscription->customer_name ?? $subscription->customer_email),
                'number' => $subscription->number,
                'detail' => $order->number,
                'action_url' => route('customer.orders.show', $order),
                'action_label' => __('notifications.subscription_renewal_failed.action'),
            ],
        );
    }

    public function notifyRenewalPaid(Subscription $subscription, Order $order): void
    {
        app(SendsCataloguedMail::class)->toOrderCustomer(
            $subscription->customer_id,
            (string) $subscription->customer_email,
            'subscription_renewal_paid',
            [
                'name' => (string) ($subscription->customer_name ?? $subscription->customer_email),
                'number' => $subscription->number,
                'detail' => $order->number,
                'action_url' => route('customer.orders.show', $order),
                'action_label' => __('notifications.subscription_renewal_paid.action'),
            ],
        );
    }
}
