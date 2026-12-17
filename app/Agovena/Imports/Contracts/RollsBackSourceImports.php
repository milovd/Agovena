<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Contracts;

use DateTimeInterface;

/**
 * Optional for an ImportTarget: rolls back a record that an import from another platform
 * created. Unlike ImportTarget::rollback(), the record may carry the history the import gave it
 * (a status, a remote reference); it may only be removed when nothing changed it after the
 * import created it.
 */
interface RollsBackSourceImports
{
    /**
     * Delete the record when it is unchanged since $importedAt and nothing outside the import
     * refers to it. Return quietly when it is already gone; throw a RuntimeException with a
     * message that is safe to show when it cannot be removed, which undoes the whole rollback.
     */
    public function rollbackSourceImport(string $modelType, int $id, DateTimeInterface $importedAt): void;
}
