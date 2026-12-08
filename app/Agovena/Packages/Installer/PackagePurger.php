<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Packages\ComposerRunner;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;

/**
 * Deletes materialized package files behind a recoverable purge journal.
 *
 * @internal Used by PackageInstaller only.
 */
final class PackagePurger
{
    public function __construct(
        private readonly ComposerRunner $composer,
        private readonly ManagedPackageFilesystem $filesystem,
        private readonly PackageOperationLock $locks,
        private readonly PackageStateRestorer $restorer,
    ) {}

    /** @return array{destination: string, snapshot: string}|null */
    public function planPackageTreeSnapshot(AgovenaPackage $package): ?array
    {
        $destination = $package->install_path;
        if (! is_string($destination) || $destination === '' || ! File::exists($destination)) {
            return null;
        }
        if (! is_dir($destination) || is_link($destination)) {
            throw new \RuntimeException('Package install path is not a safe directory.');
        }

        $root = $this->filesystem->normalize(realpath($this->filesystem->installRoot($package->kind)) ?: $this->filesystem->installRoot($package->kind));
        $resolved = realpath($destination);
        if ($resolved === false) {
            throw new \RuntimeException('Package install path is unavailable.');
        }
        $resolved = $this->filesystem->normalize($resolved);
        $canonical = $this->filesystem->normalize($root.DIRECTORY_SEPARATOR.$package->agovena_id);
        $this->filesystem->assertManagedPath($canonical, $root);
        if ($resolved !== $canonical) {
            throw new \RuntimeException('Package install path does not match its canonical package directory.');
        }
        $this->filesystem->assertNoSymlinks($resolved);

        $snapshot = storage_path('app/packages/.purge.'.bin2hex(random_bytes(12)).'.snapshot');
        $this->filesystem->assertManagedPath($snapshot, storage_path('app/packages'));

        return ['destination' => $resolved, 'snapshot' => $snapshot];
    }

    /** @param array{destination: string, snapshot: string} $state */
    private function restorePackageTree(array $state): void
    {
        if (File::exists($state['destination']) && ! $this->filesystem->deletePath($state['destination'])) {
            throw new \RuntimeException('Unable to clear the failed package files.');
        }
        if (! $this->filesystem->copyDirectoryExactly($state['snapshot'], $state['destination'])) {
            throw new \RuntimeException('Unable to restore the package files.');
        }
    }

    public function purgeFiles(AgovenaPackage $package): void
    {
        if ($package->source_type !== PackageSourceType::Monorepo
            && $package->source_type !== PackageSourceType::Zip
            && $package->source_type !== PackageSourceType::Path
            && is_string($package->composer_name)
            && $package->composer_name !== ''
        ) {
            $this->composer->remove($package->composer_name);
        }

        $path = $package->install_path;
        if (! is_string($path) || $path === '') {
            return;
        }

        if (is_link($path)) {
            throw new \RuntimeException('Package install paths may not use symbolic links.');
        }

        $rootPath = $this->filesystem->installRoot($package->kind);
        $root = $this->filesystem->normalize(realpath($rootPath) ?: $rootPath);
        $canonical = $this->filesystem->normalize($root.DIRECTORY_SEPARATOR.$package->agovena_id);
        $this->filesystem->assertManagedPath($canonical, $root);
        $resolved = realpath($path);
        if ($resolved === false) {
            return;
        }

        $normalized = $this->filesystem->normalize($resolved);
        if ($normalized !== $canonical) {
            throw new \RuntimeException('Package install path does not match its canonical package directory.');
        }

        if (! $this->filesystem->deletePath($resolved)) {
            throw new \RuntimeException('Unable to purge the package files.');
        }
    }

