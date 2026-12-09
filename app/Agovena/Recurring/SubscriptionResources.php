<?php

declare(strict_types=1);

namespace App\Agovena\Recurring;

use App\Agovena\Recurring\Contracts\SubscriptionResourceSource;
use Illuminate\Support\Collection;
use stdClass;

/**
 * The resources Modules deliver under subscriptions. Modules register a
 * SubscriptionResourceSource; subscriptions link and list their resources through here.
 *
 * A fallback source only answers while no regular source has registered for its Module.
 * Core uses that to keep Modules that predate this registry working until they register
 * their own source.
 */
final class SubscriptionResources
{
    /** @var list<SubscriptionResourceSource> */
    private array $sources = [];

    /** @var list<SubscriptionResourceSource> */
    private array $fallbacks = [];

    public function register(SubscriptionResourceSource $source): void
    {
        $this->sources[] = $source;
    }

    public function registerFallback(SubscriptionResourceSource $source): void
    {
        $this->fallbacks[] = $source;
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
        foreach ($this->activeSources() as $source) {
            $source->linkOrderItem($subscriptionId, $orderItemId);
        }
    }

    /**
     * @return Collection<int, stdClass> per source in registration order
     */
    public function forSubscription(int $subscriptionId): Collection
    {
        $resources = collect();
        foreach ($this->activeSources() as $source) {
            $resources = $resources->concat($source->forSubscription($subscriptionId));
        }

        return $resources->values();
    }

    /**
     * @return list<SubscriptionResourceSource>
     */
    private function activeSources(): array
    {
        $sources = $this->sources;
        foreach ($this->fallbacks as $fallback) {
            if (! $this->hasSourceFor($fallback->moduleId())) {
                $sources[] = $fallback;
            }
        }

        return $sources;
    }
}
