<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Installation\ApplicationSchemaStatus;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoRemoteCatalog;
use App\Agovena\Packages\PackageCompatibility;
use App\Agovena\Packages\PackageInstaller;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Models\AgovenaPackage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('agovena:upgrade {--without-package-updates : Do not update installed Modules and Extensions}')]
#[Description('Apply pending Agovena database migrations and update installed packages without destroying existing data')]
final class UpgradeCommand extends Command
{
    public function handle(
        ApplicationSchemaStatus $schema,
        ModuleManager $modules,
        ExtensionManager $extensions,
        PackageInstaller $packages,
        MonorepoRemoteCatalog $monorepo,
        PackageCompatibility $compatibility,
        MonorepoDefaultRef $defaultRef,
    ): int {
        $packages->recover();
        $pending = $schema->pending();
        if ($pending !== []) {
            $this->info('Pending application migrations:');
            foreach ($pending as $migration) {
                $this->line('  - '.$migration);
            }
            $this->newLine();
        } else {
            $this->line('No pending Core migrations detected before upgrade.');
        }

        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            $this->error('Core migrations failed. Package migrations were not started.');

            return self::FAILURE;
        }

        $updatesFailed = $this->option('without-package-updates')
            ? false
            : ! $this->updatePackages($packages, $monorepo, $modules, $extensions, $defaultRef);

        $modules->refresh();
        $extensions->refresh();
        $modules->migrateInstalled();
        $extensions->migrateInstalled();

        $this->clearCompiledViews();

        $schema->refresh();

        if (! $schema->isCurrent()) {
            $this->error('Pending migrations remain:');
            foreach ($schema->pending() as $migration) {
                $this->line('  - '.$migration);
            }
            $this->newLine();
            $this->error('Resolve these with php artisan migrate --force, then run agovena:upgrade again.');

            return self::FAILURE;
        }

        $blocked = $this->enabledPackagesThatCannotRun($modules, $extensions, $compatibility);
        if ($blocked !== []) {
            $this->error('These enabled packages cannot run on Agovena '.$compatibility->platformVersion().' and are not loaded until they are updated:');
            foreach ($blocked as $line) {
                $this->line('  - '.$line);
            }

            return self::FAILURE;
        }

        if ($updatesFailed) {
            return self::FAILURE;
        }

        $this->queueImageVariants();

        $this->info('Application schema is current. Existing data was not rebuilt.');

        return self::SUCCESS;
    }

    /**
     * An update from a release archive keeps storage/ and copies the new templates with the archive
     * timestamps, so compiled views of the previous release can look newer than the new templates and
     * would keep being served. Clearing them makes Blade compile the templates that are installed now.
     */
    private function clearCompiledViews(): void
    {
        if (! is_dir((string) config('view.compiled'))) {
            return;
        }

        try {
            $this->call('view:clear');
        } catch (\Throwable $e) {
            $this->warn('Compiled views were not cleared: '.$e->getMessage().' Run php artisan view:clear.');
        }
    }

    /**
     * Images stored before the responsive image pipeline existed get their WebP variants through
     * the queue. This never fails the upgrade: without variants the original images are served.
     */
    private function queueImageVariants(): void
    {
        try {
            $this->call('agovena:image-variants', ['--queue' => true]);
        } catch (\Throwable $e) {
            $this->warn('Image variants were not queued: '.$e->getMessage().' Run php artisan agovena:image-variants later.');
        }
    }

    /**
     * Update every installed package that has a newer version available or cannot run on this Core.
     * Each update is atomic: a failed update rolls back to the previously installed copy.
     */
    private function updatePackages(PackageInstaller $packages, MonorepoRemoteCatalog $monorepo, ModuleManager $modules, ExtensionManager $extensions, MonorepoDefaultRef $defaultRef): bool
    {
        $monorepo->syncAvailableVersions();

        $succeeded = true;
        $updatable = AgovenaPackage::query()
            ->whereNotIn('source_type', [PackageSourceType::Bundled, PackageSourceType::Zip])
            ->where('is_bundled', false)
            ->orderBy('kind')
            ->orderBy('agovena_id')
            ->get();

        foreach ($updatable as $package) {
            $manager = $package->kind === PackageKind::Module ? $modules : $extensions;
            $cannotRun = $manager->isInstalled($package->agovena_id)
                && ! $manager->status($package->agovena_id)['compatible'];
            if (! $packages->hasUpdate($package) && ! $cannotRun) {
                continue;
            }

            // Only a package that cannot run leaves its ref, and only when that ref was an earlier Core default.
            $storedRef = (string) $package->version_constraint;
            $targetRef = $cannotRun ? $defaultRef->upgradeTarget($package) : null;

            try {
                $updated = $packages->update($package->kind, $package->agovena_id, $targetRef);
                $this->line(sprintf(
                    'Updated %s %s to %s%s.',
                    $package->kind->value,
                    $package->agovena_id,
                    $updated->installed_version,
                    $targetRef !== null ? sprintf(' (package ref %s to %s)', $storedRef, $targetRef) : '',
                ));
            } catch (\Throwable $e) {
                $succeeded = false;
                $reason = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                $this->error(sprintf('Could not update %s %s: %s', $package->kind->value, $package->agovena_id, $reason));
                if ($cannotRun && $targetRef === null && $package->source_type === PackageSourceType::Monorepo) {
                    $this->line('  '.$this->keptRefHelp($package, $storedRef, $defaultRef));
                }
            }
        }

        return $succeeded;
    }

    private function keptRefHelp(AgovenaPackage $package, string $storedRef, MonorepoDefaultRef $defaultRef): string
    {
        $platform = (string) config('agovena.version');
        $current = $defaultRef->current();

        if ($storedRef === $current && in_array($storedRef, MonorepoDefaultRef::PREVIOUS, true)) {
            return sprintf(
                '%s stays on package ref %s because AGOVENA_PACKAGES_MONOREPO_REF selects it. Set AGOVENA_PACKAGES_MONOREPO_REF to an optional-packages release for Agovena %s (or remove it to use the Core default), run php artisan config:clear, then run php artisan agovena:upgrade again.',
                $package->agovena_id,
                $storedRef,
                $platform,
            );
        }

        if ($storedRef === $current) {
            return sprintf(
                '%s stays on package ref %s, the current default, which has no release for Agovena %s yet. Run php artisan agovena:upgrade again when one is published.',
                $package->agovena_id,
                $storedRef,
                $platform,
            );
        }

        return sprintf(
            '%s stays on package ref %s because that ref was chosen for this store, not set by an earlier Agovena default. Install a %s release that supports Agovena %s, then run php artisan agovena:upgrade again.',
            $package->agovena_id,
            $storedRef,
            $package->agovena_id,
            $platform,
        );
    }

    /**
     * @return list<string>
     */
    private function enabledPackagesThatCannotRun(ModuleManager $modules, ExtensionManager $extensions, PackageCompatibility $compatibility): array
    {
        $blocked = [];
        foreach ([$modules, $extensions] as $manager) {
            foreach ($manager->discover() as $manifest) {
                if (! $manager->isEnabled($manifest->id)) {
                    continue;
                }
                $problem = $compatibility->problem($manifest->id, $manifest->version, $manifest->agovena);
                if ($problem !== null) {
                    $blocked[] = $manifest->id.': '.$problem;
                }
            }
        }

        return $blocked;
    }
}
