<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

interface MonorepoCheckout
{
    /**
     * Resolve a package subdirectory inside a monorepo checkout at the given ref.
     */
    public function resolve(string $repositoryUrl, string $ref, string $subdirectory, bool $refresh = true): string;

    /**
     * Whether the ref resolved by the last resolve() call for this repository and ref is a tag, a
     * branch or a commit, and the commit its files came from. A tag that no longer points at the
     * checked-out commit is refused.
     */
    public function resolvedRef(string $repositoryUrl, string $ref): ResolvedMonorepoRef;
}
