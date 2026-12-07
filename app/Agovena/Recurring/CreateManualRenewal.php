<?php

declare(strict_types=1);

namespace App\Agovena\Recurring;

use App\Agovena\Payments\RecurringChargeResult;
use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;

/**
 * Staff-triggered renewal: create the next period's renewal order and run the
 * normal renewal charge (account balance, saved payment method or manual payment).
 */
final class CreateManualRenewal
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /**
     * @return array{order: Order, charge: RecurringChargeResult}
     */
    public function handle(Subscription $subscription): array
    {
        $order = $this->subscriptions->createRenewalOrder($subscription);
        $charge = $this->subscriptions->processRenewalCharge($subscription, $order, true);

        return ['order' => $order, 'charge' => $charge];
    }
}
