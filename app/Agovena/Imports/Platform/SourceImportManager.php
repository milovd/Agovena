<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Imports\Contracts\ImportSource;
use App\Agovena\Imports\Contracts\ImportSourceReader;
use App\Agovena\Imports\Sources\ImportConnectionCheck;
use App\Agovena\Imports\Sources\ImportSources;
use App\Models\SourceImport;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The life of an import session: connection, test, dry-run, mapping, import, rollback. Status
 * changes are guarded so a double click or a second tab cannot start the same step twice, and
 * the stored connection is removed as soon as it is no longer needed.
 */
final class SourceImportManager
{
    /** Hours a saved connection is kept when the import does not run. */
    public const CONNECTION_TTL_HOURS = 24;

    public function __construct(
        private readonly ImportSources $sources,
        private readonly AuditLogger $audit,
        private readonly PlatformImporter $importer,
        private readonly PlatformImportRollback $rollback,
    ) {}

    public function source(SourceImport $import): ImportSource
    {
        return $this->sources->get((string) $import->source)
            ?? throw new RuntimeException(__('imports.errors.source_unavailable'));
    }

    public function start(string $sourceId, ?User $user): SourceImport
    {
        if ($this->sources->get($sourceId) === null) {
            throw new RuntimeException(__('imports.errors.source_unavailable'));
        }

        $import = SourceImport::query()->create([
            'source' => $sourceId,
            'status' => SourceImport::DRAFT,
            'options' => self::defaultOptions(),
            'created_by' => $user?->id,
        ]);
        $this->audit->log('import.created', $import, ['source' => $sourceId]);

        return $import;
    }

    /** @return array<string, mixed> */
    public static function defaultOptions(): array
    {
        return [
            'existing_customers' => 'skip',
            'invoice_prefix' => '',
            'take_over_renewals' => false,
            'product_links' => [],
        ];
    }

