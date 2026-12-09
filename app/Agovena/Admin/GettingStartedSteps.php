<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Admin\Contracts\GettingStartedStepSource;

/**
 * The getting started steps Modules add to the Admin checklist. Modules register a
 * GettingStartedStepSource; the checklist reads the steps from here in position order.
 *
 * A fallback source only answers while no regular source has registered for its Module.
 * Core uses that to keep Modules that predate this registry working until they register
 * their own step.
 */
final class GettingStartedSteps
{
    /** @var list<GettingStartedStepSource> */
    private array $sources = [];

    /** @var list<GettingStartedStepSource> */
    private array $fallbacks = [];

    public function register(GettingStartedStepSource $source): void
    {
        $this->sources[] = $source;
    }

    public function registerFallback(GettingStartedStepSource $source): void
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

    /**
     * @return list<GettingStartedItem> by position, registration order breaks ties
     */
    public function items(): array
    {
        $sources = $this->sources;
        foreach ($this->fallbacks as $fallback) {
            if (! $this->hasSourceFor($fallback->moduleId())) {
                $sources[] = $fallback;
            }
        }

        usort($sources, static fn (GettingStartedStepSource $a, GettingStartedStepSource $b): int => $a->position() <=> $b->position());

        $items = [];
        foreach ($sources as $source) {
            $item = $source->item();
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }
}
