<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Packages\PackageMigrationRunner;
use App\Enums\PackageKind;
use Illuminate\Support\Facades\File;

/**
 * Durable journal for install and purge operations, with crash recovery.
 *
 * @internal Used by PackageInstaller only.
 */
final class PackageOperationJournal
{
    public function __construct(
        private readonly ManagedPackageFilesystem $filesystem,
        private readonly PackageOperationLock $locks,
        private readonly PackageStateRestorer $restorer,
        private readonly ComposerStateGuard $composerState,
        private readonly PackageMaterializer $materializer,
        private readonly PackagePurger $purger,
        private readonly PendingPackageCleanup $pendingCleanup,
        private readonly PackageMigrationRunner $migrations,
        private readonly ExtensionSettingsRepository $extensionSettings,
    ) {}

    private function packageOperationJournalRoot(): string
    {
        $packagesRoot = storage_path('app/packages');
        $journalRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.package-operations';
        File::ensureDirectoryExists($journalRoot);
        if (is_link($journalRoot)) {
            throw new \RuntimeException('Package operation journal root may not use symbolic links.');
        }

        return $journalRoot;
    }

    public function preparePackageOperationJournal(string $operation, PackageKind $kind, ?string $agovenaId): string
    {
        if (! in_array($operation, ['install', 'purge'], true)) {
            throw new \RuntimeException('Package operation is invalid.');
        }

        $journalRoot = $this->packageOperationJournalRoot();
        $journal = $journalRoot.DIRECTORY_SEPARATOR.'package-'.bin2hex(random_bytes(12)).'.json';
        $this->filesystem->writeAtomicJson($journal, [
            'status' => 'prepared',
            'operation' => $operation,
            'kind' => $kind->value,
            'agovena_id' => $agovenaId,
            'destination' => null,
            'previous_fingerprint' => null,
            'previous_state' => null,
            'composer_state' => null,
            'migration_journal' => null,
            'materialization_journal' => null,
            'purge_journal' => null,
        ], $journalRoot);

        return $journal;
    }

    /** @param array<string, mixed> $changes */
    public function updatePackageOperationJournal(string $journal, array $changes): void
    {
        $this->locks->withPackageLock('global:package-operation-journal', function () use ($journal, $changes): void {
            $journalRoot = $this->packageOperationJournalRoot();
            $this->filesystem->assertManagedPath($journal, $journalRoot);
            $payload = $this->readPackageOperationJournal($journal);
            $allowed = [
                'status',
                'kind',
                'agovena_id',
                'destination',
                'previous_fingerprint',
                'previous_state',
                'composer_state',
                'migration_journal',
                'materialization_journal',
                'purge_journal',
            ];
            foreach ($changes as $key => $value) {
                if (! in_array($key, $allowed, true)) {
                    throw new \RuntimeException('Package operation journal field is invalid.');
                }
                $payload[$key] = $value;
            }
            if (! in_array($payload['status'] ?? null, ['prepared', 'committed'], true)) {
                throw new \RuntimeException('Package operation journal status is invalid.');
            }
            $this->filesystem->writeAtomicJson($journal, $payload, $journalRoot);
        });
    }

    public function markPackageOperationCommitted(string $journal): void
    {
        $this->updatePackageOperationJournal($journal, ['status' => 'committed']);
    }

    private function deletePackageOperationJournal(string $journal): void
    {
        $this->locks->withPackageLock('global:package-operation-journal', function () use ($journal): void {
            $journalRoot = $this->packageOperationJournalRoot();
            $this->filesystem->assertManagedPath($journal, $journalRoot);
            if (File::exists($journal) && ! $this->filesystem->deletePath($journal)) {
                throw new \RuntimeException('Package operation journal could not be removed.');
            }
        });
    }

    public function recoverPendingPackageOperations(): void
    {
        $this->pendingCleanup->cleanupPendingPackageArtifacts();
        $this->reconcilePackageOperationJournals();
        $this->migrations->reconcile();
        $this->purger->reconcilePurgeJournals();
        $this->materializer->reconcileMaterializationJournals();
        $this->composerState->reconcileStandaloneComposerOperation();
    }

