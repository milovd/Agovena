<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Enums\PackageLockBasis;

/**
 * What a monorepo ref resolved to: a tag, a branch or a commit, and the commit SHA the files
 * came from (null when the source could not tell, such as an archive without a commit comment).
 */
final readonly class ResolvedMonorepoRef
{
    public function __construct(
        public PackageLockBasis $basis,
        public ?string $commit,
    ) {}
}
