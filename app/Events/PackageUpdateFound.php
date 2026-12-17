<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A package update check found a newer version of an installed Module or Extension.
 */
final class PackageUpdateFound
{
    use Dispatchable;

    public function __construct(
        public string $packageId,
        public string $kind,
        public ?string $installedVersion,
        public string $availableVersion,
    ) {}
}
