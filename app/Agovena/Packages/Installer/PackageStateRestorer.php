<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Enums\PackageKind;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Snapshots, restores and verifies package and lifecycle database state.
 *
 * @internal Used by PackageInstaller only.
 */
final class PackageStateRestorer
{
    public function __construct(
        private readonly ModuleManager $modules,
        private readonly ExtensionManager $extensions,
        private readonly ManagedPackageFilesystem $filesystem,
    ) {}

    /** @return array{package: array<string, mixed>|null, lifecycle: array<string, mixed>|null, extension_settings: list<mixed>|null} */
    public function decryptPackageOperationState(string $encrypted): array
    {
        $state = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($state)
            || ! array_key_exists('package', $state)
            || ($state['package'] !== null && ! is_array($state['package']))
            || ! array_key_exists('lifecycle', $state)
            || ($state['lifecycle'] !== null && ! is_array($state['lifecycle']))
        ) {
            throw new \RuntimeException('Package operation previous state is invalid.');
        }

        $extensionSettings = $state['extension_settings'] ?? null;
        if ($extensionSettings !== null
            && (! is_array($extensionSettings) || ! array_is_list($extensionSettings))
        ) {
            throw new \RuntimeException('Package operation extension settings state is invalid.');
        }

        return [
            'package' => $state['package'],
            'lifecycle' => $state['lifecycle'],
            'extension_settings' => $extensionSettings,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $previousPackage
     * @param  array<string, mixed>|null  $previousLifecycle
     */
    public function verifyRestoredState(
        PackageKind $kind,
        string $agovenaId,
        ?array $previousPackage,
        ?array $previousLifecycle,
        ?string $previousFingerprint,
    ): void {
        $actualPackage = DB::table('agovena_packages')
            ->where('kind', $kind->value)
            ->where('agovena_id', $agovenaId)
            ->first();
        if (($previousPackage === null) !== ($actualPackage === null)
            || ($previousPackage !== null
                && ! $this->rowsMatch($previousPackage, (array) $actualPackage))
        ) {
            throw new \RuntimeException('Package rollback verification failed for package state.');
        }

        $table = $kind === PackageKind::Module ? 'agovena_modules' : 'agovena_extensions';
        $column = $kind === PackageKind::Module ? 'module_id' : 'extension_id';
        $actualLifecycle = DB::table($table)->where($column, $agovenaId)->first();
        if (($previousLifecycle === null) !== ($actualLifecycle === null)
            || ($previousLifecycle !== null
                && ! $this->rowsMatch($previousLifecycle, (array) $actualLifecycle))
        ) {
            throw new \RuntimeException('Package rollback verification failed for lifecycle state.');
        }

        $destination = $this->filesystem->installRoot($kind).DIRECTORY_SEPARATOR.$agovenaId;
        if ($this->filesystem->packageTreeFingerprint($destination) !== $previousFingerprint) {
            throw new \RuntimeException('Package rollback verification failed for filesystem state.');
        }
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    private function rowsMatch(array $expected, array $actual): bool
    {
        return $this->normalizeRow($expected) === $this->normalizeRow($actual);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $normalized = [];
        foreach ($row as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            } elseif (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_scalar($value)) {
                $value = (string) $value;
            }
            $normalized[(string) $key] = $value;
        }
        ksort($normalized);

        return $normalized;
    }

    /** @param array<string, mixed>|null $previous */
    public function lifecycleWasEnabled(?array $previous): bool
    {
        return in_array($previous['enabled'] ?? false, [true, 1, '1'], true);
    }

    /** @param array<string, mixed>|null $previous */
    public function restoreEnabledState(PackageKind $kind, string $agovenaId, ?array $previous): void
    {
        if (! $this->lifecycleWasEnabled($previous)) {
            return;
        }

        if ($kind === PackageKind::Module) {
            $this->modules->enable($agovenaId);
        } else {
            $this->extensions->enable($agovenaId);
        }
    }

    public function restoreEnabledRuntime(PackageKind $kind): void
    {
        if ($kind === PackageKind::Module) {
            $this->modules->bootEnabled();
        } else {
            $this->extensions->rebuildRuntime();
        }
    }

    /** @return array<string, mixed>|null */
    public function lifecycleAttributes(PackageKind $kind, string $agovenaId): ?array
    {
        $table = $kind === PackageKind::Module ? 'agovena_modules' : 'agovena_extensions';
        $column = $kind === PackageKind::Module ? 'module_id' : 'extension_id';
        $row = DB::table($table)->where($column, $agovenaId)->first();

        return $row === null ? null : (array) $row;
    }

    /** @param array<string, mixed>|null $previous */
    public function restorePackage(PackageKind $kind, string $agovenaId, ?array $previous): void
    {
        $query = DB::table('agovena_packages')
            ->where('kind', $kind->value)
            ->where('agovena_id', $agovenaId);
        if ($previous === null) {
            $query->delete();

            return;
        }

        $identity = isset($previous['id']) ? ['id' => $previous['id']] : [
            'kind' => $kind->value,
            'agovena_id' => $agovenaId,
        ];
        $values = $previous;
        if (isset($values['id'])) {
            unset($values['id']);
        }
        DB::table('agovena_packages')->updateOrInsert($identity, $values);
    }

    /** @param array<string, mixed>|null $previous */
    public function restoreLifecycle(PackageKind $kind, string $agovenaId, ?array $previous): void
    {
        $table = $kind === PackageKind::Module ? 'agovena_modules' : 'agovena_extensions';
        $column = $kind === PackageKind::Module ? 'module_id' : 'extension_id';
        $query = DB::table($table)->where($column, $agovenaId);
        if ($previous === null) {
            $query->delete();
            $this->forgetEnabled($kind);

            return;
        }

        $identity = isset($previous['id']) ? ['id' => $previous['id']] : [$column => $agovenaId];
        $values = $previous;
        if (isset($values['id'])) {
            unset($values['id']);
        }
        DB::table($table)->updateOrInsert($identity, $values);
        $this->forgetEnabled($kind);
    }

    /** Query builder writes skip the model events that drop the remembered enabled ids. */
    private function forgetEnabled(PackageKind $kind): void
    {
        if ($kind === PackageKind::Module) {
            $this->modules->forgetEnabled();
        } else {
            $this->extensions->forgetEnabled();
        }
    }

    public function refreshManagers(): void
    {
        $this->modules->refresh();
        $this->extensions->refresh();
    }
}
