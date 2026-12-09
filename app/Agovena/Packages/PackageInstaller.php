<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Agovena\Audit\PackageAuditTrail;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\Installer\ComposerStateGuard;
use App\Agovena\Packages\Installer\ManagedPackageFilesystem;
use App\Agovena\Packages\Installer\PackageMaterializer;
use App\Agovena\Packages\Installer\PackageOperationJournal;
use App\Agovena\Packages\Installer\PackageOperationLock;
use App\Agovena\Packages\Installer\PackageOriginResolver;
use App\Agovena\Packages\Installer\PackagePurger;
use App\Agovena\Packages\Installer\PackageStateRestorer;
use App\Agovena\Packages\Installer\PendingPackageCleanup;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Composer\Semver\Comparator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PackageInstaller
{
    private readonly ManagedPackageFilesystem $filesystem;

    private readonly PackageOperationLock $locks;

    private readonly PackageStateRestorer $restorer;

    private readonly ComposerStateGuard $composerState;

    private readonly PackageMaterializer $materializer;

    private readonly PackagePurger $purger;

    private readonly PendingPackageCleanup $pendingCleanup;

    private readonly PackageOperationJournal $journal;

    private readonly PackageOriginResolver $origins;

    public function __construct(
        private readonly PackageSourceValidator $validator,
        private readonly PackageManifestReader $manifests,
        private readonly PackageAutoload $autoload,
        ComposerRunner $composer,
        MonorepoCheckout $monorepoCheckout,
        MonorepoPackageMap $monorepoMap,
        ZipPackageExtractor $zipExtractor,
        private readonly ModuleManager $modules,
        private readonly ExtensionManager $extensions,
        private readonly ExtensionSettingsRepository $extensionSettings,
        private readonly PackageMigrationRunner $migrations,
        private readonly PackageAuditTrail $audit,
    ) {
        // Collaborators are wired by hand so stateful ones (Composer lock handle,
        // materialization states) exist exactly once per installer instance.
        $this->filesystem = new ManagedPackageFilesystem;
        $this->locks = new PackageOperationLock($this->filesystem);
        $this->restorer = new PackageStateRestorer($modules, $extensions, $this->filesystem);
        $this->composerState = new ComposerStateGuard($this->filesystem);
        $this->materializer = new PackageMaterializer($manifests, $this->filesystem, $this->locks, $this->restorer);
        $this->purger = new PackagePurger($composer, $this->filesystem, $this->locks, $this->restorer);
        $this->pendingCleanup = new PendingPackageCleanup($this->filesystem, $this->locks);
        $this->journal = new PackageOperationJournal(
            $this->filesystem,
            $this->locks,
            $this->restorer,
            $this->composerState,
            $this->materializer,
            $this->purger,
            $this->pendingCleanup,
            $migrations,
            $extensionSettings,
        );
        $this->origins = new PackageOriginResolver($validator, $composer, $monorepoCheckout, $monorepoMap, $zipExtractor);
    }

    public function install(PackageSource $source, ?string $expectedAgovenaId = null): AgovenaPackage
    {
        $package = $this->locks->withPackageLock(
            'global:package-operation',
            fn (): AgovenaPackage => $this->installUnlocked($source, $expectedAgovenaId),
        );

        $this->audit->record('package.installed', $package->kind, $package->agovena_id, $package, [
            'source' => $package->source_type->value,
        ], $package->installed_version);

        return $package;
    }

    public function recover(): void
    {
        $this->locks->withPackageLock('global:package-operation', function (): void {
            $this->journal->recoverPendingPackageOperations();
        });
    }

    private function installUnlocked(PackageSource $source, ?string $expectedAgovenaId = null): AgovenaPackage
    {
        $this->validator->assert($source);
        $this->journal->recoverPendingPackageOperations();
        $operationJournal = $this->journal->preparePackageOperationJournal('install', $source->kind, $expectedAgovenaId);
        $composerSnapshot = null;
        $operationCommitted = false;

        try {
            $composerSnapshot = $this->composerState->snapshotComposerState($source);
            if ($composerSnapshot !== null) {
                $this->journal->updatePackageOperationJournal($operationJournal, [
                    'composer_state' => $composerSnapshot,
                ]);
            }
            $origin = $this->origins->resolveOrigin($source);

            try {
                $package = $this->installResolved($source, $origin->path, $expectedAgovenaId, $operationJournal);
            } catch (Throwable $exception) {
                if ($origin->cleanupPath !== null) {
                    try {
                        if (! $this->filesystem->deletePath($origin->cleanupPath)) {
                            $this->pendingCleanup->queuePendingPackageCleanup($origin->cleanupPath);
                        }
                    } catch (Throwable $cleanupException) {
                        report($cleanupException);
                        $this->pendingCleanup->queuePendingPackageCleanup($origin->cleanupPath);
                    }
                }

                throw $exception;
            }

            $this->journal->markPackageOperationCommitted($operationJournal);
            $operationCommitted = true;
            $this->journal->finalizeCommittedPackageOperation($operationJournal);
            if ($origin->cleanupPath !== null) {
                $this->pendingCleanup->deferCommittedCleanup($origin->cleanupPath);
            }

            return $package;
        } catch (Throwable $exception) {
            if (! $operationCommitted) {
                try {
                    $this->journal->recoverPackageOperationJournal($operationJournal);
                } catch (Throwable $rollbackException) {
                    throw new \RuntimeException('Package installation failed and durable recovery did not complete.', 0, $rollbackException);
                }
            }

            throw $exception;
        } finally {
            if ($composerSnapshot !== null) {
                $this->composerState->releaseComposerLock();
            }
        }
    }

    private function installResolved(
        PackageSource $source,
        string $origin,
        ?string $expectedAgovenaId = null,
        ?string $operationJournal = null,
    ): AgovenaPackage {
        $manifest = $this->manifests->read($origin);
        $this->validator->assertKind($source->kind, $manifest['kind']);
        $this->validator->assertAgovenaId($manifest['id']);

        if ($expectedAgovenaId !== null && $manifest['id'] !== $expectedAgovenaId) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.package_id_mismatch', [
                    'expected' => $expectedAgovenaId,
                    'actual' => $manifest['id'],
                ]),
            ]);
        }

        $existingPackage = AgovenaPackage::query()
            ->where('kind', $manifest['kind'])
            ->where('agovena_id', $manifest['id'])
            ->first();
        $previousPackage = $existingPackage?->getAttributes();
        $previousLifecycle = $this->restorer->lifecycleAttributes($manifest['kind'], $manifest['id']);
        $installRoot = $this->filesystem->ensureInstallRoot($manifest['kind']);
        $canonicalDestination = $installRoot.DIRECTORY_SEPARATOR.$manifest['id'];
        $this->filesystem->assertManagedPath($canonicalDestination, $installRoot);
        $this->filesystem->assertExistingInstallPath($existingPackage?->install_path, $canonicalDestination);
        $previousFingerprint = $this->filesystem->packageTreeFingerprint($canonicalDestination);
        if ($operationJournal !== null) {
            $this->journal->updatePackageOperationJournal($operationJournal, [
                'kind' => $manifest['kind']->value,
                'agovena_id' => $manifest['id'],
                'destination' => $canonicalDestination,
                'previous_fingerprint' => $previousFingerprint,
                'previous_state' => Crypt::encryptString(json_encode([
                    'package' => $previousPackage,
                    'lifecycle' => $previousLifecycle,
                    'extension_settings' => $manifest['kind'] === PackageKind::Extension
                        ? $this->extensionSettings->snapshot($manifest['id'])
                        : null,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            ]);
        }
        $destination = null;
        $package = null;
        $migrationJournal = null;

        try {
            $destination = $this->materializer->materialize(
                $origin,
                $manifest['kind'],
                $manifest['id'],
                $manifest,
                $previousPackage,
                $previousLifecycle,
                $previousFingerprint,
            );
            if ($operationJournal !== null) {
                $this->journal->updatePackageOperationJournal($operationJournal, [
                    'materialization_journal' => $this->materializer->materializationJournal($destination),
                ]);
            }
            $this->autoload->register($destination, $manifest['autoload']);
            $this->restorer->refreshManagers();

            $package = AgovenaPackage::query()->firstOrNew([
                'kind' => $manifest['kind'],
                'agovena_id' => $manifest['id'],
            ]);
            $package->composer_name = match ($source->sourceType) {
                PackageSourceType::Monorepo => $source->composerName,
                default => $source->composerName ?? ($source->sourceType === PackageSourceType::Composer ? $source->locator : $package->composer_name),
            };
            $package->source_type = $source->sourceType;
            $package->source_locator = $this->origins->resolvedSourceLocator($source);
            $package->version_constraint = $source->constraint;
            $package->installed_version = $manifest['version'];
            $package->available_version = $manifest['version'];
            $package->install_path = $destination;
            $package->is_bundled = false;
            $package->save();

            $migrationJournal = $this->migrations->prepare($manifest['id'], $destination);
            if ($operationJournal !== null) {
                $this->journal->updatePackageOperationJournal($operationJournal, [
                    'migration_journal' => $migrationJournal,
                ]);
            }

            if ($manifest['kind'] === PackageKind::Module) {
                $this->modules->install($manifest['id'], $migrationJournal);
            } else {
                $this->extensions->install($manifest['id'], $migrationJournal);
            }

            $this->restorer->restoreEnabledState($manifest['kind'], $manifest['id'], $previousLifecycle);
        } catch (Throwable $exception) {
            if ($migrationJournal !== null && File::exists($migrationJournal)) {
                try {
                    $this->migrations->rollback($migrationJournal);
                } catch (Throwable $migrationRollbackException) {
                    throw new \RuntimeException(
                        'Package migrations could not be rolled back before package recovery.',
                        0,
                        $migrationRollbackException,
                    );
                }
            }

            $rollbackFailure = $this->rollbackFailedInstall(
                $destination,
                $manifest['kind'],
                $manifest['id'],
                $previousPackage,
                $previousLifecycle,
                $previousFingerprint,
                $exception,
            );
            if ($rollbackFailure !== null) {
                throw $rollbackFailure;
            }

            throw $exception;
        }

        return $package->fresh() ?? $package;
    }

    /**
     * @param  string|null  $monorepoRef  Install a monorepo package from this ref instead of its stored ref.
     */
    public function update(PackageKind $kind, string $agovenaId, ?string $monorepoRef = null): AgovenaPackage
    {
        $previousVersion = null;
        $updated = $this->locks->withPackageLock('global:package-operation', function () use ($kind, $agovenaId, $monorepoRef, &$previousVersion): AgovenaPackage {
            $this->journal->recoverPendingPackageOperations();
            $package = $this->requirePackage($kind, $agovenaId);
            $previousVersion = $package->installed_version;
            if ($package->is_bundled || $package->source_type === PackageSourceType::Bundled) {
                throw ValidationException::withMessages([
                    'package' => __('admin.packages.cannot_update_bundled'),
                ]);
            }
            if ($package->source_type === PackageSourceType::Zip) {
                throw ValidationException::withMessages([
                    'package' => __('admin.packages.cannot_update_zip'),
                ]);
            }

            $source = new PackageSource(
                kind: $package->kind,
                sourceType: $package->source_type,
                locator: (string) $package->source_locator,
                constraint: $monorepoRef !== null && $package->source_type === PackageSourceType::Monorepo
                    ? $monorepoRef
                    : $package->version_constraint,
                composerName: $package->composer_name,
            );

            return $this->installUnlocked($source, expectedAgovenaId: $agovenaId);
        });

        $this->audit->record('package.updated', $kind, $agovenaId, $updated, [
            'previous_version' => $previousVersion,
        ], $updated->installed_version);

        return $updated;
    }

    /**
     * Remove from runtime. Data/settings are preserved. Remote files stay on disk unless $purgeFiles.
     */
    public function uninstall(PackageKind $kind, string $agovenaId, bool $purgeFiles = false): void
    {
        if ($purgeFiles) {
            $this->purge($kind, $agovenaId);

            return;
        }

        $this->locks->withPackageLock('global:package-operation', function () use ($kind, $agovenaId): void {
            $this->journal->recoverPendingPackageOperations();
            $this->uninstallUnlocked($kind, $agovenaId, purgeFiles: false);
        });

        $this->audit->record('package.uninstalled', $kind, $agovenaId, $this->findPackage($kind, $agovenaId));
    }

    private function uninstallUnlocked(PackageKind $kind, string $agovenaId, bool $purgeFiles = false): void
    {
        if ($kind === PackageKind::Module) {
            $this->modules->uninstall($agovenaId, purgeData: false);
        } else {
            $this->extensions->uninstall($agovenaId, purgeData: false);
        }

        $package = AgovenaPackage::query()
            ->where('kind', $kind)
            ->where('agovena_id', $agovenaId)
            ->first();

        if ($package === null) {
            return;
        }

        if ($package->is_bundled) {
            return;
        }

        if ($purgeFiles) {
            $this->purger->purgeFiles($package);
            $package->delete();
            $this->restorer->refreshManagers();
        }
    }

    /**
     * Uninstall and delete materialized remote files. Does not drop Module tables.
     */
    public function purge(PackageKind $kind, string $agovenaId): void
    {
        $package = $this->findPackage($kind, $agovenaId);
        $this->locks->withPackageLock('global:package-operation', function () use ($kind, $agovenaId): void {
            $this->purgeUnlocked($kind, $agovenaId);
        });

        $this->audit->record('package.purged', $kind, $agovenaId, $package, version: $package?->installed_version);
    }

    private function findPackage(PackageKind $kind, string $agovenaId): ?AgovenaPackage
    {
        return AgovenaPackage::query()
            ->where('kind', $kind)
            ->where('agovena_id', $agovenaId)
            ->first();
    }

    private function purgeUnlocked(PackageKind $kind, string $agovenaId): void
    {
        $this->journal->recoverPendingPackageOperations();
        $package = AgovenaPackage::query()
            ->where('kind', $kind)
            ->where('agovena_id', $agovenaId)
            ->first();

        if ($package === null || $package->is_bundled) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.cannot_purge_bundled'),
            ]);
        }

        $previousPackage = $package->getAttributes();
        $previousLifecycle = $this->restorer->lifecycleAttributes($kind, $agovenaId);
        $previousFingerprint = $this->filesystem->packageTreeFingerprint($package->install_path ?? '');
        $treeSnapshot = $this->purger->planPackageTreeSnapshot($package);
        $operationJournal = $this->journal->preparePackageOperationJournal('purge', $kind, $agovenaId);
        $this->journal->updatePackageOperationJournal($operationJournal, [
            'destination' => $this->filesystem->installRoot($kind).DIRECTORY_SEPARATOR.$agovenaId,
            'previous_fingerprint' => $previousFingerprint,
            'previous_state' => Crypt::encryptString(json_encode([
                'package' => $previousPackage,
                'lifecycle' => $previousLifecycle,
                'extension_settings' => $kind === PackageKind::Extension
                    ? $this->extensionSettings->snapshot($agovenaId)
                    : null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
        ]);
        $composerSnapshot = null;
        $purgeJournal = null;
        $operationCommitted = false;

        try {
            $composerSnapshot = $this->composerState->snapshotComposerStateForPackage($package);
            if ($composerSnapshot !== null) {
                $this->journal->updatePackageOperationJournal($operationJournal, [
                    'composer_state' => $composerSnapshot,
                ]);
            }
            $purgeJournal = $this->purger->preparePurgeJournal(
                $treeSnapshot,
                $kind,
                $agovenaId,
                $previousPackage,
                $previousLifecycle,
                $previousFingerprint,
            );
            $this->journal->updatePackageOperationJournal($operationJournal, [
                'purge_journal' => $purgeJournal,
            ]);
            if ($treeSnapshot !== null && ! $this->filesystem->copyDirectoryExactly($treeSnapshot['destination'], $treeSnapshot['snapshot'])) {
                throw new \RuntimeException('Unable to snapshot the package files.');
            }
            $this->purger->setPurgeJournalSnapshotReady($purgeJournal);
            $this->uninstallUnlocked($kind, $agovenaId, purgeFiles: true);
            $this->journal->markPackageOperationCommitted($operationJournal);
            $operationCommitted = true;
            $this->journal->finalizeCommittedPackageOperation($operationJournal);
        } catch (Throwable $exception) {
            if (! $operationCommitted) {
                try {
                    $this->journal->recoverPackageOperationJournal($operationJournal);
                } catch (Throwable $rollbackException) {
                    throw new \RuntimeException('Package purge failed and durable recovery did not complete.', 0, $rollbackException);
                }
            }

            throw $exception;
        } finally {
            if ($composerSnapshot !== null) {
                $this->composerState->releaseComposerLock();
            }
        }
    }

    public function hasUpdate(AgovenaPackage $package): bool
    {
        if ($package->source_type === PackageSourceType::Zip
            || $package->available_version === null
            || $package->installed_version === null
        ) {
            return false;
        }

        try {
            return Comparator::greaterThan($package->available_version, $package->installed_version);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>|null  $previousPackage
     * @param  array<string, mixed>|null  $previousLifecycle
     */
    private function rollbackFailedInstall(
        ?string $destination,
        PackageKind $kind,
        string $agovenaId,
        ?array $previousPackage,
        ?array $previousLifecycle,
        ?string $previousFingerprint,
        Throwable $primary,
    ): ?Throwable {
        $failures = [];

        try {
            if ($kind === PackageKind::Module) {
                $this->modules->uninstall($agovenaId, purgeData: false);
            } else {
                $this->extensions->uninstall($agovenaId, purgeData: false);
            }
        } catch (Throwable $exception) {
            $failures[] = 'lifecycle cleanup: '.$exception->getMessage();
        }

        try {
            $this->materializer->rollbackMaterialization($destination);
        } catch (Throwable $exception) {
            $failures[] = 'filesystem rollback: '.$exception->getMessage();
        }

        try {
            $this->restorer->restorePackage($kind, $agovenaId, $previousPackage);
            $this->restorer->restoreLifecycle($kind, $agovenaId, $previousLifecycle);
        } catch (Throwable $exception) {
            $failures[] = 'database rollback: '.$exception->getMessage();
        }

        try {
            $this->restorer->verifyRestoredState(
                $kind,
                $agovenaId,
                $previousPackage,
                $previousLifecycle,
                $previousFingerprint,
            );
        } catch (Throwable $exception) {
            $failures[] = 'state verification: '.$exception->getMessage();
        }

        try {
            $this->restorer->refreshManagers();
        } catch (Throwable $exception) {
            $failures[] = 'runtime refresh: '.$exception->getMessage();
        }

        if ($failures === [] && $this->restorer->lifecycleWasEnabled($previousLifecycle)) {
            try {
                $this->restorer->restoreEnabledRuntime($kind);
            } catch (Throwable $exception) {
                $failures[] = 'runtime restore: '.$exception->getMessage();
            }
        }

        if ($failures !== []) {
            $failurePhases = array_map(
                static fn (string $failure): string => strstr($failure, ':', true) ?: $failure,
                $failures,
            );

            return new \RuntimeException(
                'Package rollback did not complete for '.$kind->value
                    .' (failed phases: '.implode(', ', $failurePhases).').',
                0,
                $primary,
            );
        }

        return null;
    }

    private function requirePackage(PackageKind $kind, string $agovenaId): AgovenaPackage
    {
        $package = AgovenaPackage::query()
            ->where('kind', $kind)
            ->where('agovena_id', $agovenaId)
            ->first();

        if ($package === null) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.not_found'),
            ]);
        }

        return $package;
    }
}
