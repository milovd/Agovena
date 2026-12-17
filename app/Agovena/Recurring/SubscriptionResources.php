<?php

declare(strict_types=1);

namespace App\Agovena\Recurring;

use App\Agovena\Recurring\Contracts\SubscriptionResourceSource;
use Illuminate\Support\Collection;
use stdClass;

/**
 * The resources Modules deliver under subscriptions. Modules register a
 * SubscriptionResourceSource; subscriptions link and list their resources through here.
 */
final class SubscriptionResources
{
    /** @var list<SubscriptionResourceSource> */
    private array $sources = [];

    public function register(SubscriptionResourceSource $source): void
    {
        $this->sources[] = $source;
    }

    public function hasSourceFor(string $moduleId): bool
    {
        foreach ($this->sources as $source) {
            if ($source->moduleId() === $moduleId) {
                return true;
            }
        }

        return false;
    }

    public function linkOrderItem(int $subscriptionId, int $orderItemId): void
    {
        foreach ($this->sources as $source) {
            $source->linkOrderItem($subscriptionId, $orderItemId);
        }
    }

    /**
     * @return Collection<int, stdClass> per source in registration order
     */
    public function forSubscription(int $subscriptionId): Collection
    {
        $resources = collect();
        foreach ($this->sources as $source) {
            $resources = $resources->concat($source->forSubscription($subscriptionId));
        }

        return $resources->values();
    }
}
