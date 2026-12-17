<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Events\PackageUpdateFound;
use App\Models\AgovenaPackage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Refreshes the available version of installed packages from their source and
 * remembers when each package kind was last checked. Applying an update stays
 * with PackageInstaller::update(), the same path agovena:upgrade uses.
 */
final class PackageUpdateChecker
{
    private const CACHE_PREFIX = 'agovena:packages:update-check:';

    public function __construct(
        private readonly MonorepoRemoteCatalog $monorepo,
        private readonly PackageManifestReader $manifests,
        private readonly PackageInstaller $installer,
    ) {}

    public function check(?PackageKind $kind = null): PackageUpdateCheckResult
    {
        $kinds = $kind === null ? PackageKind::cases() : [$kind];
        $checked = [];
        $failed = [];
        $updates = [];

        foreach ($kinds as $current) {
            $monorepo = $this->monorepo->syncAvailableVersions(kind: $current);
            $local = $this->syncPathPackages($current);

            $result = new PackageUpdateCheckResult(
                checkedAt: CarbonImmutable::now(),
                checked: [...$monorepo['checked'], ...$local['checked']],
                failed: [...$monorepo['failed'], ...$local['failed']],
                updates: $this->pendingUpdates($current),
            );
            Cache::forever(self::CACHE_PREFIX.$current->value, $result->summary());
            $this->announceUpdates($current, $result->updates);

            $checked = [...$checked, ...$result->checked];
            $failed = [...$failed, ...$result->failed];
            $updates = [...$updates, ...$result->updates];
        }

        return new PackageUpdateCheckResult(CarbonImmutable::now(), $checked, $failed, $updates);
    }

    /**
     * Tell listeners (webhooks) about every update found. Listeners dedupe per version, so a
     * daily check does not repeat an update that was announced before.
     *
     * @param  array<string, string>  $updates
     */
    private function announceUpdates(PackageKind $kind, array $updates): void
    {
        if ($updates === []) {
            return;
        }

        $installed = AgovenaPackage::query()
            ->where('kind', $kind)
            ->whereIn('agovena_id', array_keys($updates))
            ->pluck('installed_version', 'agovena_id');

        foreach ($updates as $id => $version) {
            $current = $installed[$id] ?? null;
            PackageUpdateFound::dispatch((string) $id, $kind->value, is_string($current) ? $current : null, $version);
        }
    }

    /**
     * Installed packages with a newer known version, without contacting any source.
     *
     * @return array<string, string> Agovena id => available version
     */
    public function pendingUpdates(PackageKind $kind): array
    {
        $updates = [];
        AgovenaPackage::query()
            ->where('kind', $kind)
            ->orderBy('agovena_id')
            ->get()
            ->each(function (AgovenaPackage $package) use (&$updates): void {
                if ($this->installer->hasUpdate($package)) {
                    $updates[$package->agovena_id] = (string) $package->available_version;
                }
            });

        return $updates;
    }

    /**
     * @return array{checked_at: CarbonImmutable, checked: int, failed: int, updates: int}|null
     */
    public function lastCheck(PackageKind $kind): ?array
    {
        $stored = Cache::get(self::CACHE_PREFIX.$kind->value);
        if (! is_array($stored) || ! is_string($stored['checked_at'] ?? null)) {
            return null;
        }

        try {
            $checkedAt = CarbonImmutable::parse($stored['checked_at']);
        } catch (Throwable) {
            return null;
        }

        return [
            'checked_at' => $checkedAt,
            'checked' => (int) ($stored['checked'] ?? 0),
            'failed' => (int) ($stored['failed'] ?? 0),
            'updates' => (int) ($stored['updates'] ?? 0),
        ];
    }

    /**
     * Path packages are re-read from the directory they were installed from.
     *
     * @return array{checked: list<string>, failed: list<string>}
     */
    private function syncPathPackages(PackageKind $kind): array
    {
        $checked = [];
        $failed = [];

        AgovenaPackage::query()
            ->where('kind', $kind)
            ->where('source_type', PackageSourceType::Path)
            ->where('is_bundled', false)
            ->each(function (AgovenaPackage $package) use (&$checked, &$failed): void {
                $directory = (string) $package->source_locator;
                if ($directory === '') {
                    return;
                }

                try {
                    if (! is_dir($directory)) {
                        throw new \RuntimeException('Package source directory ['.$directory.'] is missing.');
                    }
                    $package->available_version = $this->manifests->read($directory)['version'];
                    $package->save();
                    $checked[] = $package->agovena_id;
                } catch (Throwable $exception) {
                    report($exception);
                    $failed[] = $package->agovena_id;
                }
            });

        return ['checked' => $checked, 'failed' => $failed];
    }
}
