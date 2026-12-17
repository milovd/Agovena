<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Events;

use App\Agovena\Recurring\Models\Subscription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A subscription started after its first order was paid.
 */
final class SubscriptionCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Subscription $subscription) {}
}
