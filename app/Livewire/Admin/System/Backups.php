<?php

declare(strict_types=1);

namespace App\Livewire\Admin\System;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Backups\BackupActionResult;
use App\Agovena\Backups\BackupManager;
use App\Agovena\Backups\BackupSchedule;
use App\Agovena\Backups\DatabaseBackupManager;
use App\Agovena\Operations\SchedulerHealth;
use App\Agovena\Settings\SettingsRepository;
use App\Livewire\Concerns\RequiresRecentPassword;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

final class Backups extends Component
{
    use AuthorizesRequests;
    use RequiresRecentPassword {
        confirmRecentPassword as protected confirmRecentPasswordAfterAuthorization;
    }

    /** Backups listed (and selectable) on the page; bulk selections are capped at this. */
    private const LISTED_LIMIT = 100;

    public string $lastResult = '';

    /** @var array<int, mixed> */
    public array $selectedBackupPaths = [];

    /** @var array{deleted: int, kept: int, skipped: int}|null */
    #[Locked]
    public ?array $bulkDeleteResult = null;

    public string $backupInterval = BackupSchedule::DEFAULT_INTERVAL;

    public function mount(BackupSchedule $schedule): void
    {
        $this->authorize('backups.view');
        $this->backupInterval = $schedule->interval();
    }

    public function createBackup(DatabaseBackupManager $backupManager): void
    {
        $this->authorize('backups.manage');

        $result = $backupManager->backupConfiguredDatabase();
        if ($result->success) {
            app(AuditLogger::class)->log('backup.created', null, ['backup' => basename((string) $result->path)]);
            $this->lastResult = 'success';
            session()->flash('status', __('admin.backups.created'));

            return;
        }

        $this->lastResult = 'error';
        session()->flash('error', $result->errorCode === 'dump_client_missing'
            ? __('admin.backups.dump_client_missing', ['client' => (string) config('agovena.backups.mysql_dump_binary', 'mysqldump')])
            : __('admin.backups.failed', ['code' => $result->errorCode ?? 'unknown']));
    }

    public function saveSchedule(SettingsRepository $settings): void
    {
        $this->authorize('backups.manage');
        $this->validate([
            'backupInterval' => ['required', 'string', Rule::in(BackupSchedule::INTERVALS)],
        ]);

        $settings->set(BackupSchedule::SETTING_GROUP, BackupSchedule::SETTING_KEY, $this->backupInterval);
        session()->flash('status', __('admin.backups.schedule_saved'));
    }

    public function deleteBackup(string $path): void
    {
        $this->authorize('backups.manage');

        if (! $this->requireRecentPassword('completeDeleteBackup', ['path' => $path])) {
            return;
        }

        $this->completeDeleteBackup($path, app(BackupManager::class));
    }

    public function completeDeleteBackup(string $path, BackupManager $backupManager): void
    {
        $this->authorize('backups.manage');
        if (! $this->requireRecentPassword('completeDeleteBackup', ['path' => $path])) {
            return;
        }

        $result = $backupManager->deleteBackup($path);
        if ($result->success) {
            app(AuditLogger::class)->log('backup.deleted', null, ['backup' => basename($path)]);
        }

        $this->reportAction($result, __('admin.backups.deleted'));
    }

    /**
     * Bulk counterpart of deleteBackup(): only artifacts listed on this page are accepted and each one
     * goes through BackupManager::deleteBackup(). Unknown or traversal paths are skipped, artifacts the
     * manager refuses to delete are kept. Restore is intentionally never offered in bulk.
     */
    public function bulkDeleteBackups(BackupManager $backupManager): void
    {
        $this->authorize('backups.manage');

        if (count($this->selectedBackupPaths) > self::LISTED_LIMIT) {
            throw ValidationException::withMessages(['selectedBackupPaths' => __('admin.backups.bulk_limit', ['max' => self::LISTED_LIMIT])]);
        }
        $paths = array_filter(
            $this->selectedBackupPaths,
            static fn (mixed $path): bool => is_string($path) && $path !== '',
        );
        $invalid = count($this->selectedBackupPaths) - count($paths);
        $requested = array_values(array_unique($paths));
        if ($requested === [] && $invalid === 0) {
            throw ValidationException::withMessages(['selectedBackupPaths' => __('admin.backups.bulk_empty')]);
        }

        // The selection stays while the password modal is open, so the retry deletes the same artifacts.
        if (! $this->requireRecentPassword('bulkDeleteBackups')) {
            return;
        }

        $listed = array_column($this->listedBackupFiles(), 'path');
        $result = ['deleted' => 0, 'kept' => 0, 'skipped' => $invalid];
        foreach ($requested as $path) {
            /** @var string $path */
            if (! in_array($path, $listed, true)) {
                $result['skipped']++;

                continue;
            }
            if ($backupManager->deleteBackup($path)->success) {
                app(AuditLogger::class)->log('backup.deleted', null, ['backup' => basename($path), 'bulk' => true]);
                $result['deleted']++;
            } else {
                $result['kept']++;
            }
        }

        $this->selectedBackupPaths = [];
        $this->bulkDeleteResult = $result;
    }

