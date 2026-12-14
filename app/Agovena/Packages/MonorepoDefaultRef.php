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
 * an earlier Core default, or the release tag an earlier update guide prescribed, and differs from
 * the ref in effect now follows Agovena's choice rather than a ref the merchant picked.
 */
final class MonorepoDefaultRef
{
    /**
     * Refs that earlier Core releases chose for a store: their default ref (`v0.0.1`) and the
     * optional-packages releases that the v0.0.2 and v0.0.3 update guides told stores to pin. When a
     * release changes the default ref or the guide names a new release tag to pin, add the previous
     * one here so agovena:upgrade can move packages that were installed on it and can no longer run.
     */
    public const PREVIOUS = ['v0.0.1', 'v0.0.2', 'v0.0.3'];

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