    private function reconcilePackageOperationJournals(): void
    {
        $journalRoot = $this->packageOperationJournalRoot();
        $journals = $this->locks->withPackageLock(
            'global:package-operation-journal-list',
            fn (): array => glob($journalRoot.DIRECTORY_SEPARATOR.'package-*.json') ?: [],
        );

        foreach ($journals as $journal) {
            $this->filesystem->assertManagedPath($journal, $journalRoot);
            $this->reconcilePackageOperationJournal($journal);
        }
    }

    public function recoverPackageOperationJournal(string $journal): void
    {
        if (! File::exists($journal)) {
            return;
        }

        $this->reconcilePackageOperationJournal($journal);
    }

    private function reconcilePackageOperationJournal(string $journal): void
    {
        $payload = $this->readPackageOperationJournal($journal);
        if ($payload['status'] === 'committed') {
            $this->finalizeCommittedPackageOperation($journal, $payload);

            return;
        }

        $this->recoverPreparedPackageOperation($journal, $payload);
    }

    /** @return array<string, mixed> */
    private function readPackageOperationJournal(string $journal): array
    {
        $journalRoot = $this->packageOperationJournalRoot();
        $this->filesystem->assertManagedPath($journal, $journalRoot);
        $payload = json_decode((string) File::get($journal), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($payload)
            || ! array_key_exists('status', $payload)
            || ! array_key_exists('operation', $payload)
            || ! array_key_exists('kind', $payload)
            || ! array_key_exists('agovena_id', $payload)
            || ! array_key_exists('destination', $payload)
            || ! array_key_exists('previous_fingerprint', $payload)
            || ! array_key_exists('previous_state', $payload)
            || ! array_key_exists('composer_state', $payload)
            || ! array_key_exists('migration_journal', $payload)
            || ! array_key_exists('materialization_journal', $payload)
            || ! array_key_exists('purge_journal', $payload)
            || ! in_array($payload['status'], ['prepared', 'committed'], true)
            || ! in_array($payload['operation'], ['install', 'purge'], true)
            || ! is_string($payload['kind'])
            || PackageKind::tryFrom($payload['kind']) === null
            || ($payload['agovena_id'] !== null && (! is_string($payload['agovena_id']) || $payload['agovena_id'] === ''))
            || ($payload['destination'] !== null && ! is_string($payload['destination']))
            || ($payload['previous_fingerprint'] !== null && ! is_string($payload['previous_fingerprint']))
            || ($payload['previous_state'] !== null && ! is_string($payload['previous_state']))
            || ($payload['migration_journal'] !== null && ! is_string($payload['migration_journal']))
            || ($payload['materialization_journal'] !== null && ! is_string($payload['materialization_journal']))
            || ($payload['purge_journal'] !== null && ! is_string($payload['purge_journal']))
            || ($payload['composer_state'] !== null && ! is_array($payload['composer_state']))
        ) {
            throw new \RuntimeException('Package operation journal is invalid.');
        }

        $composerState = $payload['composer_state'];
        if ($composerState !== null
            && (! is_string($composerState['root'] ?? null)
                || ! is_string($composerState['snapshot'] ?? null)
                || ! is_string($composerState['marker'] ?? null)
                || ! is_bool($composerState['existed'] ?? null))
        ) {
            throw new \RuntimeException('Package operation Composer state is invalid.');
        }
        if ($composerState !== null) {
            $packagesRoot = storage_path('app/packages');
            if ($this->filesystem->normalize($composerState['root']) !== $this->filesystem->normalize($packagesRoot.DIRECTORY_SEPARATOR.'composer')
                || $this->filesystem->normalize($composerState['marker']) !== $this->filesystem->normalize($packagesRoot.DIRECTORY_SEPARATOR.'.composer-operation.json')
                || ! preg_match('/^\.composer\.[A-Za-z0-9_-]+\.snapshot$/', basename($composerState['snapshot']))
            ) {
                throw new \RuntimeException('Package operation Composer paths are not canonical.');
            }
        }

        $agovenaId = $payload['agovena_id'];
        $destination = $payload['destination'];
        if ($agovenaId !== null && $destination !== null) {
            $kind = PackageKind::from($payload['kind']);
            $canonical = $this->filesystem->installRoot($kind).DIRECTORY_SEPARATOR.$agovenaId;
            $this->filesystem->assertManagedPath($canonical, $this->filesystem->installRoot($kind));
            if ($this->filesystem->normalize($payload['destination']) !== $this->filesystem->normalize($canonical)) {
                throw new \RuntimeException('Package operation destination is not canonical.');
            }
        }

        foreach (['migration_journal', 'materialization_journal', 'purge_journal'] as $component) {
            if ($payload[$component] !== null) {
                $this->filesystem->assertManagedPath(
                    $payload[$component],
                    match ($component) {
                        'migration_journal' => storage_path('app/packages').DIRECTORY_SEPARATOR.'.migration-operations',
                        'materialization_journal' => $this->materializer->materializationJournalRoot(),
                        default => storage_path('app/packages').DIRECTORY_SEPARATOR.'.purge-operations',
                    },
                );
            }
        }

        return $payload;
    }

