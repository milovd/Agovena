<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Agovena\Packages\Integrity\PackageIntegrity;
use App\Agovena\Packages\Integrity\PackageIntegrityState;
use App\Agovena\Packages\MonorepoDefaultRef;
use App\Agovena\Packages\MonorepoRemoteCatalog;
use App\Agovena\Packages\PackageCatalog;
use App\Agovena\Packages\PackageInstaller;
use App\Agovena\Packages\PackageSource;
use App\Agovena\Packages\PackageUpdateChecker;
use App\Enums\PackageKind;
use App\Enums\PackageSourceType;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\AgovenaPackage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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

    /** Set when the uploaded ZIP uses the id of an official package; the merchant must accept that first. */
    #[Locked]
    public string $zipOfficialConflict = '';

    public bool $acceptOfficialZip = false;

    /**
     * The packages a move to the configured package ref would update, shown before anything changes.
     *
     * @var list<array{id: string, version: string, ref: string, target: string|null, modified: bool}>
     */
    #[Locked]
    public array $refMovePreview = [];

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

    public function updatedPackageZip(): void
    {
        $this->zipOfficialConflict = '';
        $this->acceptOfficialZip = false;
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

        // A second try after the official-id warning must carry the merchant's acknowledgement.
        if ($this->zipOfficialConflict !== '' && ! $this->acceptOfficialZip) {
            throw ValidationException::withMessages([
                'acceptOfficialZip' => __('admin.packages.integrity.zip_official_required'),
            ]);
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
            ), allowOfficialId: $this->zipOfficialConflict !== '' && $this->acceptOfficialZip);
            session()->flash('status', __('admin.packages.flash.zip_installed'));
            $this->reset('packageZip', 'zipOfficialConflict', 'acceptOfficialZip');
        } catch (ValidationException $e) {
            $conflict = $e->errors()['official_package'][0] ?? null;
            if (is_string($conflict)) {
                $this->zipOfficialConflict = $conflict;
                $this->acceptOfficialZip = false;

                return;
            }
            session()->flash('error', $e->errors()['package'][0] ?? collect($e->errors())->flatten()->first() ?? $e->getMessage());
        }
    }

    /**
     * Show which packages of this screen a move to the configured package ref would update, and
     * to which version, before anything changes.
     */
    public function previewRefMove(MonorepoDefaultRef $defaultRef, MonorepoRemoteCatalog $remote, PackageIntegrity $integrity): void
    {
        $this->authorize($this->packageManagePermission());

        $target = $defaultRef->current();
        $rows = [];
        foreach ($this->packagesOnOtherRef($target) as $package) {
            try {
                $version = $remote->remoteVersion((string) $package->composer_name, $package->kind, $target);
            } catch (Throwable $exception) {
                report($exception);
                $version = null;
            }

            $rows[] = [
                'id' => $package->agovena_id,
                'version' => (string) $package->installed_version,
                'ref' => (string) $package->version_constraint,
                'target' => $version,
                'modified' => $integrity->inspect($package)->state === PackageIntegrityState::Modified,
            ];
        }

        if ($rows === []) {
            session()->flash('status', __('admin.packages.ref.nothing', ['ref' => $target]));
        }
        $this->refMovePreview = $rows;
    }

    public function cancelRefMove(): void
    {
        $this->refMovePreview = [];
    }

    /**
     * Move every package of this screen that is on another ref to the configured package ref. Each
     * package is its own atomic update with rollback; packages whose files changed after install are
     * skipped, never overwritten.
     */
    public function moveToPinnedRef(PackageInstaller $installer, MonorepoDefaultRef $defaultRef, PackageIntegrity $integrity): void
    {
        $this->authorize($this->packageManagePermission());

        if (! $this->requireRecentPassword('moveToPinnedRef')) {
            return;
        }

        $target = $defaultRef->current();
        $moved = [];
        $failed = [];
        $reason = '';
        foreach ($this->packagesOnOtherRef($target) as $package) {
            if ($integrity->inspect($package)->state === PackageIntegrityState::Modified) {
                $failed[] = $package->agovena_id;
                $reason = __('admin.packages.ref.preview_modified');

                continue;
            }

            try {
                $updated = $installer->update($package->kind, $package->agovena_id, $target);
                $moved[] = $package->agovena_id.' '.$updated->installed_version;
            } catch (Throwable $exception) {
                if (! $exception instanceof ValidationException) {
                    report($exception);
                }
                $failed[] = $package->agovena_id;
                $reason = $exception instanceof ValidationException
                    ? (string) (collect($exception->errors())->flatten()->first() ?? '')
                    : __('admin.packages.flash.update_failed', ['package' => $package->agovena_id]);
            }
        }

        $this->refMovePreview = [];
        if ($moved !== []) {
            session()->flash('status', __('admin.packages.ref.moved', ['ref' => $target, 'packages' => implode(', ', $moved)]));
        }
        if ($failed !== []) {
            session()->flash('error', __('admin.packages.ref.move_failed', ['packages' => implode(', ', $failed), 'reason' => $reason]));
        }
        if ($moved === [] && $failed === []) {
            session()->flash('status', __('admin.packages.ref.nothing', ['ref' => $target]));
        }
    }

    /**
     * @return Collection<int, AgovenaPackage>
     */
    private function packagesOnOtherRef(string $target): Collection
    {
        return AgovenaPackage::query()
            ->where('kind', $this->packageKind())
            ->where('source_type', PackageSourceType::Monorepo)
            ->where('is_bundled', false)
            ->where('version_constraint', '!=', $target)
            ->orderBy('agovena_id')
            ->get();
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
     * The package ref new installs use, whether it is a branch, and the packages of this screen on
     * another ref.
     *
     * @return array{packageRef: string, packageRefIsBranch: bool, packageRefTag: string, packagesOnOtherRef: list<string>}
     */
    protected function packageRefViewData(PackageCatalog $catalog): array
    {
        $defaultRef = app(MonorepoDefaultRef::class);
        $target = $defaultRef->current();
        // The records the catalog already read for this screen: no extra query per render.
        $onOtherRef = array_filter(
            $catalog->packageRecords($this->packageKind()),
            fn (AgovenaPackage $package): bool => $this->isOnOtherRef($package, $target),
        );
        ksort($onOtherRef);

        return [
            'packageRef' => $target,
            'packageRefIsBranch' => $defaultRef->currentIsMoving(),
            'packageRefTag' => 'v'.(string) config('agovena.version'),
            'packagesOnOtherRef' => array_map('strval', array_keys($onOtherRef)),
        ];
    }

    private function isOnOtherRef(AgovenaPackage $package, string $target): bool
    {
        return $package->source_type === PackageSourceType::Monorepo
            && ! $package->is_bundled
            && $package->version_constraint !== $target;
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
