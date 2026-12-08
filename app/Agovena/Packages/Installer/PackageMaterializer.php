<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Packages\PackageManifestReader;
use App\Enums\PackageKind;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Copies a resolved package into its install root with a recoverable journal.
 *
 * @phpstan-type PackageManifest array{
 *     kind: PackageKind,
 *     id: string,
 *     name: string,
 *     version: string,
 *     description: string,
 *     provider: string,
 *     agovena: string,
 *     autoload: array<string, string>
 * }
 *
 * @internal Used by PackageInstaller only.
 */
final class PackageMaterializer
{
    /** @var array<string, array{backup: string|null, staging: string, mode: 'rename'|'copy', journal: string}> */
    private array $materializationStates = [];

    public function __construct(
        private readonly PackageManifestReader $manifests,
        private readonly ManagedPackageFilesystem $filesystem,
        private readonly PackageOperationLock $locks,
        private readonly PackageStateRestorer $restorer,
    ) {}

    /**
     * @param  PackageManifest  $manifest
     * @param  array<string, mixed>|null  $previousPackage
     * @param  array<string, mixed>|null  $previousLifecycle
     */
    public function materialize(
        string $origin,
        PackageKind $kind,
        string $id,
        array $manifest,
        ?array $previousPackage,
        ?array $previousLifecycle,
        ?string $previousFingerprint,
    ): string {
        $root = $this->filesystem->ensureInstallRoot($kind);
        $this->filesystem->assertManagedPath($root.DIRECTORY_SEPARATOR.$id, $root);

        $destination = $root.DIRECTORY_SEPARATOR.$id;

        $originNormalized = $this->filesystem->normalize($origin);
        $destinationNormalized = $this->filesystem->normalize($destination);
        if ($originNormalized === $destinationNormalized) {
            $this->filesystem->assertNoSymlinks($origin);
            $this->filesystem->assertNoSymlinks($destination);

            return $destination;
        }

        $staging = $root.DIRECTORY_SEPARATOR.'.'.$id.'.staging';
        $backup = $root.DIRECTORY_SEPARATOR.'.'.$id.'.backup';
        $this->filesystem->assertManagedPath($staging, $root);
        $this->filesystem->assertManagedPath($backup, $root);
        $this->filesystem->assertNoSymlinks($origin);
        if (File::exists($destination)) {
            $this->filesystem->assertNoSymlinks($destination);
        }
        if (File::exists($staging)) {
            $this->filesystem->assertNoSymlinks($staging);
        }
        if (File::exists($backup)) {
            $this->filesystem->assertNoSymlinks($backup);
        }
        $hadDestination = File::exists($destination);
        $destinationBackedUp = false;
        $backupMode = 'rename';
        $destinationActivated = false;
        $journal = null;

        try {
            if (File::exists($staging) && ! $this->filesystem->deletePath($staging)) {
                throw new \RuntimeException("Unable to clear the staged {$id} package.");
            }

            if (File::exists($backup)) {
                $this->recoverInterruptedMaterialization($destination, $backup, $kind, $id);
                $hadDestination = File::exists($destination);
            }

            $journal = $this->prepareMaterializationJournal(
                $kind,
                $id,
                $destination,
                $staging,
                $backup,
                $hadDestination,
                $previousFingerprint,
                $previousPackage,
                $previousLifecycle,
            );

            if (! File::copyDirectory($origin, $staging)
                || ! is_dir($staging)
                || ! $this->materializedManifestMatches($staging, $manifest)
            ) {
                throw new \RuntimeException("Unable to validate the staged {$id} package.");
            }

            if (File::exists($destination)) {
                if (! $this->filesystem->renamePath($destination, $backup)) {
                    if (! $this->filesystem->copyDirectoryExactly($destination, $backup) || ! is_dir($backup)) {
                        throw new \RuntimeException("Unable to back up the existing {$id} package.");
                    }
                    $backupMode = 'copy';
                }
                $destinationBackedUp = true;
                $this->updateMaterializationJournal($journal, [
                    'backup_mode' => $backupMode,
                    'destination_backed_up' => true,
                ]);
            }

            if ($backupMode === 'copy') {
                if (! $this->filesystem->copyDirectoryExactly($staging, $destination)
                    || ! $this->materializedManifestMatches($destination, $manifest)
                ) {
                    throw new \RuntimeException("Unable to activate the {$id} package.");
                }
                $destinationActivated = true;
                if (! $this->filesystem->deletePath($staging)) {
                    throw new \RuntimeException("Unable to remove the staged {$id} package.");
                }
            } elseif ($this->filesystem->renamePath($staging, $destination)) {
                $destinationActivated = true;
            } elseif (! $this->filesystem->copyDirectoryExactly($staging, $destination)
                || ! $this->materializedManifestMatches($destination, $manifest)
            ) {
                throw new \RuntimeException("Unable to activate the {$id} package.");
            } else {
                $destinationActivated = true;
                if (! $this->filesystem->deletePath($staging)) {
                    throw new \RuntimeException("Unable to remove the staged {$id} package.");
                }
            }
            $this->updateMaterializationJournal($journal, [
                'status' => 'materialized',
                'backup_mode' => $backupMode,
                'destination_backed_up' => $destinationBackedUp,
            ]);

            $this->materializationStates[$destination] = [
                'backup' => $destinationBackedUp ? $backup : null,
                'staging' => $staging,
                'mode' => $backupMode,
                'journal' => $journal,
            ];
        } catch (Throwable $exception) {
            $cleanupFailures = [];
            if (File::exists($staging) && ! $this->filesystem->deletePath($staging)) {
                $cleanupFailures[] = $staging;
            }

            if ($destinationBackedUp && File::exists($backup)) {
                if ($backupMode === 'copy') {
                    if ($destinationActivated) {
                        if (! $this->filesystem->copyDirectoryExactly($backup, $destination)) {
                            $cleanupFailures[] = $destination;
                        } elseif (File::exists($backup) && ! $this->filesystem->deletePath($backup)) {
                            $cleanupFailures[] = $backup;
                        }
                    } elseif (! $this->filesystem->copyDirectoryExactly($backup, $destination)
                        || ! $this->filesystem->deletePath($backup)
                    ) {
                        $cleanupFailures[] = $backup;
                    }
                } else {
                    if ($this->filesystem->pathExists($destination) && ! $this->filesystem->deletePath($destination)) {
                        $cleanupFailures[] = $destination;
                    }
                    if (! $this->filesystem->pathExists($destination) && ! $this->filesystem->renamePath($backup, $destination)) {
                        $cleanupFailures[] = $backup;
                    }
                }
            } elseif ($destinationBackedUp) {
                $cleanupFailures[] = $backup;
            } elseif (! $hadDestination && File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
                $cleanupFailures[] = $destination;
            }

            if ($cleanupFailures !== []) {
                throw new \RuntimeException(
                    'Package materialization failed and rollback also failed: '.implode(', ', $cleanupFailures),
                    0,
                    $exception,
                );
            }

            throw $exception;
        }

        return $destination;
    }

