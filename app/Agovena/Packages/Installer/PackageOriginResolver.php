<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Agovena\Packages\ComposerRunner;
use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\OptionalPackagesPath;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Packages\PackageSourceValidator;
use App\Agovena\Packages\ResolvedPackageOrigin;
use App\Agovena\Packages\ZipPackageExtractor;
use App\Enums\PackageLockBasis;
use App\Enums\PackageSourceType;
use Illuminate\Validation\ValidationException;

/**
 * Resolves a package source to a local directory to install from.
 *
 * @internal Used by PackageInstaller only.
 */
final class PackageOriginResolver
{
    public function __construct(
        private readonly PackageSourceValidator $validator,
        private readonly ComposerRunner $composer,
        private readonly MonorepoCheckout $monorepoCheckout,
        private readonly MonorepoPackageMap $monorepoMap,
        private readonly ZipPackageExtractor $zipExtractor,
    ) {}

    public function resolveOrigin(PackageSource $source): ResolvedPackageOrigin
    {
        return match ($source->sourceType) {
            PackageSourceType::Path => new ResolvedPackageOrigin($this->validator->assertPath($source->locator)),
            PackageSourceType::Zip => $this->uploaded($this->zipExtractor->extract($source->locator, $source->kind)),
            PackageSourceType::Composer => new ResolvedPackageOrigin($this->composer->require(
                $source->composerName ?? $source->locator,
                $source->constraint,
            )->path, basis: PackageLockBasis::Composer),
            PackageSourceType::Vcs => new ResolvedPackageOrigin($this->composer->require(
                (string) $source->composerName,
                $source->constraint,
                $source->locator,
            )->path, basis: PackageLockBasis::Composer),
            PackageSourceType::Monorepo => $this->resolveMonorepoOrigin($source),
            PackageSourceType::Bundled => throw ValidationException::withMessages([
                'package' => __('admin.packages.bundled_use_lifecycle'),
            ]),
        };
    }

    private function uploaded(ResolvedPackageOrigin $origin): ResolvedPackageOrigin
    {
        return new ResolvedPackageOrigin($origin->path, $origin->cleanupPath, PackageLockBasis::Upload);
    }

    private function resolveMonorepoOrigin(PackageSource $source): ResolvedPackageOrigin
    {
        $packageKey = (string) $source->composerName;
        $mapping = $this->monorepoMap->resolve($packageKey, $source->kind);
        $subdirectory = $source->subdirectory ?? $mapping['path'];

        if ($source->subdirectory !== null) {
            $this->monorepoMap->assertSubdirectory($source->subdirectory);
            if ($source->subdirectory !== $mapping['path']) {
                throw ValidationException::withMessages([
                    'package' => __('admin.packages.monorepo_subdirectory_mismatch', [
                        'expected' => $mapping['path'],
                        'actual' => $source->subdirectory,
                    ]),
                ]);
            }
        }

        $repository = trim($source->locator);
        if ($repository === '') {
            $repository = $this->monorepoMap->defaultRepository();
        }

        $ref = $source->constraint;
        if ($ref === '' || $ref === '*') {
            $ref = 'main';
        }

        $localRoot = OptionalPackagesPath::root();
        if ($localRoot !== null) {
            $candidate = $localRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subdirectory);
            $resolved = realpath($candidate);
            if ($resolved !== false && is_dir($resolved)) {
                // A development checkout of the package repository: whatever is on disk, no ref.
                return new ResolvedPackageOrigin($resolved, basis: PackageLockBasis::LocalPath);
            }
        }

        $path = $this->monorepoCheckout->resolve($repository, $ref, $subdirectory);
        $resolvedRef = $this->monorepoCheckout->resolvedRef($repository, $ref);

        return new ResolvedPackageOrigin($path, basis: $resolvedRef->basis, commit: $resolvedRef->commit);
    }

    public function resolvedSourceLocator(PackageSource $source): string
    {
        if ($source->sourceType !== PackageSourceType::Monorepo) {
            return $source->locator;
        }

        $repository = trim($source->locator);

        return $repository !== '' ? $repository : $this->monorepoMap->defaultRepository();
    }
}