    /** @param  array<string, string>  $connection */
    public function saveConnection(SourceImport $import, #[\SensitiveParameter] array $connection): void
    {
        $this->assertStatus($import, [SourceImport::DRAFT, SourceImport::PREVIEWED]);
        $import->forceFill([
            'connection_details' => $connection,
            'connection_expires_at' => now()->addHours(self::CONNECTION_TTL_HOURS),
            'status' => SourceImport::DRAFT,
            'preview' => null,
            'error' => null,
        ])->save();
    }

    public function testConnection(SourceImport $import): ImportConnectionCheck
    {
        if (! $import->hasConnection()) {
            return ImportConnectionCheck::failed(__('imports.errors.connection_missing'));
        }

        try {
            $check = $this->source($import)->testConnection($import->connection_details ?? []);
        } catch (Throwable $exception) {
            Log::warning('Import source connection test failed.', ['source' => $import->source, 'exception' => $exception::class]);
            $check = ImportConnectionCheck::failed(__('imports.errors.connection_failed'));
        }

        $import->forceFill(['progress' => ['check' => $check->toArray()]])->save();
        $this->audit->log('import.connection_tested', $import, ['source' => $import->source, 'ok' => $check->ok]);

        return $check;
    }

    /** @param  array<string, mixed>  $options */
    public function saveOptions(SourceImport $import, array $options): void
    {
        $this->assertStatus($import, [SourceImport::DRAFT, SourceImport::PREVIEWED]);
        $import->forceFill(['options' => [...self::defaultOptions(), ...$options]])->save();
    }

    public function forgetConnection(SourceImport $import): void
    {
        $import->forgetConnection();
        $this->audit->log('import.connection_forgotten', $import, ['source' => $import->source]);
    }

    /**
     * Move the session to $to when it is in one of $from; false when another request was first.
     *
     * @param  list<string>  $from
     */
    public function claim(SourceImport $import, array $from, string $to): bool
    {
        $claimed = SourceImport::query()
            ->whereKey($import->id)
            ->whereIn('status', $from)
            ->update(['status' => $to, 'error' => null, 'updated_at' => now()]) === 1;
        $import->refresh();

        return $claimed;
    }

    public function runPreview(SourceImport $import): void
    {
        if ($import->status !== SourceImport::PREVIEWING) {
            return;
        }

        try {
            $reader = $this->open($import);
            try {
                $summary = $this->importer->preview($import, $reader);
            } finally {
                $reader->close();
            }
        } catch (Throwable $exception) {
            $this->fail($import, $exception, SourceImport::DRAFT, forget: false);

            return;
        }

        $import->forceFill([
            'status' => SourceImport::PREVIEWED,
            'preview' => $summary,
            'previewed_at' => now(),
        ])->save();
        $this->audit->log('import.previewed', $import, ['source' => $import->source, 'totals' => $summary['totals']]);
    }

    public function runExecute(SourceImport $import): void
    {
        if ($import->status !== SourceImport::RUNNING) {
            return;
        }

        $import->forceFill(['started_at' => now(), 'progress' => null])->save();
        $this->audit->log('import.started', $import, ['source' => $import->source]);

        try {
            $reader = $this->open($import);
            try {
                $summary = $this->importer->execute($import, $reader, function (array $progress) use ($import): void {
                    $import->forceFill(['progress' => $progress])->saveQuietly();
                });
            } finally {
                $reader->close();
            }
        } catch (Throwable $exception) {
            $this->fail($import, $exception, SourceImport::FAILED, forget: true);

            return;
        }

        $import->forceFill([
            'status' => SourceImport::COMPLETED,
            'result' => $summary,
            'completed_at' => now(),
            'connection_details' => null,
            'connection_expires_at' => null,
        ])->save();
        $this->audit->log('import.completed', $import, ['source' => $import->source, 'totals' => $summary['totals']]);
    }

    public function runRollback(SourceImport $import): void
    {
        if ($import->status !== SourceImport::ROLLING_BACK) {
            return;
        }

        try {
            $counts = $this->rollback->handle($import);
        } catch (Throwable $exception) {
            $previous = $import->completed_at !== null ? SourceImport::COMPLETED : SourceImport::FAILED;
            $this->fail($import, $exception, $previous, forget: false);

            return;
        }

        $import->forceFill([
            'status' => SourceImport::ROLLED_BACK,
            'rolled_back_at' => now(),
            'connection_details' => null,
            'connection_expires_at' => null,
        ])->save();
        $this->audit->log('import.rolled_back', $import, ['source' => $import->source, 'rows' => $counts]);
    }

    public function forgetExpiredConnections(): int
    {
        $count = 0;
        SourceImport::query()
            ->whereNotNull('connection_details')
            ->where('connection_expires_at', '<', now())
            ->whereNotIn('status', SourceImport::BUSY)
            ->each(function (SourceImport $import) use (&$count): void {
                $import->forgetConnection();
                $count++;
            });

        return $count;
    }

    private function open(SourceImport $import): ImportSourceReader
    {
        if (! $import->hasConnection()) {
            throw new RuntimeException(__('imports.errors.connection_missing'));
        }

        return $this->source($import)->open($import->connection_details ?? []);
    }

    /**
     * Store a message that is safe to show. Sources throw RuntimeExceptions with safe messages;
     * anything else may carry connection or query details and is replaced.
     */
    private function fail(SourceImport $import, Throwable $exception, string $status, bool $forget): void
    {
        Log::warning('Import step failed.', ['source' => $import->source, 'import' => $import->id, 'exception' => $exception::class]);
        $message = $exception::class === RuntimeException::class
            ? mb_substr($exception->getMessage(), 0, 500)
            : __('imports.errors.step_failed');

        $attributes = ['status' => $status, 'error' => $message];
        if ($forget) {
            $attributes['connection_details'] = null;
            $attributes['connection_expires_at'] = null;
        }
        $import->forceFill($attributes)->save();
        $this->audit->log('import.failed', $import, ['source' => $import->source, 'status' => $status], outcome: 'failure');
    }

    /** @param  list<string>  $statuses */
    private function assertStatus(SourceImport $import, array $statuses): void
    {
        if (! in_array($import->status, $statuses, true)) {
            throw new RuntimeException(__('imports.errors.wrong_step'));
        }
    }
}
