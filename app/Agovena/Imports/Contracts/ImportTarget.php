<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Contracts;

use App\Agovena\Imports\ImportCandidate;
use App\Agovena\Imports\ImportReferences;

/**
 * Imports records a Module owns, such as Provisioning's service instances, and rolls them
 * back. The Module registers it with ImportTargets when it boots, so Core imports and rolls
 * back those records without knowing the Module's models or tables.
 *
 * Core's own entities (customer, product, order and so on) always take precedence: a target
 * cannot replace them.
 */
interface ImportTarget
{
    /** The id of the Module that owns the imported records. */
    public function moduleId(): string;

    /**
     * The import entities this target creates, for example ["service_instance", "service"].
     *
     * @return list<string>
     */
    public function entities(): array;

    /**
     * Create the record for one candidate. Runs inside the import's transaction. Throw an
     * InvalidArgumentException with a message that is safe to store on the import row to fail
     * the row; references to records imported earlier resolve through $references.
     *
     * @return array{0: class-string, 1: int} the model type and id stored on the import row
     */
    public function create(ImportCandidate $candidate, ImportReferences $references): array;

    /** Whether this target rolls back imported records of this model type. */
    public function rollsBack(string $modelType): bool;

    /**
     * Delete an imported record during a rollback. Runs inside the rollback's transaction.
     * Return quietly when the record is already gone; throw a RuntimeException when it gained
     * dependencies or history and can no longer be removed safely, which undoes the rollback.
     */
    public function rollback(string $modelType, int $id): void;
}
