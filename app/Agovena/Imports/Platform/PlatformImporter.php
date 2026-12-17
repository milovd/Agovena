<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use App\Agovena\Imports\Contracts\ImportSourceReader;
use App\Agovena\Imports\Platform\Writers\CategoryWriter;
use App\Agovena\Imports\Platform\Writers\CreditBalanceWriter;
use App\Agovena\Imports\Platform\Writers\CustomerWriter;
use App\Agovena\Imports\Platform\Writers\DiscountCodeWriter;
use App\Agovena\Imports\Platform\Writers\DomainWriter;
use App\Agovena\Imports\Platform\Writers\InvoiceWriter;
use App\Agovena\Imports\Platform\Writers\OrderWriter;
use App\Agovena\Imports\Platform\Writers\ProductWriter;
use App\Agovena\Imports\Platform\Writers\RecordWriter;
use App\Agovena\Imports\Platform\Writers\ServiceWriter;
use App\Agovena\Imports\Platform\Writers\SubscriptionWriter;
use App\Agovena\Imports\Platform\Writers\TicketWriter;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Agovena\Settings\SettingsRepository;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SourceImport;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Runs an import from another platform: every record of every entity, in dependency order,
 * each in its own transaction so one bad record does not stop the rest.
 *
 * The dry-run is the same run inside a transaction that is rolled back at the end, so it finds
 * exactly the conflicts, errors and references the real import would.
 */
final class PlatformImporter
{
    /** Conflicts and errors listed in a summary; counts are always complete. */
    private const LISTED = 200;

    /** Labels listed per warning. */
    private const SAMPLES = 5;

    /** Products listed for the mapping step. */
    private const MAPPABLE = 500;

    /** @var array<string, class-string<RecordWriter>> */
    public const WRITERS = [
        'category' => CategoryWriter::class,
        'product' => ProductWriter::class,
        'customer' => CustomerWriter::class,
        'discount_code' => DiscountCodeWriter::class,
        'order' => OrderWriter::class,
        'invoice' => InvoiceWriter::class,
        'credit_balance' => CreditBalanceWriter::class,
        'subscription' => SubscriptionWriter::class,
        'service' => ServiceWriter::class,
        'domain' => DomainWriter::class,
        'ticket' => TicketWriter::class,
    ];

    /** How often (in records) the progress callback runs. */
    private const PROGRESS_EVERY = 50;

    /** The last import row line of the current run. */
    private int $line = 0;

    public function __construct(
        private readonly Container $container,
        private readonly SettingsRepository $settings,
    ) {}