    public function materializationJournalRoot(): string
    {
        $packagesRoot = storage_path('app/packages');
        $journalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.materialization-operations';
        File::ensureDirectoryExists($journalRoot);
        if (is_link($journalRoot)) {
            throw new \RuntimeException('Materialization journal root may not use symbolic links.');
        }

        return $journalRoot;
    }

    /**
     * @param  array<string, mixed>|null  $previousPackage
     * @param  array<string, mixed>|null  $previousLifecycle
     *
     * @phpstan-impure
     */
    private function prepareMaterializationJournal(
        PackageKind $kind,
        string $agovenaId,
        string $destination,
        string $staging,
        string $backup,
        bool $destinationExisted,
        ?string $previousFingerprint,
        ?array $previousPackage,
        ?array $previousLifecycle,
    ): string {
        $journalRoot = $this->materializationJournalRoot();
        $journal = $journalRoot.DIRECTORY_SEPARATOR.'materialize-'.bin2hex(random_bytes(12)).'.json';
        $this->filesystem->assertManagedPath($destination, $this->filesystem->installRoot($kind));
        $this->filesystem->assertManagedPath($staging, $this->filesystem->installRoot($kind));
        $this->filesystem->assertManagedPath($backup, $this->filesystem->installRoot($kind));
        $this->filesystem->writeAtomicJson($journal, [
            'status' => 'prepared',
            'kind' => $kind->value,
            'agovena_id' => $agovenaId,
            'destination' => $destination,
            'staging' => $staging,
            'backup' => $backup,
            'destination_existed' => $destinationExisted,
            'destination_backed_up' => false,
            'backup_mode' => 'rename',
            'previous_fingerprint' => $previousFingerprint,
            'previous_state' => Crypt::encryptString(json_encode([
                'package' => $previousPackage,
                'lifecycle' => $previousLifecycle,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
        ], $journalRoot);

        return $journal;
    }

    /** @param array<string, mixed> $changes */
    public function updateMaterializationJournal(string $journal, array $changes): void
    {
        $this->locks->withPackageLock('global:materialization-journal', function () use ($journal, $changes): void {
            $journalRoot = $this->materializationJournalRoot();
            $this->filesystem->assertManagedPath($journal, $journalRoot);
            $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($payload)) {
                throw new \RuntimeException('Materialization journal is invalid.');
            }
            foreach ($changes as $key => $value) {
                $payload[$key] = $value;
            }
            if (! in_array($payload['status'] ?? null, ['prepared', 'materialized', 'committed'], true)) {
                throw new \RuntimeException('Materialization journal has an invalid status.');
            }
            $this->filesystem->writeAtomicJson($journal, $payload, $journalRoot);
        });
    }

    public function reconcileMaterializationJournals(): void
    {
        $this->locks->withPackageLock('global:materialization-journal', function (): void {
            $journalRoot = $this->materializationJournalRoot();
            foreach (glob($journalRoot.DIRECTORY_SEPARATOR.'materialize-*.json') ?: [] as $journal) {
                $this->filesystem->assertManagedPath($journal, $journalRoot);
                $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($payload)
                    || ! in_array($payload['status'] ?? null, ['prepared', 'materialized', 'committed'], true)
                    || ! is_string($payload['kind'] ?? null)
                    || ! is_string($payload['agovena_id'] ?? null)
                    || ! is_string($payload['destination'] ?? null)
                    || ! is_string($payload['staging'] ?? null)
                    || ! is_string($payload['backup'] ?? null)
                    || ! is_bool($payload['destination_existed'] ?? null)
                    || ! is_bool($payload['destination_backed_up'] ?? null)
                    || ! in_array($payload['backup_mode'] ?? null, ['rename', 'copy'], true)
                    || ! array_key_exists('previous_fingerprint', $payload)
                    || ! is_string($payload['previous_state'] ?? null)
                ) {
                    throw new \RuntimeException('Materialization journal payload is invalid.');
                }

                $kind = PackageKind::tryFrom($payload['kind']);
                if ($kind === null) {
                    throw new \RuntimeException('Materialization journal package kind is invalid.');
                }
                $destination = $payload['destination'];
                $staging = $payload['staging'];
                $backup = $payload['backup'];
                $this->filesystem->assertManagedPath($destination, $this->filesystem->installRoot($kind));
                $this->filesystem->assertManagedPath($staging, $this->filesystem->installRoot($kind));
                $this->filesystem->assertManagedPath($backup, $this->filesystem->installRoot($kind));
                if ($this->filesystem->normalize($destination) !== $this->filesystem->normalize($this->filesystem->installRoot($kind).DIRECTORY_SEPARATOR.$payload['agovena_id'])) {
                    throw new \RuntimeException('Materialization journal destination is not canonical.');
                }

                if ($payload['status'] === 'committed') {
                    if (File::exists($staging) && ! $this->filesystem->deletePathWithRetry($staging)) {
                        throw new \RuntimeException('Committed materialization staging could not be removed.');
                    }
                    if (File::exists($backup) && ! $this->filesystem->deletePathWithRetry($backup)) {
                        throw new \RuntimeException('Committed materialization backup could not be removed.');
                    }
                    if (! $this->filesystem->deletePathWithRetry($journal)) {
                        throw new \RuntimeException('Committed materialization journal could not be removed.');
                    }

                    continue;
                }

                $previousState = json_decode(Crypt::decryptString($payload['previous_state']), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($previousState)
                    || (! array_key_exists('package', $previousState) || ($previousState['package'] !== null && ! is_array($previousState['package'])))
                    || (! array_key_exists('lifecycle', $previousState) || ($previousState['lifecycle'] !== null && ! is_array($previousState['lifecycle'])))
                ) {
                    throw new \RuntimeException('Materialization journal previous state is invalid.');
                }
                $previousFingerprint = $payload['previous_fingerprint'];
                if ($previousFingerprint !== null && ! is_string($previousFingerprint)) {
                    throw new \RuntimeException('Materialization journal fingerprint is invalid.');
                }

                if (File::exists($backup)) {
                    if (File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
                        throw new \RuntimeException('Interrupted materialization destination could not be cleared.');
                    }
                    if (! $this->filesystem->copyDirectoryExactly($backup, $destination) || ! $this->filesystem->deletePath($backup)) {
                        throw new \RuntimeException('Interrupted materialization backup could not be restored.');
                    }
                } elseif ($payload['destination_existed']) {
                    if ($this->filesystem->packageTreeFingerprint($destination) !== $previousFingerprint) {
                        throw new \RuntimeException('Interrupted materialization has no recoverable backup.');
                    }
                } elseif (File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
                    throw new \RuntimeException('Interrupted materialization destination could not be removed.');
                }
                if (File::exists($staging) && ! $this->filesystem->deletePath($staging)) {
                    throw new \RuntimeException('Interrupted materialization staging could not be removed.');
                }

                if ($payload['status'] === 'materialized') {
                    $this->restorer->restorePackage($kind, $payload['agovena_id'], $previousState['package']);
                    $this->restorer->restoreLifecycle($kind, $payload['agovena_id'], $previousState['lifecycle']);
                    $this->restorer->verifyRestoredState(
                        $kind,
                        $payload['agovena_id'],
                        $previousState['package'],
                        $previousState['lifecycle'],
                        $previousFingerprint,
                    );
                    $this->restorer->refreshManagers();
                    if ($this->restorer->lifecycleWasEnabled($previousState['lifecycle'])) {
                        $this->restorer->restoreEnabledRuntime($kind);
                    }
                }
                if (! $this->filesystem->deletePath($journal)) {
                    throw new \RuntimeException('Recovered materialization journal could not be removed.');
                }
            }
        });
    }

    private function recoverInterruptedMaterialization(
        string $destination,
        string $backup,
        PackageKind $kind,
        string $id,
    ): void {
        $destinationValid = $this->materializedPackageIdentityMatches($destination, $kind, $id);
        $backupValid = $this->materializedPackageIdentityMatches($backup, $kind, $id);

        if ($destinationValid) {
            if (! $this->filesystem->deletePath($backup)) {
                throw new \RuntimeException("Unable to remove the stale {$id} package backup.");
            }

            return;
        }

        if (! $backupValid) {
            throw new \RuntimeException("Unable to recover the unfinished {$id} package update.");
        }
        if (File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
            throw new \RuntimeException("Unable to remove the invalid {$id} package destination.");
        }
        if (! $this->filesystem->renamePath($backup, $destination)) {
            throw new \RuntimeException("Unable to restore the unfinished {$id} package update.");
        }
    }

    private function materializedPackageIdentityMatches(string $directory, PackageKind $kind, string $id): bool
    {
        if (! is_dir($directory)) {
            return false;
        }

        try {
            $manifest = $this->manifests->read($directory);
        } catch (Throwable) {
            return false;
        }

        return $manifest['kind'] === $kind && $manifest['id'] === $id;
    }

    /**
     * @param  PackageManifest  $manifest
     *
     * @phpstan-impure
     */
    private function materializedManifestMatches(string $directory, array $manifest): bool
    {
        try {
            $actual = $this->manifests->read($directory);
        } catch (Throwable) {
            return false;
        }

        return $actual['id'] === $manifest['id']
            && $actual['kind'] === $manifest['kind']
            && $actual['version'] === $manifest['version'];
    }

    public function rollbackMaterialization(?string $destination): void
    {
        if ($destination === null) {
            return;
        }

        $state = $this->materializationStates[$destination] ?? null;
        if ($state === null) {
            return;
        }

        if (File::exists($state['staging']) && ! $this->filesystem->deletePath($state['staging'])) {
            throw new \RuntimeException('Unable to remove the staged package during rollback.');
        }

        if ($state['backup'] !== null && File::exists($state['backup'])) {
            if ($state['mode'] === 'copy') {
                if (! $this->filesystem->copyDirectoryExactly($state['backup'], $destination)
                    || ! $this->filesystem->deletePath($state['backup'])
                ) {
                    throw new \RuntimeException('Unable to restore the previous package during rollback.');
                }
            } else {
                if (File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
                    throw new \RuntimeException('Unable to remove the failed package during rollback.');
                }
                if (! $this->filesystem->renamePath($state['backup'], $destination)) {
                    throw new \RuntimeException('Unable to restore the previous package during rollback.');
                }
            }
        } elseif (File::exists($destination) && ! $this->filesystem->deletePath($destination)) {
            throw new \RuntimeException('Unable to remove the failed package during rollback.');
        }

        if (File::exists($state['journal']) && ! $this->filesystem->deletePath($state['journal'])) {
            throw new \RuntimeException('Unable to remove the package materialization journal during rollback.');
        }

        unset($this->materializationStates[$destination]);
    }

    public function materializationJournal(string $destination): ?string
    {
        return $this->materializationStates[$destination]['journal'] ?? null;
    }

    public function forgetMaterializationState(string $destination): void
    {
        unset($this->materializationStates[$destination]);
    }
}
