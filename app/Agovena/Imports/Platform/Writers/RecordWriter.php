<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use DateTimeInterface;

/**
 * Turns one canonical source record into Agovena records, and removes them again on rollback.
 * write() runs inside the record's own transaction; throw an InvalidArgumentException (or an
 * ImportConflict) with a message that is safe to show to fail just this record.
 */
interface RecordWriter
{
    public function entity(): string;

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord;

    /**
     * Remove a record this writer created, when nothing changed it after $importedAt. Throw a
     * RuntimeException with a safe message otherwise; the whole rollback is then undone.
     *
     * @param  class-string|string  $modelType
     */
    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void;
}
