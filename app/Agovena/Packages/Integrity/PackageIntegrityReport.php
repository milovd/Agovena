<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Integrity;

use App\Models\AgovenaPackage;

final readonly class PackageIntegrityReport
{
    public function __construct(
        public AgovenaPackage $package,
        public PackageIntegrityState $state,
        public ?string $actualTreeSha256 = null,
    ) {}

    public function label(): string
    {
        return strtolower($this->package->kind->value).' '.$this->package->agovena_id;
    }
}
