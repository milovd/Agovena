<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Packages\PackageUpdateChecker;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Concerns\RequiresRecentPassword;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

trait InstallsRemotePackages
{
    use RequiresRecentPassword;
    use WithFileUploads;

    public string $packageName = '';

    public string $versionConstraint = '*';

    public string $repositoryUrl = '';

    public mixed $packageZip = null;

    abstract protected function packageKind(): PackageKind;

    abstract protected function packageManagePermission(): string;

    // Installing runs the package's PHP code (providers, migrations), so every install path asks for the password.
    public function installFromMonorepo(string $packageKey, PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        if (! $this->requireRecentPassword('installFromMonorepo', ['packageKey' => $packageKey])) {
            return;
        }

        try {
            $ref = (string) config('agovena.packages.monorepo.default_ref', 'main');
            if ($ref === '' || $ref === '*') {
                $ref = 'main';
            }

            $installer->install(new PackageSource(
                kind: $this->packageKind(),
                sourceType: PackageSourceType::Monorepo,
                locator: '',
                constraint: $ref,
                composerName: $packageKey,
            ));

            session()->flash('status', __('admin.packages.flash.installed', ['package' => $packageKey]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? collect($e->errors())->flatten()->first() ?? $e->getMessage());
        }
    }

    public function installFromZip(PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        $this->validate([
            'packageZip' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ]);

        if (! $this->packageZip instanceof TemporaryUploadedFile) {
            session()->flash('error', __('admin.packages.zip_invalid'));

            return;
        }

        if (! $this->requireRecentPassword('installFromZip')) {
            return;
        }

        try {
            $installer->install(new PackageSource(
                kind: $this->packageKind(),
                sourceType: PackageSourceType::Zip,
                locator: $this->packageZip->getRealPath() ?: $this->packageZip->path(),
                constraint: '*',
            ));
            session()->flash('status', __('admin.packages.flash.zip_installed'));
            $this->reset('packageZip');
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? collect($e->errors())->flatten()->first() ?? $e->getMessage());
        }
    }

    public function installRemote(PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        $this->validate([
            'packageName' => ['required', 'string', 'max:128'],
            'versionConstraint' => ['required', 'string', 'max:64'],
            'repositoryUrl' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->requireRecentPassword('installRemote')) {
            return;
        }

        $repository = trim($this->repositoryUrl);
        $sourceType = $repository === '' ? PackageSourceType::Composer : PackageSourceType::Vcs;

        try {
            $installer->install(new PackageSource(
                kind: $this->packageKind(),
                sourceType: $sourceType,
                locator: $sourceType === PackageSourceType::Vcs ? $repository : $this->packageName,
                constraint: $this->versionConstraint !== '' ? $this->versionConstraint : '*',
                composerName: $this->packageName,
            ));
            session()->flash('status', __('admin.packages.flash.installed', ['package' => $this->packageName]));
            $this->reset('packageName', 'versionConstraint', 'repositoryUrl');
            $this->versionConstraint = '*';
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? collect($e->errors())->flatten()->first() ?? $e->getMessage());
        }
    }

    public function uninstallPackage(string $id, PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        try {
            $installer->uninstall($this->packageKind(), $id, purgeFiles: false);
            session()->flash('status', __('admin.packages.flash.uninstalled', ['package' => $id]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? $e->getMessage());
        }
    }

    public function purgePackage(string $id, PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        if (! $this->requireRecentPassword('purgePackage', ['id' => $id])) {
            return;
        }

        try {
            $installer->purge($this->packageKind(), $id);
            session()->flash('status', __('admin.packages.flash.purged', ['package' => $id]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? $e->getMessage());
        }
    }

    public function checkForUpdates(PackageUpdateChecker $checker): void
    {
        $this->authorize($this->packageManagePermission());

        try {
            $result = $checker->check($this->packageKind());
        } catch (Throwable $exception) {
            report($exception);
            session()->flash('error', __('admin.packages.updates.check_failed'));

            return;
        }

        if ($result->unreachable()) {
            session()->flash('error', __('admin.packages.updates.check_unreachable'));

            return;
        }

        $found = trans_choice('admin.packages.updates.check_found', count($result->updates), ['count' => count($result->updates)]);
        if ($result->partiallyFailed()) {
            session()->flash('error', __('admin.packages.updates.check_partial', [
                'found' => $found,
                'packages' => implode(', ', $result->failed),
            ]));

            return;
        }

        session()->flash('status', $result->updates === [] ? __('admin.packages.updates.check_current') : $found);
    }

    public function updatePackage(string $id, PackageInstaller $installer): void
    {
        $this->authorize($this->packageManagePermission());

        if (! $this->requireRecentPassword('updatePackage', ['id' => $id])) {
            return;
        }

        try {
            $package = $installer->update($this->packageKind(), $id);
            session()->flash('status', __('admin.packages.flash.updated_to', [
                'package' => $id,
                'version' => (string) $package->installed_version,
            ]));
        } catch (ValidationException $e) {
            session()->flash('error', $e->errors()['package'][0] ?? collect($e->errors())->flatten()->first() ?? $e->getMessage());
        } catch (Throwable $exception) {
            // The installer restores the previous copy before rethrowing; surface a safe message.
            report($exception);
            session()->flash('error', __('admin.packages.flash.update_failed', ['package' => $id]));
        }
    }

    /**
     * Known updates for the installed packages on this screen, plus when sources were last checked.
     *
     * @param  list<string>  $installedIds
     * @return array{updateVersions: array<string, string>, updateCount: int, lastUpdateCheck: string|null, lastUpdateCheckFailed: int}
     */
    protected function packageUpdateViewData(PackageUpdateChecker $checker, array $installedIds): array
    {
        $updates = array_intersect_key($checker->pendingUpdates($this->packageKind()), array_flip($installedIds));
        $last = $checker->lastCheck($this->packageKind());

        return [
            'updateVersions' => $updates,
            'updateCount' => count($updates),
            'lastUpdateCheck' => $last !== null ? $last['checked_at']->diffForHumans() : null,
            'lastUpdateCheckFailed' => $last['failed'] ?? 0,
        ];
    }
}
