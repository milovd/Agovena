<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use Closure;
use Illuminate\Support\Facades\File;

/**
 * Exclusive file locks that serialize package operations and their journals.
 *
 * @internal Used by PackageInstaller only.
 */
final class PackageOperationLock
{
    public function __construct(
        private readonly ManagedPackageFilesystem $filesystem,
    ) {}

    public function withPackageLock(string $key, Closure $callback): mixed
    {
        $packagesRoot = storage_path('app/packages');
        $lockRoot = $packagesRoot.DIRECTORY_SEPARATOR.'.locks';
        File::ensureDirectoryExists($packagesRoot);
        if (is_link($packagesRoot)) {
            throw new \RuntimeException('Package root may not use symbolic links.');
        }
        File::ensureDirectoryExists($lockRoot);
        if (is_link($lockRoot)) {
            throw new \RuntimeException('Package lock root may not use symbolic links.');
        }

        $lockPath = $lockRoot.DIRECTORY_SEPARATOR.hash('sha256', $key).'.lock';
        $this->filesystem->assertManagedPath($lockPath, $packagesRoot);
        $handle = @fopen($lockPath, 'c+');
        if ($handle === false || ! @flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new \RuntimeException('Unable to lock the package operation.');
        }

        try {
            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }
}
