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
     * Refs that earlier Core releases chose for a store: their default ref (`v0.0.1`, and the
     * `main` branch of v0.0.2 to v0.0.4) and the optional-packages releases that the v0.0.2 and
     * v0.0.3 update guides told stores to pin. When a release changes the default ref or the guide
     * names a new release tag to pin, add the previous one here so agovena:upgrade can move packages
     * that were installed on it and can no longer run.
     */
    public const PREVIOUS = ['v0.0.1', 'main', 'v0.0.2', 'v0.0.3', 'v0.0.4'];

    public function current(): string
    {
        $ref = (string) config('agovena.packages.monorepo.default_ref', 'main');

        return $ref === '' || $ref === '*' ? 'main' : $ref;
    }

    /**
     * A release tag of the package repository (`v0.1.0`, `v1.2.3-rc.1`). Core installs official
     * packages from the tag of its own release; anything else is a branch or a commit.
     */
    public static function looksLikeReleaseTag(string $ref): bool
    {
        return preg_match('/\Av\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?\z/', trim($ref)) === 1;
    }

    /**
     * Whether the ref names something that can move: not a release tag and not a commit SHA. Such a
     * ref (`main`) is for development only, because the package files can change between installs.
     */
    public static function isMoving(string $ref): bool
    {
        $ref = trim($ref);

        return ! self::looksLikeReleaseTag($ref) && preg_match('/\A[0-9a-f]{40}\z/i', $ref) !== 1;
    }

    /** Whether the ref in effect for new installs is a moving ref. */
    public function currentIsMoving(): bool
    {
        return self::isMoving($this->current());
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
