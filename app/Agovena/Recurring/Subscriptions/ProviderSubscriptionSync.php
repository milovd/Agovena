<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Payments\CheckoutPaymentSelection;
use App\Agovena\Payments\Contracts\ManagesProviderSubscriptions;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Resolves the payment gateway of a subscription and keeps provider managed subscriptions in sync.
 *
 * @internal Used by SubscriptionService only.
 */
final class ProviderSubscriptionSync
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gateways,
    ) {}

    public function providerReferenceFromOrder(Order $order): ?string
    {
        $payment = $order->payment;
        if ($payment === null) {
            return null;
        }

        $attempts = PaymentAttempt::query()
            ->where('payment_id', $payment->id)
            ->latest('id')
            ->get();
        foreach ($attempts as $attempt) {
            $meta = is_array($attempt->response_meta) ? $attempt->response_meta : [];
            foreach (['provider_subscription_id', 'paddle_subscription_id'] as $key) {
                $reference = $meta[$key] ?? null;
                if (is_string($reference) && trim($reference) !== '') {
                    return trim($reference);
                }
            }
        }

        return null;
    }

    public function providerManagesSubscription(Subscription $subscription): bool
    {
        $gateway = $this->gateways->get($this->gatewayIdFromSubscription($subscription));

        return $gateway instanceof ManagesProviderSubscriptions
            && $gateway->managesProviderSubscriptions()
            && (string) ($subscription->renewal_mode ?? 'automatic') === 'automatic';
    }

    public function cancelProviderSubscription(Subscription $subscription, bool $atPeriodEnd): void
    {
        $gateway = $this->gateways->get($this->gatewayIdFromSubscription($subscription));
        $reference = trim((string) ($subscription->provider_reference ?? ''));
        if (! $gateway instanceof ManagesProviderSubscriptions || $reference === '') {
            if ($gateway instanceof ManagesProviderSubscriptions
                && $gateway->managesProviderSubscriptions()
                && (string) ($subscription->renewal_mode ?? 'automatic') === 'automatic') {
                throw ValidationException::withMessages([
                    'subscription' => __('subscriptions::errors.cannot_cancel'),
                ]);
            }

            return;
        }

        try {
            $gateway->cancelProviderSubscription($reference, $atPeriodEnd);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_cancel'),
            ]);
        }
    }

    public function resumeProviderSubscription(Subscription $subscription): void
    {
        $gateway = $this->gateways->get($this->gatewayIdFromSubscription($subscription));
        $reference = trim((string) ($subscription->provider_reference ?? ''));
        if (! $gateway instanceof ManagesProviderSubscriptions || $reference === '') {
            if ($gateway instanceof ManagesProviderSubscriptions
                && $gateway->managesProviderSubscriptions()
                && (string) ($subscription->renewal_mode ?? 'automatic') === 'automatic') {
                throw ValidationException::withMessages([
                    'subscription' => __('subscriptions::errors.cannot_resume'),
                ]);
            }

            return;
        }

        try {
            $gateway->resumeProviderSubscription($reference);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'subscription' => __('subscriptions::errors.cannot_resume'),
            ]);
        }
    }

    public function gatewayIdFromOrder(Order $order): string
    {
        $payment = $order->payment;
        $method = $payment !== null ? (string) $payment->method : 'manual';
        $gatewayId = CheckoutPaymentSelection::parse($method)->gatewayId;

        return $gatewayId !== '' ? $gatewayId : 'manual';
    }

    public function gatewayIdFromSubscription(Subscription $subscription): string
    {
        $stored = trim((string) ($subscription->payment_gateway ?? ''));
        if ($stored !== '') {
            return CheckoutPaymentSelection::parse($stored)->gatewayId;
        }

        if ($subscription->order_id !== null) {
            $origin = Order::query()->with('payment')->find($subscription->order_id);
            if ($origin !== null) {
                return $this->gatewayIdFromOrder($origin);
            }
        }

        return 'manual';
    }
}
