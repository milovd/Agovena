<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use App\Agovena\Imports\Sources\SourceRecord;
use App\Models\ImportIdentityReservation;
use App\Models\ImportRow;
use App\Models\SourceImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Removes what an import from another platform created, in reverse import order (tickets
 * before services, invoices before orders, customers before products) and newest first within
 * an entity. Records the import linked to (existing customers, mapped products) are left
 * alone. The rollback is all or nothing: when one record changed after the import, nothing is
 * removed and the exception says which record.
 */
final class PlatformImportRollback
{
    public function __construct(private readonly PlatformImporter $importer) {}

    /** @return array<string, int> rolled back rows per entity */
    public function handle(SourceImport $import): array
    {
        $runs = $import->runs()->where('mode', 'execute')->get();
        $runIds = $runs->pluck('id')->all();
        // Changes the import itself made while it ran (an order marked paid by its invoice) are
        // part of the import; only a change after the run finished blocks the rollback.
        $importedAt = [];
        foreach ($runs as $run) {
            $importedAt[$run->id] = $run->completed_at !== null
                ? CarbonImmutable::instance($run->completed_at)
                : CarbonImmutable::parse((string) (ImportRow::query()->where('import_run_id', $run->id)->max('updated_at') ?? now()));
        }
        $counts = [];

        DB::transaction(function () use ($runIds, $importedAt, &$counts): void {
            foreach (array_reverse(SourceRecord::ENTITIES) as $entity) {
                $writer = $this->importer->writer($entity);
                $rows = ImportRow::query()
                    ->whereIn('import_run_id', $runIds)
                    ->where('entity', $entity)
                    ->whereIn('status', ['imported', 'linked'])
                    ->lazyByIdDesc(500, 'id');

                foreach ($rows as $row) {
                    if ($row->status === 'imported' && $row->imported_model_type !== null && $row->imported_model_id !== null) {
                        $writer->rollback((string) $row->imported_model_type, (int) $row->imported_model_id, $importedAt[$row->import_run_id]);
                        $counts[$entity] = ($counts[$entity] ?? 0) + 1;
                    }
                    $row->update(['status' => 'rolled_back']);
                }
            }

            ImportIdentityReservation::query()->whereIn('import_run_id', $runIds)->delete();
            DB::table('import_runs')->whereIn('id', $runIds)->update(['status' => 'rolled_back', 'updated_at' => now()]);
        });

        return $counts;
    }
}