    /** @return array<string, mixed> */
    public function preview(SourceImport $import, ImportSourceReader $reader): array
    {
        DB::beginTransaction();
        try {
            return $this->process($import, $reader, dryRun: true, progress: null);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  (Closure(array<string, mixed>): void)|null  $progress
     * @return array<string, mixed>
     */
    public function execute(SourceImport $import, ImportSourceReader $reader, ?Closure $progress = null): array
    {
        return $this->process($import, $reader, dryRun: false, progress: $progress);
    }

    public function writer(string $entity): RecordWriter
    {
        $class = self::WRITERS[$entity] ?? throw new InvalidArgumentException('Unknown import entity.');

        return $this->container->make($class);
    }

    /**
     * @param  (Closure(array<string, mixed>): void)|null  $progress
     * @return array<string, mixed>
     */
    private function process(SourceImport $import, ImportSourceReader $reader, bool $dryRun, ?Closure $progress): array
    {
        $source = (string) $import->source;
        $startedAt = CarbonImmutable::now();
        $run = ImportRun::query()->create([
            'source_import_id' => $import->id,
            'source' => $source,
            'entity' => 'platform',
            'mode' => $dryRun ? 'dry_run' : 'execute',
            'status' => 'running',
            'started_at' => $startedAt,
        ]);
        $context = new WriteContext(
            source: $source,
            options: $import->options ?? [],
            baseCurrency: strtoupper((string) $this->settings->get('general', 'base_currency', 'EUR')),
            references: new SourceReferences($source),
            startedAt: $startedAt,
            dryRun: $dryRun,
        );

        $summary = [
            'entities' => [],
            'conflicts' => [],
            'errors' => [],
            'warnings' => [],
            'products' => [],
            'totals' => ['found' => 0, 'imported' => 0, 'linked' => 0, 'existing' => 0, 'skipped' => 0, 'conflicts' => 0, 'failed' => 0],
        ];
        $provided = $reader->entities();
        $this->line = 0;
        $progressState = ['entities' => []];

        foreach (SourceRecord::ENTITIES as $entity) {
            if (! in_array($entity, $provided, true)) {
                continue;
            }
            $writer = $this->writer($entity);
            $total = $reader->count($entity);
            $counts = ['found' => 0, 'imported' => 0, 'linked' => 0, 'existing' => 0, 'skipped' => 0, 'conflicts' => 0, 'failed' => 0];
            $progressState['entity'] = $entity;
            $progressState['done'] = 0;
            $progressState['total'] = $total;

            foreach ($reader->records($entity) as $record) {
                if ($record->entity !== $entity) {
                    throw new RuntimeException('The import source returned a record of another entity.');
                }
                $counts['found']++;
                $outcome = $this->importRecord($run, $writer, $record, $context, $summary);
                $counts[$outcome]++;
                if ($entity === 'product' && count($summary['products']) < self::MAPPABLE) {
                    $summary['products'][] = ['id' => $record->id, 'label' => mb_substr($record->label, 0, 160)];
                }

                $progressState['done']++;
                if ($progress !== null && $progressState['done'] % self::PROGRESS_EVERY === 0) {
                    $progress($progressState);
                }
            }

            $summary['entities'][$entity] = $counts;
            foreach ($counts as $key => $value) {
                $summary['totals'][$key] += $value;
            }
            $progressState['entities'][$entity] = $counts;
            $progressState['done'] = $progressState['total'] = $counts['found'];
            if ($progress !== null) {
                $progress($progressState);
            }
        }

        $run->update([
            'status' => 'completed',
            'read' => $summary['totals']['found'],
            'valid' => $summary['totals']['imported'] + $summary['totals']['linked'],
            'duplicates' => $summary['totals']['existing'],
            'errors' => $summary['totals']['failed'] + $summary['totals']['conflicts'],
            'completed_at' => now(),
        ]);
        $summary['run_id'] = $dryRun ? null : $run->id;

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return 'imported'|'linked'|'existing'|'skipped'|'conflicts'|'failed'
     */
    private function importRecord(ImportRun $run, RecordWriter $writer, SourceRecord $record, WriteContext $context, array &$summary): string
    {
        $externalId = $context->externalId($record->id);
        if ($record->skipReason !== null) {
            $this->warn($summary, $record->skipReason, $record->label);

            return 'skipped';
        }
        if ($this->alreadyImported($context->source, $record->entity, $externalId)) {
            return 'existing';
        }
        foreach ($record->warnings as $warning) {
            $this->warn($summary, $warning, $record->label);
        }

        $row = $run->rows()->create([
            'line' => ++$this->line,
            'entity' => $record->entity,
            'external_id' => $externalId,
            'status' => 'pending',
            'payload' => ['label' => mb_substr($record->label, 0, 160)],
        ]);

        try {
            $written = DB::transaction(function () use ($writer, $record, $context, $run, $row, $externalId): WrittenRecord {
                $written = $writer->write($record, $context);
                if (! $this->reserve($run, $row, $record->entity, $externalId)) {
                    throw new RuntimeException('This record was imported at the same time by another import.');
                }

                foreach ($written->extra as $extra) {
                    $extraRow = $run->rows()->create([
                        'line' => ++$this->line,
                        'entity' => $extra['entity'],
                        'external_id' => $context->externalId($extra['id']),
                        'status' => 'imported',
                        'imported_model_type' => $extra['model_type'],
                        'imported_model_id' => $extra['model_id'],
                        'payload' => ['label' => mb_substr($record->label, 0, 160), 'part_of' => $row->external_id],
                    ]);
                    if (! $this->reserve($run, $extraRow, $extra['entity'], (string) $extraRow->external_id)) {
                        throw new RuntimeException('This record was imported at the same time by another import.');
                    }
                    $context->references->remember($extra['entity'], $extra['id'], $extra['model_type'], $extra['model_id']);
                }

                $row->update([
                    'status' => $written->linked ? 'linked' : 'imported',
                    'imported_model_type' => $written->modelType,
                    'imported_model_id' => $written->modelId,
                ]);

                return $written;
            });
        } catch (SkippedRecord $skipped) {
            $row->update(['status' => 'skipped', 'error' => $skipped->warning]);
            $this->warn($summary, $skipped->warning, $record->label);

            return 'skipped';
        } catch (ImportConflict $conflict) {
            $row->update(['status' => 'failed', 'error' => $this->safe($conflict->getMessage())]);
            $this->listIssue($summary, 'conflicts', $record, $conflict->getMessage(), $conflict->kind);

            return 'conflicts';
        } catch (InvalidArgumentException|ValidationException|RuntimeException $exception) {
            $message = $exception instanceof ValidationException
                ? (string) collect($exception->errors())->flatten()->first()
                : $exception->getMessage();
            $row->update(['status' => 'failed', 'error' => $this->safe($message)]);
            $this->listIssue($summary, 'errors', $record, $message);

            return 'failed';
        } catch (Throwable $exception) {
            // Database and other unexpected errors can carry values in their message: store a
            // fixed text and log only the exception class.
            Log::warning('An import record could not be written.', ['source' => $context->source, 'entity' => $record->entity, 'exception' => $exception::class]);
            $row->update(['status' => 'failed', 'error' => 'The record could not be written.']);
            $this->listIssue($summary, 'errors', $record, 'The record could not be written.');

            return 'failed';
        }

        $context->references->remember($record->entity, $record->id, $written->modelType, $written->modelId);
        foreach ($written->warnings as $warning) {
            $this->warn($summary, $warning, $record->label);
        }

        return $written->linked ? 'linked' : 'imported';
    }

    private function alreadyImported(string $source, string $entity, string $externalId): bool
    {
        return DB::table('import_identity_reservations')
            ->where('source', $source)
            ->where('entity', $entity)
            ->where('external_id', $externalId)
            ->exists();
    }

    private function reserve(ImportRun $run, ImportRow $row, string $entity, string $externalId): bool
    {
        return DB::table('import_identity_reservations')->insertOrIgnore([[
            'source' => $run->source,
            'entity' => $entity,
            'external_id' => $externalId,
            'import_run_id' => $run->id,
            'import_row_id' => $row->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]]) === 1;
    }

    /** @param  array<string, mixed>  $summary */
    private function warn(array &$summary, string $code, string $label): void
    {
        $summary['warnings'][$code] ??= ['count' => 0, 'samples' => []];
        $summary['warnings'][$code]['count']++;
        if (count($summary['warnings'][$code]['samples']) < self::SAMPLES) {
            $summary['warnings'][$code]['samples'][] = mb_substr($label, 0, 120);
        }
    }

    /** @param  array<string, mixed>  $summary */
    private function listIssue(array &$summary, string $list, SourceRecord $record, string $message, ?string $kind = null): void
    {
        if (count($summary[$list]) >= self::LISTED) {
            return;
        }
        $summary[$list][] = array_filter([
            'entity' => $record->entity,
            'id' => $record->id,
            'label' => mb_substr($record->label, 0, 160),
            'message' => $this->safe($message),
            'kind' => $kind,
        ], static fn (?string $value): bool => $value !== null);
    }

    private function safe(string $message): string
    {
        return mb_substr(trim($message) !== '' ? trim($message) : 'The record could not be imported.', 0, 300);
    }
}
