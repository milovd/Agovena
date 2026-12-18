<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agovena\Backups\DatabaseClients;
use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Agovena\Installation\InstallationRequirements;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Installation\RequirementCheck;
use App\Agovena\Installation\SetupToken;
use App\Agovena\Operations\SchedulerHealth;
use App\Agovena\Packages\Integrity\PackageIntegrity;
use App\Agovena\Packages\Integrity\PackageIntegrityState;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeViews;
use App\Enums\PackageLockBasis;
use App\Enums\PackageSourceType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AgovenaDoctorCommand extends Command
{
    protected $signature = 'agovena:doctor';

    protected $description = 'Check Agovena runtime requirements and installation readiness';

    public function handle(InstallationRequirements $requirements, InstallationState $state, SchedulerHealth $scheduler, SetupToken $setupToken): int
    {
        $this->info('Agovena doctor');
        $this->newLine();

        $failed = 0;
        $warnings = 0;

        foreach ([...$requirements->checks(), ...$this->platformChecks($scheduler, $state)] as $check) {
            $this->line($this->formatCheck($check));

            if (! $check->passed && $check->required) {
                $failed++;
            } elseif (! $check->passed) {
                $warnings++;
            }
        }

        $this->newLine();
        $this->line('Installation: '.($state->installed()
            ? '<info>installed</info> ('.$state->installedAt().')'
            : '<comment>not installed</comment>'));

        if (! $state->installed() && $setupToken->active()) {
            $expiresAt = $setupToken->expiresAt();
            $this->line('Setup link: '.match (true) {
                $setupToken->claimed() => 'opened in a browser; /install only works there',
                $expiresAt === null => 'unreadable; create a new one with php artisan agovena:setup-link',
                $expiresAt->isPast() => 'expired; create a new one with php artisan agovena:setup-link',
                default => 'waiting to be opened, until '.$expiresAt->toIso8601String(),
            });
        }

        $this->newLine();

        if ($failed > 0) {
            $this->error("{$failed} required check(s) failed.".($warnings > 0 ? " {$warnings} warning(s)." : ''));

            return self::FAILURE;
        }

        if ($warnings > 0) {
            $this->warn("All required checks passed with {$warnings} warning(s).");

            return self::SUCCESS;
        }

        $this->info('All checks passed.');

        return self::SUCCESS;
    }

    private function isLocalUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['', 'localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.test');
    }

    private function formatCheck(RequirementCheck $check): string
    {
        $status = $check->passed ? '<info>PASS</info>' : ($check->required ? '<error>FAIL</error>' : '<comment>WARN</comment>');
        $label = __($check->label);
        $detail = $check->technicalDetail ?? $check->detail;
        $suffix = $detail !== null ? " - {$detail}" : '';

        return "{$status} {$label}{$suffix}";
    }

    /** @return list<RequirementCheck> */
    private function platformChecks(SchedulerHealth $scheduler, InstallationState $state): array
    {
        $queue = (string) config('queue.default', '');
        $mail = (string) config('mail.default', '');
        $env = (string) config('app.env');
        // Debug output is a leak on any public URL, also when APP_ENV was left at local.
        $debugOff = ! (bool) config('app.debug') || ($env !== 'production' && $this->isLocalUrl((string) config('app.url')));
        $last = $scheduler->lastHeartbeat();
        $marker = $state->markerFile();
        $dbInstalled = $state->installed();
        $dbId = $state->installId();
        $markerOnly = $marker !== null && ! $dbInstalled;
        $dbWithoutMarker = $dbInstalled && $marker === null;
        $idMismatch = $marker !== null && $dbId !== null && $marker['install_id'] !== $dbId;

        return [
            new RequirementCheck(
                id: 'production_debug',
                label: 'installer.checks.production_debug',
                passed: $debugOff,
                required: $env === 'production',
                detail: 'APP_ENV='.$env.' APP_DEBUG='.(config('app.debug') ? 'true' : 'false'),
            ),
            new RequirementCheck(
                id: 'queue_connection',
                label: 'installer.checks.queue_connection',
                passed: $queue !== '' && $queue !== 'sync',
                required: false,
                detail: $queue,
            ),
            new RequirementCheck(
                id: 'mail_default',
                label: 'installer.checks.mail_default',
                passed: $mail !== '' && $mail !== 'log',
                required: false,
                detail: $mail,
            ),
            new RequirementCheck(
                id: 'scheduler',
                label: 'installer.checks.scheduler',
                passed: ! $scheduler->isStale(),
                // Fail (not only warn) when subscriptions/provisioning/unpaid-cancel need cron.
                required: $scheduler->isRequired(),
                detail: $last?->toIso8601String() ?? 'none',
            ),
            new RequirementCheck(
                id: 'https',
                label: 'installer.checks.https',
                passed: $env !== 'production' || str_starts_with((string) config('app.url'), 'https://'),
                required: false,
                detail: (string) config('app.url'),
            ),
            new RequirementCheck(
                id: 'install_restore',
                label: 'installer.checks.install_restore',
                passed: ! $markerOnly && ! $dbWithoutMarker && ! $idMismatch,
                required: false,
                detail: $this->restoreDetail($markerOnly, $dbWithoutMarker, $idMismatch),
            ),
            ...$this->runtimeHealthChecks($env),
            ...array_filter([app(DatabaseClients::class)->check()]),
            $this->themeViewsCheck(),
            ...$this->packageChecks(),
        ];
    }

    /**
     * The installed packages against their package lock, and whether packages come from a release
     * tag. Both only warn: the files keep running, the operator decides what to do.
     *
     * @return list<RequirementCheck>
     */
    private function packageChecks(): array
    {
        try {
            if (! Schema::hasTable('agovena_packages') || ! Schema::hasColumn('agovena_packages', 'tree_sha256')) {
                return [];
            }
        } catch (\Throwable) {
            return [];
        }

        $reports = app(PackageIntegrity::class)->inspectAll();
        $byState = [];
        $unverifiedOrigin = [];
        $officialUploads = [];
        $branchPackages = [];
        $official = array_keys((array) config('agovena.packages.monorepo.packages', []));
        foreach ($reports as $report) {
            $byState[$report->state->value][] = $report->package->agovena_id;
            $basis = $report->package->lock_basis;
            if ($basis === PackageLockBasis::Branch) {
                $branchPackages[] = $report->package->agovena_id;
            }
            if ($report->package->source_type === PackageSourceType::Zip && in_array($report->package->agovena_id, $official, true)) {
                $officialUploads[] = $report->package->agovena_id;
            } elseif ($basis !== null && ! $basis->verifiesOrigin()) {
                $unverifiedOrigin[] = $report->package->agovena_id.' ('.$basis->value.')';
            }
        }

        $problems = [];
        foreach ([
            PackageIntegrityState::Modified->value => 'files changed after install: %s (run php artisan agovena:packages:verify)',
            PackageIntegrityState::Missing->value => 'files missing: %s',
            PackageIntegrityState::Unlocked->value => 'no lock yet: %s (run php artisan agovena:upgrade)',
        ] as $state => $text) {
            if (($byState[$state] ?? []) !== []) {
                $problems[] = sprintf($text, implode(', ', $byState[$state]));
            }
        }
        if ($officialUploads !== []) {
            $problems[] = 'uploaded ZIP with the id of an official package, not checked against its release: '.implode(', ', $officialUploads);
        }
        $verified = count($byState[PackageIntegrityState::Verified->value] ?? []);
        $detail = $problems !== []
            ? implode('; ', $problems)
            : $verified.' package(s) match their lock';
        if ($unverifiedOrigin !== []) {
            $detail .= '; origin not checked against a release: '.implode(', ', $unverifiedOrigin);
        }

        $defaultRef = app(MonorepoDefaultRef::class);
        $current = $defaultRef->current();
        $refProblems = [];
        if ($defaultRef->currentIsMoving()) {
            $refProblems[] = sprintf('new packages install from %s, a branch whose files can change; set AGOVENA_PACKAGES_MONOREPO_REF=v%s on a production store', $current, (string) config('agovena.version'));
        }
        if ($branchPackages !== []) {
            $refProblems[] = 'installed from a branch: '.implode(', ', $branchPackages).' (move them with php artisan agovena:packages:ref)';
        }

        return [
            new RequirementCheck(
                id: 'package_integrity',
                label: 'installer.checks.package_integrity',
                passed: $problems === [],
                required: false,
                detail: $detail,
            ),
            new RequirementCheck(
                id: 'package_ref',
                label: 'installer.checks.package_ref',
                passed: $refProblems === [],
                required: false,
                detail: $refProblems !== [] ? implode('; ', $refProblems) : $current.' (release tag)',
            ),
        ];
    }

    private function themeViewsCheck(): RequirementCheck
    {
        $theme = app(ThemeManager::class)->active();
        $missing = app(ThemeViews::class)->missing($theme);

        return new RequirementCheck(
            id: 'theme_views',
            label: 'installer.checks.theme_views',
            passed: $missing === [],
            required: false,
            detail: $missing === []
                ? $theme->id
                : $theme->id.' is missing '.count($missing).' view(s) that come from the Default Theme: '.implode(', ', $missing),
        );
    }

    /** @return list<RequirementCheck> */
    private function runtimeHealthChecks(string $env): array
    {
        $logs = storage_path('logs');
        $logsWritable = is_dir($logs) ? is_writable($logs) : is_writable(storage_path());
        $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $hasAssets = is_file(public_path('build/manifest.json'))
            || is_file(public_path('build/.vite/manifest.json'));
        $privateServe = (bool) config('filesystems.disks.local.serve', false);
        $storage = str_replace('\\', '/', storage_path());
        $ephemeral = str_contains($storage, '/tmp/')
            || str_ends_with($storage, '/tmp')
            || str_contains(strtolower($storage), '/temp/');

        $unreadable = $this->unreadableProductCount();

        return [
            new RequirementCheck(
                id: 'logs_writable',
                label: 'installer.checks.logs_writable',
                passed: $logsWritable,
                required: true,
                detail: $logs,
            ),
            new RequirementCheck(
                id: 'failed_jobs',
                label: 'installer.checks.failed_jobs',
                passed: $failedJobs === 0,
                required: false,
                detail: (string) $failedJobs,
            ),
            new RequirementCheck(
                id: 'unreadable_product_config',
                label: 'installer.checks.unreadable_product_config',
                passed: $unreadable === 0,
                required: false,
                detail: $unreadable === 0
                    ? '0 product(s)'
                    : $unreadable.' product(s) are hidden from the storefront because a capability config cannot be read (usually an APP_KEY change). '
                        .'Open each one in Admin, fill in the capability settings again and save.',
            ),
            $this->queueOutboxFallbackCheck(),
            new RequirementCheck(
                id: 'frontend_assets',
                label: 'installer.checks.frontend_assets',
                passed: $env !== 'production' || $hasAssets,
                required: false,
                detail: $hasAssets ? 'public/build/manifest.json' : 'missing public/build (run npm run build, or ship a release artifact)',
            ),
            new RequirementCheck(
                id: 'private_disk',
                label: 'installer.checks.private_disk',
                passed: ! $privateServe,
                required: $env === 'production',
                detail: 'filesystems.disks.local.serve='.($privateServe ? 'true' : 'false'),
            ),
            new RequirementCheck(
                id: 'storage_persistent',
                label: 'installer.checks.storage_persistent',
                passed: ! $ephemeral,
                required: false,
                detail: $storage,
            ),
        ];
    }

    private function unreadableProductCount(): int
    {
        if (! Schema::hasTable('product_capabilities')) {
            return 0;
        }

        return count(app(ProductCapabilityRegistry::class)->unreadableProductIds());
    }

    private function queueOutboxFallbackCheck(): RequirementCheck
    {
        $shared = (bool) config('queue.outbox_fallback_shared', false);
        $disk = (string) config('queue.outbox_fallback_disk', 'local');

        return new RequirementCheck(
            id: 'queue_outbox_fallback',
            label: 'installer.checks.queue_outbox_fallback',
            passed: $shared,
            required: false,
            detail: $shared
                ? 'shared disk: '.$disk
                : 'QUEUE_OUTBOX_FALLBACK_SHARED is not enabled, so a job whose database journal write fails is refused instead of kept on the fallback disk. '
                    .'Single server: set QUEUE_OUTBOX_FALLBACK_SHARED=true (QUEUE_OUTBOX_FALLBACK_DISK=local). '
                    .'Several app servers: point QUEUE_OUTBOX_FALLBACK_DISK at a disk all of them share first.',
        );
    }

    private function restoreDetail(bool $markerOnly, bool $dbWithoutMarker, bool $idMismatch): string
    {
        if ($markerOnly) {
            return 'storage marker exists without a database install lock';
        }
        if ($dbWithoutMarker) {
            return 'database is installed but storage/app/agovena/installed.json is missing';
        }
        if ($idMismatch) {
            return 'database install id does not match the storage marker';
        }

        return 'database lock and storage marker agree';
    }
}
