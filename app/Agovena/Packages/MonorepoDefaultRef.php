<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;

/**
 * The package ref that Core installs monorepo packages from, and which stored refs still follow it.
 *
 * Every monorepo install stores the default ref that was in effect (`version_constraint`). A store
 * chooses a different ref only through AGOVENA_PACKAGES_MONOREPO_REF, so a stored ref that equals
 * an earlier Core default and differs from the ref in effect now was never chosen by the store.
 */
final class MonorepoDefaultRef
{
    /**
     * Default refs of earlier Core releases. When a release changes the default ref, add the
     * previous one here so agovena:upgrade can move packages that were installed on it.
     */
    public const PREVIOUS = ['v0.0.1'];

    public function current(): string
    {
        $ref = (string) config('agovena.packages.monorepo.default_ref', 'main');

        return $ref === '' || $ref === '*' ? 'main' : $ref;
    }

    /**
     * The ref agovena:upgrade may move this package to, or null when its ref must stay.
     */
    public function upgradeTarget(AgovenaPackage $package): ?string
    {
        if ($package->source_type !== PackageSourceType::Monorepo) {
            return null;
        }

        $stored = trim((string) $package->version_constraint);
        $current = $this->current();
        if ($stored === $current || ! in_array($stored, self::PREVIOUS, true)) {
            return null;
        }

        return $current;
    }
}