    /** @param array<string, mixed> $payload */
    private function recoverPreparedPackageOperation(string $journal, array $payload): void
    {
        $composerState = $payload['composer_state'];
        if ($composerState !== null) {
            $this->filesystem->assertManagedPath($composerState['root'], storage_path('app/packages'));
            $this->filesystem->assertManagedPath($composerState['snapshot'], storage_path('app/packages'));
            $this->filesystem->assertManagedPath($composerState['marker'], storage_path('app/packages'));
            $this->composerState->restoreComposerState($composerState);
            if (! $this->composerState->forgetComposerSnapshot($composerState)) {
                throw new \RuntimeException('Prepared package operation Composer recovery could not be finalized.');
            }
        }

        if ($payload['migration_journal'] !== null && File::exists($payload['migration_journal'])) {
            $this->migrations->rollback($payload['migration_journal']);
        }

        $this->purger->reconcilePurgeJournals();
        $this->materializer->reconcileMaterializationJournals();

        $agovenaId = $payload['agovena_id'];
        if ($agovenaId !== null && $payload['previous_state'] !== null) {
            $previousState = $this->restorer->decryptPackageOperationState($payload['previous_state']);
            $kind = PackageKind::from($payload['kind']);
            $this->restorer->restorePackage($kind, $agovenaId, $previousState['package']);
            $this->restorer->restoreLifecycle($kind, $agovenaId, $previousState['lifecycle']);
            $this->extensionSettings->restore($agovenaId, $previousState['extension_settings'] ?? []);
            $this->restorer->verifyRestoredState(
                $kind,
                $agovenaId,
                $previousState['package'],
                $previousState['lifecycle'],
                $payload['previous_fingerprint'],
            );
            $this->restorer->refreshManagers();
        }

        $this->deletePackageOperationJournal($journal);
    }

    /** @param array<string, mixed>|null $payload */
    public function finalizeCommittedPackageOperation(string $journal, ?array $payload = null): void
    {
        $payload ??= $this->readPackageOperationJournal($journal);
        if ($payload['status'] !== 'committed') {
            throw new \RuntimeException('Package operation is not committed.');
        }

        $composerState = $payload['composer_state'];
        if ($composerState !== null) {
            $this->filesystem->assertManagedPath($composerState['root'], storage_path('app/packages'));
            $this->filesystem->assertManagedPath($composerState['snapshot'], storage_path('app/packages'));
            $this->filesystem->assertManagedPath($composerState['marker'], storage_path('app/packages'));
            if (File::exists($composerState['marker']) || File::exists($composerState['snapshot'])) {
                $this->composerState->markComposerOperationCommitted($composerState);
                if (! $this->composerState->forgetComposerSnapshot($composerState)) {
                    throw new \RuntimeException('Committed package operation Composer cleanup did not complete.');
                }
            }
        }

        if ($payload['migration_journal'] !== null && File::exists($payload['migration_journal'])) {
            $this->migrations->commit($payload['migration_journal']);
        }
        $this->migrations->reconcile();

        if ($payload['materialization_journal'] !== null && File::exists($payload['materialization_journal'])) {
            $this->materializer->updateMaterializationJournal($payload['materialization_journal'], ['status' => 'committed']);
        }
        if ($payload['purge_journal'] !== null && File::exists($payload['purge_journal'])) {
            $this->purger->setPurgeJournalStatus($payload['purge_journal'], 'committed');
        }
        $this->materializer->reconcileMaterializationJournals();
        $this->purger->reconcilePurgeJournals();
        if (is_string($payload['destination'])) {
            $this->materializer->forgetMaterializationState($payload['destination']);
        }
        $this->deletePackageOperationJournal($journal);
    }
}