    /**
     * @param  array{destination: string, snapshot: string}|null  $treeSnapshot
     * @param  array<string, mixed>|null  $previousPackage
     * @param  array<string, mixed>|null  $previousLifecycle
     */
    public function preparePurgeJournal(
        ?array $treeSnapshot,
        PackageKind $kind,
        string $agovenaId,
        ?array $previousPackage,
        ?array $previousLifecycle,
        ?string $previousFingerprint,
    ): string {
        return $this->locks->withPackageLock('global:purge-journal', function () use ($treeSnapshot, $kind, $agovenaId, $previousPackage, $previousLifecycle, $previousFingerprint): string {
            $packagesRoot = storage_path('app/packages');
            $journalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.purge-operations';
            File::ensureDirectoryExists($journalRoot);
            if (is_link($journalRoot)) {
                throw new \RuntimeException('Purge journal root may not use symbolic links.');
            }
            $journal = $journalRoot.DIRECTORY_SEPARATOR.'purge-'.bin2hex(random_bytes(12)).'.json';
            $this->filesystem->writeAtomicJson($journal, [
                'status' => 'prepared',
                'kind' => $kind->value,
                'agovena_id' => $agovenaId,
                'destination' => $treeSnapshot['destination'] ?? null,
                'snapshot' => $treeSnapshot['snapshot'] ?? null,
                'snapshot_ready' => false,
                'previous_state' => Crypt::encryptString(json_encode([
                    'package' => $previousPackage,
                    'lifecycle' => $previousLifecycle,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
                'previous_fingerprint' => $previousFingerprint,
            ], $journalRoot);

            return $journal;
        });
    }

    public function setPurgeJournalStatus(string $journal, string $status): void
    {
        $this->locks->withPackageLock('global:purge-journal', function () use ($journal, $status): void {
            $packagesRoot = storage_path('app/packages');
            $this->filesystem->assertManagedPath($journal, $packagesRoot.DIRECTORY_SEPARATOR.'.purge-operations');
            $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($payload)
                || ! array_key_exists('snapshot', $payload)
                || ! array_key_exists('destination', $payload)
                || ! in_array($status, ['prepared', 'committed'], true)
            ) {
                throw new \RuntimeException('Purge journal is invalid.');
            }
            $payload['status'] = $status;
            $this->filesystem->writeAtomicJson($journal, $payload, $packagesRoot.DIRECTORY_SEPARATOR.'.purge-operations');
        });
    }

    public function setPurgeJournalSnapshotReady(string $journal): void
    {
        $this->locks->withPackageLock('global:purge-journal', function () use ($journal): void {
            $packagesRoot = storage_path('app/packages');
            $journalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.purge-operations';
            $this->filesystem->assertManagedPath($journal, $journalRoot);
            $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($payload)
                || ! array_key_exists('snapshot', $payload)
                || ! array_key_exists('destination', $payload)
                || ($payload['snapshot_ready'] ?? null) !== false
            ) {
                throw new \RuntimeException('Purge journal snapshot state is invalid.');
            }
            $payload['snapshot_ready'] = true;
            $this->filesystem->writeAtomicJson($journal, $payload, $journalRoot);
        });
    }

    public function reconcilePurgeJournals(): void
    {
        $this->locks->withPackageLock('global:purge-journal', function (): void {
            $packagesRoot = storage_path('app/packages');
            $journalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.purge-operations';
            File::ensureDirectoryExists($journalRoot);
            if (is_link($journalRoot)) {
                throw new \RuntimeException('Purge journal root may not use symbolic links.');
            }
            $trackedSnapshots = [];
            foreach (glob($journalRoot.DIRECTORY_SEPARATOR.'purge-*.json') ?: [] as $journal) {
                $this->filesystem->assertManagedPath($journal, $journalRoot);
                $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($payload)) {
                    throw new \RuntimeException('Purge journal is invalid.');
                }
                $status = $payload['status'] ?? null;
                if (! in_array($status, ['prepared', 'committed'], true)) {
                    throw new \RuntimeException('Purge journal has an invalid status.');
                }

                $kind = PackageKind::tryFrom((string) ($payload['kind'] ?? ''));
                $agovenaId = $payload['agovena_id'] ?? null;
                $destination = $payload['destination'] ?? null;
                $snapshot = $payload['snapshot'] ?? null;
                $snapshotReady = $payload['snapshot_ready'] ?? true;
                $previousState = $payload['previous_state'] ?? null;
                $previousFingerprint = $payload['previous_fingerprint'] ?? null;
                if ($kind === null || ! is_string($agovenaId) || $agovenaId === ''
                    || ($destination !== null && ! is_string($destination))
                    || ($snapshot !== null && ! is_string($snapshot))
                    || ! is_bool($snapshotReady)
                    || ! is_string($previousState)
                    || ($previousFingerprint !== null && ! is_string($previousFingerprint))
                ) {
                    throw new \RuntimeException('Purge journal payload is invalid.');
                }
                $previousState = $this->restorer->decryptPackageOperationState($previousState);
                $previousPackage = $previousState['package'];
                $previousLifecycle = $previousState['lifecycle'];
                if ($snapshot !== null) {
                    $this->filesystem->assertManagedPath($snapshot, $packagesRoot);
                    $trackedSnapshots[] = $this->filesystem->normalize($snapshot);
                }
                if ($destination !== null) {
                    $canonical = $this->filesystem->normalize($this->filesystem->installRoot($kind).DIRECTORY_SEPARATOR.$agovenaId);
                    $this->filesystem->assertManagedPath($canonical, $this->filesystem->installRoot($kind));
                    if ($this->filesystem->normalize($destination) !== $canonical) {
                        throw new \RuntimeException('Purge journal destination is not canonical.');
                    }
                }

                if ($status === 'committed') {
                    if ($snapshot !== null && File::exists($snapshot) && ! $this->filesystem->deletePathWithRetry($snapshot)) {
                        report(new \RuntimeException('Committed purge snapshot cleanup was deferred.'));

                        continue;
                    }
                    if (! $this->filesystem->deletePathWithRetry($journal)) {
                        report(new \RuntimeException('Committed purge journal cleanup was deferred.'));
                    }

                    continue;
                }

                $treeSnapshot = $destination !== null && $snapshot !== null
                    ? ['destination' => $destination, 'snapshot' => $snapshot]
                    : null;
                if ($snapshotReady && $treeSnapshot !== null && File::exists($snapshot)) {
                    $this->restorePackageTree($treeSnapshot);
                }
                $this->restorer->restorePackage($kind, $agovenaId, $previousPackage);
                $this->restorer->restoreLifecycle($kind, $agovenaId, $previousLifecycle);
                $this->restorer->verifyRestoredState($kind, $agovenaId, $previousPackage, $previousLifecycle, $previousFingerprint);
                $this->restorer->refreshManagers();
                if ($this->restorer->lifecycleWasEnabled($previousLifecycle)) {
                    $this->restorer->restoreEnabledRuntime($kind);
                }
                if ($snapshot !== null && File::exists($snapshot) && ! $this->filesystem->deletePath($snapshot)) {
                    throw new \RuntimeException('Recovered purge snapshot could not be removed.');
                }
                if (! $this->filesystem->deletePath($journal)) {
                    throw new \RuntimeException('Recovered purge journal could not be removed.');
                }
            }

            foreach (glob($packagesRoot.DIRECTORY_SEPARATOR.'.purge.*.snapshot') ?: [] as $snapshot) {
                $this->filesystem->assertManagedPath($snapshot, $packagesRoot);
                if (! in_array($this->filesystem->normalize($snapshot), $trackedSnapshots, true)
                    && ! $this->filesystem->deletePath($snapshot)
                ) {
                    throw new \RuntimeException('Orphaned purge snapshot could not be removed.');
                }
            }
        });
    }
}
