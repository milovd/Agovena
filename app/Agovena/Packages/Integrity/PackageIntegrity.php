<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Integrity;

use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\OptionalPackagesPath;
use App\Enums\PackageLockBasis;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The package lock: per installed package its version, source, ref, the commit its files came
 * from and a sha256 over its file tree (PackageTreeHash). It lives on the agovena_packages row, so
 * a package operation that rolls back restores the lock with the rest of the row.
 *
 * Installing and updating refuse to replace files that no longer match the lock, agovena:upgrade
 * reports such packages and agovena:doctor warns about them. Nothing here overwrites files.
 */
final class PackageIntegrity
{
    public function __construct(
        private readonly PackageTreeHash $hasher,
        private readonly MonorepoCheckout $checkout,
        private readonly MonorepoPackageMap $map,
    ) {}

    public function treeHash(string $directory): string
    {
        return $this->hasher->of($directory);
    }

    /**
     * @return Collection<int, AgovenaPackage> installed packages Core manages files for
     */
    public function lockablePackages(): Collection
    {
        return AgovenaPackage::query()
            ->where('is_bundled', false)
            ->where('source_type', '!=', PackageSourceType::Bundled)
            ->whereNotNull('install_path')
            ->orderBy('kind')
            ->orderBy('agovena_id')
            ->get();
    }

    public function inspect(AgovenaPackage $package): PackageIntegrityReport
    {
        $path = (string) $package->install_path;
        if ($path === '' || ! is_dir($path)) {
            return new PackageIntegrityReport($package, PackageIntegrityState::Missing);
        }

        try {
            $actual = $this->hasher->of($path);
        } catch (Throwable) {
            return new PackageIntegrityReport($package, PackageIntegrityState::Modified);
        }

        if ($package->tree_sha256 === null || $package->tree_sha256 === '') {
            return new PackageIntegrityReport($package, PackageIntegrityState::Unlocked, $actual);
        }

        return new PackageIntegrityReport(
            $package,
            hash_equals($package->tree_sha256, $actual) ? PackageIntegrityState::Verified : PackageIntegrityState::Modified,
            $actual,
        );
    }

    /**
     * @return list<PackageIntegrityReport>
     */
    public function inspectAll(): array
    {
        return array_values($this->lockablePackages()->map(fn (AgovenaPackage $package): PackageIntegrityReport => $this->inspect($package))->all());
    }

    /**
     * Refuse to go on when the installed files of a locked package differ from its lock. A package
     * without a lock (installed before locks existed) or without files passes: there is nothing
     * recorded to compare with, and agovena:upgrade records it.
     */
    public function assertUnmodified(AgovenaPackage $package): void
    {
        $report = $this->inspect($package);
        if ($report->state !== PackageIntegrityState::Modified) {
            return;
        }

        throw ValidationException::withMessages([
            'package' => __('admin.packages.integrity.modified', [
                'label' => $report->label(),
                'locked_ref' => $this->refLabel($package),
                'id' => $package->agovena_id,
            ]),
        ]);
    }

    /**
     * Refuse files from a release tag that now points at another commit than the tag did when
     * packages were installed from it. Release tags never move, so a different commit means the
     * tag was rewritten or the files are not the release they claim to be.
     */
    public function assertTagNotMoved(string $repository, string $ref, ?string $commit): void
    {
        if ($commit === null) {
            return;
        }

        $locked = AgovenaPackage::query()
            ->where('source_type', PackageSourceType::Monorepo)
            ->where('source_locator', $repository)
            ->where('version_constraint', $ref)
            ->where('lock_basis', PackageLockBasis::Tag->value)
            ->whereNotNull('source_commit')
            ->where('source_commit', '!=', strtolower($commit))
            ->value('source_commit');
        if (! is_string($locked)) {
            return;
        }

        throw ValidationException::withMessages([
            'package' => __('admin.packages.integrity.tag_moved', [
                'ref' => $ref,
                'locked' => substr($locked, 0, 12),
                'commit' => substr(strtolower($commit), 0, 12),
            ]),
        ]);
    }

    public function record(AgovenaPackage $package, PackageLockBasis $basis, ?string $commit, string $treeSha256): void
    {
        $package->lock_basis = $basis;
        $package->source_commit = $commit !== null ? strtolower($commit) : null;
        $package->tree_sha256 = $treeSha256;
        $package->locked_at = now();
    }

    /**
     * Build the lock of a package that has none from the files installed now. When the package
     * came from the package repository and its stored ref still holds exactly these files, the
     * lock records that ref and commit; otherwise it records only the files (basis adopted).
     */
    public function adopt(AgovenaPackage $package): PackageLockBasis
    {
        $path = (string) $package->install_path;
        $actual = $this->hasher->of($path);
        [$basis, $commit] = $this->matchingSource($package, $actual) ?? [PackageLockBasis::Adopted, null];

        $this->record($package, $basis, $commit, $actual);
        $package->save();

        return $basis;
    }

    /**
     * Accept the files installed now as the package lock, after the operator checked a change.
     */
    public function accept(AgovenaPackage $package): string
    {
        $actual = $this->hasher->of((string) $package->install_path);
        $this->record($package, PackageLockBasis::Adopted, null, $actual);
        $package->save();

        return $actual;
    }

    public function refLabel(AgovenaPackage $package): string
    {
        return match ($package->source_type) {
            PackageSourceType::Monorepo => (string) $package->version_constraint,
            PackageSourceType::Zip => 'zip',
            default => $package->source_type->value,
        };
    }

    /**
     * @return array{0: PackageLockBasis, 1: string|null}|null
     */
    private function matchingSource(AgovenaPackage $package, string $actual): ?array
    {
        if ($package->source_type !== PackageSourceType::Monorepo || $package->composer_name === null) {
            return null;
        }

        try {
            $mapping = $this->map->resolve($package->composer_name, $package->kind);
            // Like the installer: a local package directory answers for the packages it holds.
            $local = OptionalPackagesPath::root();
            $candidate = $local !== null ? realpath($local.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $mapping['path'])) : false;
            if ($candidate !== false && is_dir($candidate)) {
                return hash_equals($this->hasher->of($candidate), $actual) ? [PackageLockBasis::LocalPath, null] : null;
            }

            $repository = trim((string) $package->source_locator) !== '' ? trim((string) $package->source_locator) : $this->map->defaultRepository();
            $ref = trim((string) $package->version_constraint);
            if ($ref === '' || $ref === '*') {
                return null;
            }
            $source = $this->checkout->resolve($repository, $ref, $mapping['path'], refresh: false);
            if (! hash_equals($this->hasher->of($source), $actual)) {
                return null;
            }
            $resolved = $this->checkout->resolvedRef($repository, $ref);

            return [$resolved->basis, $resolved->commit];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
