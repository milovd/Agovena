<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Contracts;

use App\Agovena\Imports\Sources\SourceRecord;

/**
 * A read-only session on an import source. Core asks for the records of each entity in the
 * order of SourceRecord::ENTITIES, so a record only refers to records of earlier entities (an
 * invoice to its customer and order, a service to its subscription).
 */
interface ImportSourceReader
{
    /**
     * The entities this source provides, a subset of SourceRecord::ENTITIES.
     *
     * @return list<string>
     */
    public function entities(): array;

    /** How many records records($entity) yields, for progress. */
    public function count(string $entity): int;

    /**
     * The records of one entity, read in batches so a large source does not fill memory.
     *
     * @return iterable<SourceRecord>
     */
    public function records(string $entity): iterable;

    /** Close the session. Core calls it when the import finished or failed. */
    public function close(): void;
}
