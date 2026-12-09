<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Contracts;

use Illuminate\Support\Collection;
use stdClass;

/**
 * Resources a Module delivers under a subscription, such as provisioned services. The
 * Module registers it with SubscriptionResources when it boots, so Core links new
 * subscriptions to them and lists them to the customer without knowing the Module's tables.
 */
interface SubscriptionResourceSource
{
    /** The id of the Module these resources belong to. */
    public function moduleId(): string;

    /** Link the resources created for this order item to the subscription that bills it. */
    public function linkOrderItem(int $subscriptionId, int $orderItemId): void;

    /**
     * The resources linked to this subscription, newest first. Each row has id, number,
     * status and product_id.
     *
     * @return Collection<int, stdClass>
     */
    public function forSubscription(int $subscriptionId): Collection;
}
