<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Packages\PackageSource;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Snapshots, restores and reconciles the managed Composer root under a process lock.
 *
 * @internal Used by PackageInstaller only.
 */
final class ComposerStateGuard
{
    /** @var resource|null */
    private $composerLockHandle = null;

    public function __construct(
        private readonly ManagedPackageFilesystem $filesystem,
    ) {}

    public function reconcileStandaloneComposerOperation(): void
    {
        $packagesRoot = storage_path('app/packages');
        $marker = $packagesRoot.DIRECTORY_SEPARATOR.'.composer-operation.json';
        if (! File::exists($marker)) {
            return;
        }

        $this->acquireComposerLock($packagesRoot);
        try {
            $this->reconcileComposerOperation($marker, $packagesRoot);
        } finally {
            $this->releaseComposerLock();
        }
    }

    /** @return array{root: string, snapshot: string, marker: string, existed: bool}|null */
    public function snapshotComposerState(PackageSource $source): ?array
    {
        if (! in_array($source->sourceType, [PackageSourceType::Composer, PackageSourceType::Vcs], true)) {
            return null;
        }

        $packagesRoot = storage_path('app/packages');
        $root = $packagesRoot.DIRECTORY_SEPARATOR.'composer';
        $snapshot = $packagesRoot.DIRECTORY_SEPARATOR.'.composer.'.bin2hex(random_bytes(12)).'.snapshot';
        $marker = $packagesRoot.DIRECTORY_SEPARATOR.'.composer-operation.json';
        File::ensureDirectoryExists($packagesRoot);
        if (is_link($packagesRoot)) {
            throw new \RuntimeException('Composer package root may not use symbolic links.');
        }
        $this->filesystem->assertManagedPath($root, $packagesRoot);
        $this->filesystem->assertManagedPath($snapshot, $packagesRoot);
        $this->filesystem->assertManagedPath($marker, $packagesRoot);
        $this->acquireComposerLock($packagesRoot);

        try {
            $this->reconcileComposerOperation($marker, $packagesRoot);

            $existed = File::exists($root);
            if ($existed) {
                if (! is_dir($root)) {
                    throw new \RuntimeException('Composer package root is not a directory.');
                }
                $this->filesystem->assertNoSymlinks($root);
            }

            $state = [
                'root' => $root,
                'snapshot' => $snapshot,
                'marker' => $marker,
                'existed' => $existed,
            ];
            $this->writeComposerOperation($state, 'preparing');
            if ($existed && ! $this->filesystem->copyDirectoryExactly($root, $snapshot)) {
                throw new \RuntimeException('Unable to snapshot the Composer package state.');
            }
            $this->writeComposerOperation($state, 'ready');

            return $state;
        } catch (Throwable $exception) {
            try {
                if (File::exists($snapshot) && ! $this->filesystem->deletePath($snapshot)) {
                    report(new \RuntimeException('Composer snapshot cleanup was deferred.'));
                }
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }
            try {
                if (File::exists($marker) && ! $this->filesystem->deletePath($marker)) {
                    report(new \RuntimeException('Composer journal cleanup was deferred.'));
                }
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }
            $this->releaseComposerLock();
            throw $exception;
        }
    }

    /** @return array{root: string, snapshot: string, marker: string, existed: bool}|null */
    public function snapshotComposerStateForPackage(AgovenaPackage $package): ?array
    {
        if (! in_array($package->source_type, [PackageSourceType::Composer, PackageSourceType::Vcs], true)) {
            return null;
        }

        return $this->snapshotComposerState(new PackageSource(
            kind: $package->kind,
            sourceType: $package->source_type,
            locator: (string) $package->source_locator,
            constraint: $package->version_constraint,
            composerName: $package->composer_name,
        ));
    }

    /** @param array{root: string, snapshot: string, marker: string, existed: bool} $state */
    public function restoreComposerState(array $state): void
    {
        $packagesRoot = storage_path('app/packages');
        $this->filesystem->assertManagedPath($state['root'], $packagesRoot);
        $this->filesystem->assertManagedPath($state['snapshot'], $packagesRoot);

        if (File::exists($state['root']) && ! $this->filesystem->deletePath($state['root'])) {
            throw new \RuntimeException('Unable to clear the Composer package state.');
        }

        if ($state['existed'] && ! $this->filesystem->copyDirectoryExactly($state['snapshot'], $state['root'])) {
            throw new \RuntimeException('Unable to restore the Composer package state.');
        }
    }

    /** @param array{root: string, snapshot: string, marker: string, existed: bool} $state */
    private function writeComposerOperation(array $state, string $status): void
    {
        $payload = [
            'root' => $state['root'],
            'snapshot' => $state['snapshot'],
            'existed' => $state['existed'],
            'status' => $status,
        ];
        $this->filesystem->writeAtomicJson($state['marker'], $payload, storage_path('app/packages'));
    }

