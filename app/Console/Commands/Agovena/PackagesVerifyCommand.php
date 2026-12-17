<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Audit\PackageAuditTrail;
use App\Agovena\Packages\Integrity\PackageIntegrity;
use App\Agovena\Packages\Integrity\PackageIntegrityReport;
use App\Agovena\Packages\Integrity\PackageIntegrityState;
use App\Models\AgovenaPackage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Compares every installed Module and Extension with its package lock. Read-only unless asked to
 * record a missing lock or to accept a checked change.
 */
#[Signature('agovena:packages:verify
    {--record-missing : Record a lock for packages that have none yet, from the files installed now}
    {--accept= : Accept the files installed now as the lock of this package id, after you checked the change}
')]
#[Description('Check the installed Modules and Extensions against their package lock')]
final class PackagesVerifyCommand extends Command
{
    public function handle(PackageIntegrity $integrity, PackageAuditTrail $audit): int
    {
        $accept = $this->option('accept');
        if (is_string($accept) && trim($accept) !== '') {
            return $this->accept($integrity, $audit, trim($accept));
        }

        if ((bool) $this->option('record-missing')) {
            foreach ($integrity->inspectAll() as $report) {
                if ($report->state === PackageIntegrityState::Unlocked) {
                    $basis = $integrity->adopt($report->package);
                    $this->line(sprintf('Recorded the package lock of %s (%s).', $report->label(), $basis->value));
                }
            }
        }

        $reports = $integrity->inspectAll();
        if ($reports === []) {
            $this->info('No installed packages to verify.');

            return self::SUCCESS;
        }

        $this->table(
            ['Package', 'Version', 'Ref', 'Commit', 'Lock', 'Files'],
            array_map(fn (PackageIntegrityReport $report): array => [
                $report->label(),
                (string) $report->package->installed_version,
                $integrity->refLabel($report->package),
                $report->package->source_commit !== null ? substr($report->package->source_commit, 0, 12) : '-',
                $report->package->lock_basis->value ?? '-',
                $report->state->value,
            ], $reports),
        );

        $failed = 0;
        foreach ($reports as $report) {
            match ($report->state) {
                PackageIntegrityState::Modified => $this->error(sprintf(
                    '%s: the installed files differ from the package lock. Restore them with php artisan agovena:packages:ref %s --to=%s --replace-modified, or keep the change with php artisan agovena:packages:verify --accept=%s.',
                    $report->label(),
                    $report->package->agovena_id,
                    $integrity->refLabel($report->package),
                    $report->package->agovena_id,
                )),
                PackageIntegrityState::Missing => $this->error(sprintf('%s: the package directory is missing (%s).', $report->label(), (string) $report->package->install_path)),
                PackageIntegrityState::Unlocked => $this->warn(sprintf('%s has no package lock yet. Run php artisan agovena:upgrade or php artisan agovena:packages:verify --record-missing.', $report->label())),
                PackageIntegrityState::Verified => null,
            };
            if (in_array($report->state, [PackageIntegrityState::Modified, PackageIntegrityState::Missing], true)) {
                $failed++;
            }
        }

        if ($failed > 0) {
            return self::FAILURE;
        }

        $this->info('Every locked package matches its lock.');

        return self::SUCCESS;
    }

    private function accept(PackageIntegrity $integrity, PackageAuditTrail $audit, string $id): int
    {
        $packages = AgovenaPackage::query()->where('agovena_id', $id)->get();
        if ($packages->count() !== 1) {
            $this->error($packages->isEmpty() ? "Package {$id} is not installed." : "More than one package has the id {$id}.");

            return self::FAILURE;
        }

        /** @var AgovenaPackage $package */
        $package = $packages->first();
        $report = $integrity->inspect($package);
        if ($report->state === PackageIntegrityState::Missing || $package->is_bundled) {
            $this->error(sprintf('%s has no installed files to accept.', $report->label()));

            return self::FAILURE;
        }
        if ($report->state === PackageIntegrityState::Verified) {
            $this->info(sprintf('%s already matches its package lock.', $report->label()));

            return self::SUCCESS;
        }

        if (! $this->confirm(sprintf('Accept the files of %s as they are now? Agovena will treat them as the installed release from now on.', $report->label()), true)) {
            $this->line('Nothing changed.');

            return self::FAILURE;
        }

        $previous = $package->tree_sha256;
        $accepted = $integrity->accept($package);
        $audit->record('package.lock_accepted', $package->kind, $package->agovena_id, $package, [
            'previous_tree_sha256' => $previous,
            'tree_sha256' => $accepted,
        ], $package->installed_version);
        $this->info(sprintf('Accepted the files of %s as its package lock (adopted, sha256 %s).', $report->label(), substr($accepted, 0, 12)));

        return self::SUCCESS;
    }
}
