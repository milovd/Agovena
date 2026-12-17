<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Events;

use App\Agovena\Recurring\Models\Subscription;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An automatic renewal charge failed.
 */
final class SubscriptionRenewalFailed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Subscription $subscription,
        public Order $order,
        public int $attempt,
        public bool $willRetry,
        public ?CarbonInterface $nextRetryAt,
    ) {}
}