    /** @param array{root: string, snapshot: string, marker: string, existed: bool} $state */
    public function markComposerOperationCommitted(array $state): void
    {
        $this->writeComposerOperation($state, 'committed');
    }

    /** @param array{root: string, snapshot: string, marker: string, existed: bool} $state */
    public function forgetComposerSnapshot(array $state): bool
    {
        $snapshotRemoved = ! File::exists($state['snapshot']) || $this->filesystem->deletePath($state['snapshot']);
        $markerRemoved = ! File::exists($state['marker']) || $this->filesystem->deletePath($state['marker']);

        return $snapshotRemoved && $markerRemoved;
    }

    private function reconcileComposerOperation(string $marker, string $packagesRoot): void
    {
        if (! File::exists($marker)) {
            $this->cleanupOrphanComposerSnapshots($packagesRoot);

            return;
        }

        /** @var array<string, mixed>|null $operation */
        $operation = json_decode((string) File::get($marker), true);
        if (! is_array($operation)
            || ! is_string($operation['root'] ?? null)
            || ! is_string($operation['snapshot'] ?? null)
            || ! in_array($operation['status'] ?? null, ['preparing', 'ready', 'committed'], true)
            || ! is_bool($operation['existed'] ?? null)
        ) {
            throw new \RuntimeException('Composer operation journal is invalid.');
        }

        $this->filesystem->assertManagedPath($operation['root'], $packagesRoot);
        $this->filesystem->assertManagedPath($operation['snapshot'], $packagesRoot);
        $this->filesystem->assertManagedPath($marker, $packagesRoot);
        $canonicalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'composer';
        if ($this->filesystem->normalize($operation['root']) !== $this->filesystem->normalize($canonicalRoot)
            || ! preg_match('/^\.composer\.[A-Za-z0-9_-]+\.snapshot$/', basename($operation['snapshot']))
            || $this->filesystem->normalize($marker) !== $this->filesystem->normalize($packagesRoot.DIRECTORY_SEPARATOR.'.composer-operation.json')
        ) {
            throw new \RuntimeException('Composer operation journal paths are not canonical.');
        }
        $state = [
            'root' => $operation['root'],
            'snapshot' => $operation['snapshot'],
            'marker' => $marker,
            'existed' => $operation['existed'],
        ];

        if ($operation['status'] === 'preparing') {
            if (! $this->forgetComposerSnapshot($state)) {
                throw new \RuntimeException('Unable to remove an incomplete Composer operation journal.');
            }
            $this->cleanupOrphanComposerSnapshots($packagesRoot);

            return;
        }
        if ($operation['status'] === 'committed') {
            if (! $this->forgetComposerSnapshot($state)) {
                throw new \RuntimeException('Unable to finalize the Composer operation journal.');
            }
            $this->cleanupOrphanComposerSnapshots($packagesRoot);

            return;
        }

        if ($state['existed']) {
            if (File::exists($state['root']) && ! $this->filesystem->deletePath($state['root'])) {
                throw new \RuntimeException('Unable to clear the interrupted Composer package state.');
            }
            if (! File::exists($state['snapshot']) || ! $this->filesystem->copyDirectoryExactly($state['snapshot'], $state['root'])) {
                throw new \RuntimeException('Unable to recover the interrupted Composer operation.');
            }
        } elseif (File::exists($state['root']) && ! $this->filesystem->deletePath($state['root'])) {
            throw new \RuntimeException('Unable to remove the interrupted Composer package state.');
        }

        if (! $this->forgetComposerSnapshot($state)) {
            throw new \RuntimeException('Unable to finalize the interrupted Composer recovery.');
        }
        $this->cleanupOrphanComposerSnapshots($packagesRoot);
    }

    private function cleanupOrphanComposerSnapshots(string $packagesRoot): void
    {
        foreach (glob($packagesRoot.DIRECTORY_SEPARATOR.'.composer.*.snapshot') ?: [] as $snapshot) {
            $this->filesystem->assertManagedPath($snapshot, $packagesRoot);
            if (! $this->filesystem->deletePath($snapshot)) {
                throw new \RuntimeException('Unable to remove an orphaned Composer snapshot.');
            }
        }
    }

    private function acquireComposerLock(string $packagesRoot): void
    {
        if ($this->composerLockHandle !== null) {
            return;
        }

        $lockPath = $packagesRoot.DIRECTORY_SEPARATOR.'.composer.operation.lock';
        $this->filesystem->assertManagedPath($lockPath, $packagesRoot);
        $handle = @fopen($lockPath, 'c+');
        if ($handle === false || ! @flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new \RuntimeException('Unable to lock the Composer package operation.');
        }
        $this->composerLockHandle = $handle;
    }

    public function releaseComposerLock(): void
    {
        if (! is_resource($this->composerLockHandle)) {
            $this->composerLockHandle = null;

            return;
        }

        @flock($this->composerLockHandle, LOCK_UN);
        @fclose($this->composerLockHandle);
        $this->composerLockHandle = null;
    }
}
