<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Enums\PackageLockBasis;

final readonly class ResolvedPackageOrigin
{
    /**
     * @param  PackageLockBasis  $basis  what the package lock records as the origin of the files
     * @param  string|null  $commit  the package repository commit the files came from, when known
     */
    public function __construct(
        public string $path,
        public ?string $cleanupPath = null,
        public PackageLockBasis $basis = PackageLockBasis::LocalPath,
        public ?string $commit = null,
    ) {}
}
