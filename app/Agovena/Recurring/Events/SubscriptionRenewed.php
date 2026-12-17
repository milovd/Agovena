<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Events;

use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A renewal order was paid and the subscription moved to its next period.
 */
final class SubscriptionRenewed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Subscription $subscription,
        public Order $order,
    ) {}
}
