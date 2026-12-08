<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Journals upload artifacts whose deletion must be retried later.
 *
 * @internal Used by PackageInstaller only.
 */
final class PendingPackageCleanup
{
    public function __construct(
        private readonly ManagedPackageFilesystem $filesystem,
        private readonly PackageOperationLock $locks,
    ) {}

    public function deferCommittedCleanup(string $path): void
    {
        try {
            if (! $this->filesystem->deletePath($path)) {
                $this->queuePendingPackageCleanup($path);
            }
        } catch (Throwable $cleanupException) {
            report($cleanupException);

            try {
                $this->queuePendingPackageCleanup($path);
            } catch (Throwable $journalException) {
                report($journalException);
                Log::critical('Committed package cleanup could not be journaled.', [
                    'exception' => $journalException::class,
                    'phase' => 'post_commit_cleanup',
                ]);

                throw new \RuntimeException(
                    'Committed package cleanup could not be journaled.',
                    previous: $journalException,
                );
            }
        }
    }

    public function cleanupPendingPackageArtifacts(): void
    {
        $this->locks->withPackageLock('global:package-cleanup-journal', function (): void {
            $this->cleanupPendingPackageArtifactsUnlocked();
        });
    }

    private function cleanupPendingPackageArtifactsUnlocked(): void
    {
        $packagesRoot = storage_path('app/packages');
        $journal = $packagesRoot.DIRECTORY_SEPARATOR.'.package-cleanup.json';
        $this->filesystem->assertManagedPath($journal, $packagesRoot);
        if (! File::exists($journal)) {
            return;
        }

        $uploadsRoot = $packagesRoot.DIRECTORY_SEPARATOR.'uploads';
        File::ensureDirectoryExists($uploadsRoot);
        $entries = json_decode((string) File::get($journal), true);
        if (! is_array($entries)) {
            throw new \RuntimeException('Package cleanup journal is invalid.');
        }

        $remaining = [];
        foreach ($entries as $path) {
            if (! is_string($path)) {
                throw new \RuntimeException('Package cleanup journal contains an invalid path.');
            }
            $this->filesystem->assertManagedPath($path, $uploadsRoot);
            if (File::exists($path) && ! $this->filesystem->deletePath($path)) {
                $remaining[] = $path;
            }
        }

        if ($remaining === []) {
            $this->filesystem->deletePath($journal);

            return;
        }

        $this->writeCleanupJournal($journal, array_values(array_unique($remaining)));
        throw new \RuntimeException('Pending package cleanup could not be completed.');
    }

    public function queuePendingPackageCleanup(string $path): void
    {
        $this->locks->withPackageLock('global:package-cleanup-journal', function () use ($path): void {
            $this->queuePendingPackageCleanupUnlocked($path);
        });
    }

    private function queuePendingPackageCleanupUnlocked(string $path): void
    {
        $packagesRoot = storage_path('app/packages');
        $uploadsRoot = $packagesRoot.DIRECTORY_SEPARATOR.'uploads';
        $journal = $packagesRoot.DIRECTORY_SEPARATOR.'.package-cleanup.json';
        File::ensureDirectoryExists($uploadsRoot);
        $this->filesystem->assertManagedPath($journal, $packagesRoot);
        $this->filesystem->assertManagedPath($path, $uploadsRoot);
        $entries = File::exists($journal) ? json_decode((string) File::get($journal), true) : [];
        if (! is_array($entries)) {
            $entries = [];
        }
        $entries[] = $path;
        $this->writeCleanupJournal($journal, array_values(array_unique($entries)));
    }

    /** @param list<mixed> $entries */
    private function writeCleanupJournal(string $journal, array $entries): void
    {
        $this->filesystem->writeAtomicJson($journal, $entries, storage_path('app/packages'));
    }
}