    public function restoreBackup(string $path): void
    {
        $this->authorize('backups.manage');

        if (! $this->requireRecentPassword('completeRestoreBackup', ['path' => $path])) {
            return;
        }

        $this->completeRestoreBackup($path, app(BackupManager::class));
    }

    public function completeRestoreBackup(string $path, BackupManager $backupManager): void
    {
        $this->authorize('backups.manage');
        if (! $this->requireRecentPassword('completeRestoreBackup', ['path' => $path])) {
            return;
        }

        $result = $backupManager->restoreBackup($path);
        // Written after the restore, so the entry lands in the restored database.
        if ($result->success) {
            app(AuditLogger::class)->log('backup.restored', null, ['backup' => basename($path)]);
        } else {
            app(AuditLogger::class)->log('backup.restore_failed', null, [
                'backup' => basename($path),
                'error_code' => $result->errorCode ?? 'unknown',
            ], outcome: 'failure');
        }

        $this->reportAction($result, __('admin.backups.restored'));
    }

    public function confirmRecentPassword(): void
    {
        $this->authorize('backups.manage');
        $this->confirmRecentPasswordAfterAuthorization();
    }

    private function reportAction(BackupActionResult $result, string $successMessage): void
    {
        $this->lastResult = $result->success ? 'success' : 'error';
        session()->flash(
            $result->success ? 'status' : 'error',
            match (true) {
                $result->success => $successMessage,
                $result->errorCode === 'restore_client_missing' => __('admin.backups.restore_client_missing', [
                    'client' => (string) config('agovena.backups.mysql_restore_binary', 'mysql'),
                ]),
                default => __('admin.backups.action_failed', ['code' => $result->errorCode ?? 'unknown']),
            },
        );
    }

    /**
     * @return array<int, array{name: string, path: string, modifiedAt: int, size: int}>
     */
    private function listedBackupFiles(): array
    {
        return array_slice($this->backupFiles(), 0, self::LISTED_LIMIT);
    }

    /**
     * @return array<int, array{name: string, path: string, modifiedAt: int, size: int}>
     */
    private function backupFiles(): array
    {
        $diskName = (string) config('agovena.backups.disk', 'local');
        $directory = trim((string) config('agovena.backups.directory', 'backups'), '/');
        $prefix = $directory === '' ? '' : $directory.'/';

        try {
            $disk = Storage::disk($diskName);
            $files = [];

            foreach ($disk->files($directory) as $path) {
                if (! str_starts_with($path, $prefix.'database-')
                    || $path !== $prefix.basename($path)
                    || preg_match('/^database-(sqlite|mysql)-[A-Za-z0-9_-]+\.enc$/', basename($path)) !== 1
                ) {
                    continue;
                }

                try {
                    $files[] = [
                        'name' => basename($path),
                        'path' => $path,
                        'modifiedAt' => $disk->lastModified($path),
                        'size' => $disk->size($path),
                    ];
                } catch (Throwable) {
                    continue;
                }
            }
        } catch (Throwable) {
            return [];
        }

        usort($files, static fn (array $left, array $right): int => $right['modifiedAt'] <=> $left['modifiedAt']);

        return $files;
    }

    public function render(AdminRegistrar $admin, SchedulerHealth $scheduler): View
    {
        $this->authorize('backups.view');

        $allFiles = $this->backupFiles();
        $files = array_slice($allFiles, 0, self::LISTED_LIMIT);
        $lastHeartbeat = $scheduler->lastHeartbeat();
        $schedulerHealthy = $lastHeartbeat !== null && $lastHeartbeat->gte(now()->subMinutes(10));

        return view('livewire.admin.system.backups', [
            'files' => $files,
            'availableCount' => count($allFiles),
            'databaseDriver' => (string) config('database.connections.'.config('database.default').'.driver', 'unknown'),
            'diskName' => (string) config('agovena.backups.disk', 'local'),
            'directory' => trim((string) config('agovena.backups.directory', 'backups'), '/'),
            'retentionDays' => max(1, (int) config('agovena.backups.retention_days', 30)),
            'retentionCount' => max(1, (int) config('agovena.backups.retention_count', 10)),
            'intervalOptions' => collect(BackupSchedule::INTERVALS)
                ->mapWithKeys(static fn (string $interval): array => [$interval => __('admin.backups.intervals.'.$interval)])
                ->all(),
            'schedulerHealthy' => $schedulerHealthy,
            'schedulerLastHeartbeat' => $lastHeartbeat,
        ])->layout('layouts.admin', [
            'title' => __('admin.backups.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }
}
