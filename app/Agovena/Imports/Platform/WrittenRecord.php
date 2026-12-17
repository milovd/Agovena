<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

/**
 * What a writer made of one source record: the model it created (or linked to, when the
 * merchant mapped the record to something Agovena already had), extra records it created on
 * the way and warnings for the report.
 *
 * Extra records get their own import row so a rollback removes them too. A rollback goes
 * through the entities in reverse import order and through each entity's rows newest first, so
 * an extra the record depends on belongs to an earlier entity (the historical order of a
 * renewal invoice is an order) and an extra that depends on it to the record's own entity (the
 * invoice's payment).
 */
final readonly class WrittenRecord
{
    /**
     * @param  class-string  $modelType
     * @param  list<array{entity: string, id: string, model_type: class-string, model_id: int}>  $extra
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $modelType,
        public int $modelId,
        public bool $linked = false,
        public array $extra = [],
        public array $warnings = [],
    ) {}
}
