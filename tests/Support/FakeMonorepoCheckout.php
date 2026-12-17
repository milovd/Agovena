<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Agovena\Packages\MonorepoCheckout;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoPackageMap;
use App\Agovena\Packages\ResolvedMonorepoRef;
use App\Enums\PackageLockBasis;
use Illuminate\Validation\ValidationException;

final class FakeMonorepoCheckout implements MonorepoCheckout
{
    /** @var array<string, string> repository URL => monorepo root directory */
    private array $repositories = [];

    /** @var array<string, array<string, string>> repository URL => ref => monorepo root directory */
    private array $refRepositories = [];

    /** @var array<string, array<string, string>> repository URL => ref => commit SHA */
    private array $commits = [];

    /** @var list<array{url: string, ref: string, subdirectory: string, refresh: bool}> */
    public array $resolved = [];

    public function __construct(
        private readonly MonorepoPackageMap $packageMap,
    ) {}

    public function map(string $repositoryUrl, string $rootPath): void
    {
        $this->repositories[$repositoryUrl] = $rootPath;
    }

    /** Serve a different monorepo root for one ref, like a tagged release of the package repository. */
    public function mapRef(string $repositoryUrl, string $ref, string $rootPath): void
    {
        $this->refRepositories[$repositoryUrl][$ref] = $rootPath;
    }

    /** Let a ref resolve to this commit, like a tag that was moved to another commit upstream. */
    public function pinCommit(string $repositoryUrl, string $ref, string $commit): void
    {
        $this->commits[$repositoryUrl][$ref] = $commit;
    }

    /**
     * A ref that looks like a release tag is a tag, a 40-character SHA a commit, anything else a
     * branch. The commit is stable per mapped root and ref unless pinCommit() set one.
     */
    public function resolvedRef(string $repositoryUrl, string $ref): ResolvedMonorepoRef
    {
        $root = $this->refRepositories[$repositoryUrl][$ref] ?? $this->repositories[$repositoryUrl] ?? '';
        $commit = $this->commits[$repositoryUrl][$ref] ?? sha1($root.'|'.$ref);
        $basis = match (true) {
            preg_match('/\A[0-9a-f]{40}\z/i', $ref) === 1 => PackageLockBasis::Commit,
            MonorepoDefaultRef::looksLikeReleaseTag($ref) => PackageLockBasis::Tag,
            default => PackageLockBasis::Branch,
        };

        return new ResolvedMonorepoRef($basis, $commit);
    }

    public function resolve(string $repositoryUrl, string $ref, string $subdirectory, bool $refresh = true): string
    {
        $this->resolved[] = [
            'url' => $repositoryUrl,
            'ref' => $ref,
            'subdirectory' => $subdirectory,
            'refresh' => $refresh,
        ];

        $root = $this->refRepositories[$repositoryUrl][$ref] ?? $this->repositories[$repositoryUrl] ?? null;
        if ($root === null || ! is_dir($root)) {
            throw ValidationException::withMessages([
                'package' => 'Fake monorepo not mapped: '.$repositoryUrl,
            ]);
        }

        $subdirectory = $this->packageMap->assertSubdirectory($subdirectory);
        $path = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subdirectory);
        $resolved = realpath($path);
        if ($resolved === false || ! is_dir($resolved)) {
            throw ValidationException::withMessages([
                'package' => __('admin.packages.monorepo_subdirectory_missing', ['path' => $subdirectory]),
            ]);
        }

        return $resolved;
    }
}
