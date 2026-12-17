<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use App\Models\SourceImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Runs one step of an import session (dry-run, import or rollback) on the queue. On the sync
 * queue it runs inline. A step is never retried automatically: the merchant sees the outcome
 * and starts it again.
 */
final class ProcessSourceImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const STEPS = ['preview', 'execute', 'rollback'];

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $importId, public readonly string $step)
    {
        $this->afterCommit();
    }

    public function handle(SourceImportManager $manager): void
    {
        $import = SourceImport::query()->find($this->importId);
        if ($import === null) {
            return;
        }

        match ($this->step) {
            'preview' => $manager->runPreview($import),
            'execute' => $manager->runExecute($import),
            'rollback' => $manager->runRollback($import),
            default => null,
        };
    }

    /** A worker that died (timeout, memory) leaves the session busy; mark the step failed. */
    public function failed(?Throwable $exception): void
    {
        $import = SourceImport::query()->find($this->importId);
        if ($import === null || ! $import->isBusy()) {
            return;
        }

        $import->forceFill([
            'status' => match ($this->step) {
                'preview' => SourceImport::DRAFT,
                'rollback' => $import->completed_at !== null ? SourceImport::COMPLETED : SourceImport::FAILED,
                default => SourceImport::FAILED,
            },
            'error' => __('imports.errors.step_failed'),
            'connection_details' => $this->step === 'execute' ? null : $import->connection_details,
        ])->save();
    }
}
