<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Integrity;

enum PackageIntegrityState: string
{
    /** The installed files match the package lock. */
    case Verified = 'verified';
    /** The installed files differ from the package lock. */
    case Modified = 'modified';
    /** The package directory is gone. */
    case Missing = 'missing';
    /** The package has no lock yet (installed before Core recorded locks). */
    case Unlocked = 'unlocked';
}
