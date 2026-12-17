<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Orders\StorefrontOrderAccess;
use App\Agovena\Payments\StartOrderPayment;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;

/**
 * After the checkout placed an order: remember it for this visitor, start the payment when
 * something is still due, and tell the checkout where to send the customer.
 */
final class CheckoutPaymentStart
{
    public function __construct(
        private readonly StorefrontOrderAccess $access,
        private readonly StartOrderPayment $startPayment,
    ) {}

    /**
     * @return array{url: string, navigate: bool} navigate is false for an external provider page
     */
    public function handle(Order $order, string $paymentMethod): array
    {
        $order->loadMissing('payment');
        $this->access->remember($order);
        $returnUrl = $this->access->paymentStatusUrl($order);
        if ($order->payment?->status !== PaymentStatus::Paid) {
            $attempt = $this->startPayment->handle(
                $order,
                $paymentMethod,
                $returnUrl,
                $returnUrl,
                'checkout-'.$order->id,
            );
            if ($attempt->status === PaymentAttemptStatus::Failed) {
                return ['url' => $returnUrl, 'navigate' => true];
            }
            if (is_string($attempt->redirect_url) && $attempt->redirect_url !== '') {
                return ['url' => $attempt->redirect_url, 'navigate' => false];
            }

            return ['url' => $returnUrl, 'navigate' => true];
        }

        return ['url' => $this->access->confirmationUrl($order), 'navigate' => true];
    }
}
