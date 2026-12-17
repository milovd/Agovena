<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Admin\Contracts\GettingStartedStepSource;

/**
 * The getting started steps Modules add to the Admin checklist. Modules register a
 * GettingStartedStepSource; the checklist reads the steps from here in position order.
 */
final class GettingStartedSteps
{
    /** @var list<GettingStartedStepSource> */
    private array $sources = [];

    public function register(GettingStartedStepSource $source): void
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

    /**
     * @return list<GettingStartedItem> by position, registration order breaks ties
     */
    public function items(): array
    {
        $sources = $this->sources;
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
