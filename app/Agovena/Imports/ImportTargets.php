<?php

declare(strict_types=1);

namespace App\Agovena\Imports;

use App\Agovena\Imports\Contracts\ImportTarget;

/**
 * The import targets Modules add for the records they own. Modules register an ImportTarget;
 * imports and rollbacks of entities outside Core resolve their target here, the first
 * registered target winning when two claim the same entity or model type.
 */
final class ImportTargets
{
    /** @var list<ImportTarget> */
    private array $targets = [];

    public function register(ImportTarget $target): void
    {
        $this->targets[] = $target;
    }

    public function hasTargetFor(string $moduleId): bool
    {
        foreach ($this->targets as $target) {
            if ($target->moduleId() === $moduleId) {
                return true;
            }
        }

        return false;
    }

    public function forEntity(string $entity): ?ImportTarget
    {
        foreach ($this->targets as $target) {
            if (in_array($entity, $target->entities(), true)) {
                return $target;
            }
        }

        return null;
    }

    public function forModelType(string $modelType): ?ImportTarget
    {
        foreach ($this->targets as $target) {
            if ($target->rollsBack($modelType)) {
                return $target;
            }
        }

        return null;
    }
}
