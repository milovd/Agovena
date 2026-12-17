<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Packages\Integrity\PackageIntegrity;
use App\Agovena\Packages\Integrity\PackageIntegrityState;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoRemoteCatalog;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSourceValidator;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Moves official packages to another ref of the package repository, for example from the
 * release a store pinned earlier (v0.0.4) to the release of its new Core version. agovena:upgrade
 * only moves a package that can no longer run; this moves any package on request. Each package
 * is updated in one step that rolls back to the previous files and data when it fails.
 */
#[Signature('agovena:packages:ref
    {packages?* : Package ids to move, for example domains mollie}
    {--to= : The ref to move to (default: the configured package ref, AGOVENA_PACKAGES_MONOREPO_REF)}
    {--all : Move every package that is on another ref}
    {--dry-run : Show what would move and change nothing}
    {--replace-modified : Also replace packages whose files no longer match their package lock}
')]
#[Description('Move Modules and Extensions to another ref of the package repository')]
final class PackagesRefCommand extends Command
{
    public function handle(
        PackageInstaller $installer,
        MonorepoRemoteCatalog $remote,
        MonorepoDefaultRef $defaultRef,
        PackageIntegrity $integrity,
        PackageSourceValidator $validator,
    ): int {
        $target = trim((string) ($this->option('to') ?: $defaultRef->current()));
        try {
            $validator->assertGitRef($target);
        } catch (ValidationException $e) {
            $this->error((string) collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }
        if ($target === '' || $target === '*') {
            $this->error('Name the ref to move to with --to.');

            return self::FAILURE;
        }

        $packages = $this->selectedPackages($target);
        if ($packages === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $replaceModified = (bool) $this->option('replace-modified');
        $this->line(sprintf('Package repository ref: %s%s', $target, $dryRun ? ' (dry run, nothing changes)' : ''));
        if (MonorepoDefaultRef::isMoving($target)) {
            $this->warn(sprintf('%s is a branch: its files can change between two installs. Use a release tag (v%s) on a production store.', $target, (string) config('agovena.version')));
        }

        if ($packages->isEmpty()) {
            $this->info(sprintf('Every package is already on %s.', $target));

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($packages as $package) {
            $label = strtolower($package->kind->value).' '.$package->agovena_id;
            $from = sprintf('%s (%s)', (string) $package->installed_version, $integrity->refLabel($package));
            $modified = $integrity->inspect($package)->state === PackageIntegrityState::Modified;

            if ($dryRun) {
                try {
                    $version = $remote->remoteVersion((string) $package->composer_name, $package->kind, $target);
                } catch (Throwable $e) {
                    $failed++;
                    $this->error(sprintf('Would not move %s: %s could not be read (%s).', $label, $target, $this->reason($e)));

                    continue;
                }

                if ($modified && ! $replaceModified) {
                    $failed++;
                    $this->error(sprintf('Would not move %s %s: its files changed after install. Add --replace-modified to replace them.', $label, $from));

                    continue;
                }

                $this->line(sprintf('Would %s %s %s to %s (%s)%s.', trim((string) $package->version_constraint) === $target ? 'reinstall' : 'move', $label, $from, $version, $target, $modified ? ', replacing files that changed after install' : ''));

                continue;
            }

            try {
                $sameRef = trim((string) $package->version_constraint) === $target;
                $updated = $installer->update($package->kind, $package->agovena_id, $target, $replaceModified);
                $this->info(sprintf(
                    '%s %s %s to %s (%s%s).',
                    $sameRef ? 'Reinstalled' : 'Moved',
                    $label,
                    $from,
                    (string) $updated->installed_version,
                    $target,
                    $updated->source_commit !== null ? ', commit '.substr($updated->source_commit, 0, 12) : '',
                ));
            } catch (Throwable $e) {
                $failed++;
                if (! $e instanceof ValidationException) {
                    report($e);
                }
                $this->error(sprintf('Could not move %s: %s The package keeps its previous files and data.', $label, $this->reason($e)));
            }
        }

        if ($failed > 0) {
            $this->error(sprintf('%d of %d package(s) %s.', $failed, $packages->count(), $dryRun ? 'would not move' : 'did not move'));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, AgovenaPackage>|null null when the selection is invalid
     */
    private function selectedPackages(string $target): ?Collection
    {
        $ids = [];
        foreach ((array) $this->argument('packages') as $id) {
            foreach (explode(',', (string) $id) as $part) {
                if (trim($part) !== '') {
                    $ids[] = trim($part);
                }
            }
        }
        $ids = array_values(array_unique($ids));

        $monorepo = AgovenaPackage::query()
            ->where('source_type', PackageSourceType::Monorepo)
            ->where('is_bundled', false)
            ->orderBy('kind')
            ->orderBy('agovena_id')
            ->get();

        if ($ids === []) {
            if (! (bool) $this->option('all')) {
                $this->error('Name the packages to move, or use --all for every package on another ref.');

                return null;
            }

            return $monorepo->filter(fn (AgovenaPackage $package): bool => trim((string) $package->version_constraint) !== $target)->values();
        }

        $selected = $monorepo->filter(fn (AgovenaPackage $package): bool => in_array($package->agovena_id, $ids, true))->values();
        $unknown = array_values(array_diff($ids, $selected->pluck('agovena_id')->all()));
        if ($unknown !== []) {
            $this->error(sprintf('Not installed from the package repository: %s.', implode(', ', $unknown)));

            return null;
        }

        return $selected;
    }

    private function reason(Throwable $e): string
    {
        $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();

        return is_string($message) ? $message : $e->getMessage();
    }
}
