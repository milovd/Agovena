<?php

declare(strict_types=1);

namespace App\Agovena\Operations;

use App\Agovena\Installation\ApplicationSchemaStatus;
use App\Agovena\Packages\PackageCatalog;
use App\Agovena\Packages\PackageUpdateChecker;
use App\Enums\PackageKind;
use App\Enums\PackageLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SystemOperationsStatus
{
    public function __construct(
        private readonly ApplicationSchemaStatus $schema,
        private readonly SchedulerHealth $scheduler,
        private readonly PackageCatalog $packages,
        private readonly ProviderHealthSummary $providers,
        private readonly PackageUpdateChecker $updateChecker,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        $schema = $this->schema->viewData();
        // Rendering uses the last known versions; contacting package sources is an explicit
        // Admin action or the scheduled agovena:check-package-updates run.
        $available = [
            PackageKind::Module->value => $this->updateChecker->pendingUpdates(PackageKind::Module),
            PackageKind::Extension->value => $this->updateChecker->pendingUpdates(PackageKind::Extension),
        ];
        $updates = [];
        foreach ([...$this->packages->modules(), ...$this->packages->extensions()] as $row) {
            if ($row['lifecycle'] === PackageLifecycle::UpdateAvailable) {
                $updates[] = [
                    'name' => $row['name'],
                    'id' => $row['id'],
                    'kind' => $row['kind']->value,
                    'version' => $row['version'],
                    'available' => $available[$row['kind']->value][$row['id']] ?? null,
                ];
            }
        }

        return [
            ...$schema,
            'platformVersion' => (string) config('agovena.version', '0.1.0'),
            'scheduler' => $this->scheduler->snapshot(),
            'queue' => (string) config('queue.default', ''),
            'mail' => (string) config('mail.default', ''),
            'failedJobs' => $this->failedJobCount(),
            'packageUpdates' => $updates,
            'packageUpdatesCheckedAt' => $this->oldestUpdateCheck(),
            'providerHealth' => $this->providers->rows(),
        ];
    }

    /** The least recent check across package kinds, or null when a kind was never checked. */
    private function oldestUpdateCheck(): ?string
    {
        $oldest = null;
        foreach (PackageKind::cases() as $kind) {
            $last = $this->updateChecker->lastCheck($kind);
            if ($last === null) {
                return null;
            }
            if ($oldest === null || $last['checked_at']->lessThan($oldest)) {
                $oldest = $last['checked_at'];
            }
        }

        return $oldest->diffForHumans();
    }

    private function failedJobCount(): int
    {
        if (! Schema::hasTable('failed_jobs')) {
            return 0;
        }

        return (int) DB::table('failed_jobs')->count();
    }
}
