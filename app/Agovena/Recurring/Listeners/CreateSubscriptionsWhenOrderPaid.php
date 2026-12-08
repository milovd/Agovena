<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Listeners;

use App\Agovena\Recurring\SubscriptionService;
use App\Events\OrderPaid;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

final class CreateSubscriptionsWhenOrderPaid implements ShouldQueueAfterCommit
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function handle(OrderPaid $event): void
    {
        $this->subscriptions->createFromPaidOrder($event->order);
        $this->subscriptions->applyPaidRenewal($event->order);
    }
}
