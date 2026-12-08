<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Installer;

use App\Enums\PackageKind;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Path guards and filesystem primitives for the managed package roots.
 *
 * @internal Used by PackageInstaller only.
 */
final class ManagedPackageFilesystem
{
    public function installRoot(PackageKind $kind): string
    {
        return $kind === PackageKind::Module
            ? storage_path('app/packages/modules')
            : storage_path('app/packages/extensions');
    }

    public function ensureInstallRoot(PackageKind $kind): string
    {
        $root = $this->installRoot($kind);
        File::ensureDirectoryExists($root);

        if (is_link($root)) {
            throw new \RuntimeException('Package install roots may not use symbolic links.');
        }
        if (! is_dir($root)) {
            throw new \RuntimeException('Package install root is unavailable.');
        }

        return $root;
    }

    public function assertExistingInstallPath(?string $installPath, string $canonicalDestination): void
    {
        if ($installPath === null || trim($installPath) === '') {
            return;
        }

        $root = dirname($canonicalDestination);
        $this->assertManagedPath($installPath, $root);
        if ($this->normalize($installPath) !== $this->normalize($canonicalDestination)) {
            throw new \RuntimeException('Existing package install path is not canonical.');
        }

        $resolved = realpath($installPath);
        if ($resolved !== false && $this->normalize($resolved) !== $this->normalize($canonicalDestination)) {
            throw new \RuntimeException('Existing package install path resolves to a different destination.');
        }
    }

    public function assertManagedPath(string $path, string $root): void
    {
        if (is_link($root) || is_link($path)) {
            throw new \RuntimeException('Package paths may not use symbolic links.');
        }

        $rootResolved = realpath($root);
        $rootNormalized = $this->normalize($rootResolved ?: $root);
        $pathNormalized = $this->normalize($path);
        if ($pathNormalized === $rootNormalized || ! str_starts_with($pathNormalized, $rootNormalized.DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Package path is outside the managed package root.');
        }

        $resolved = realpath($path);
        if ($resolved !== false) {
            $resolved = $this->normalize($resolved);
            if ($resolved === $rootNormalized || ! str_starts_with($resolved, $rootNormalized.DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Package path resolves outside the managed package root.');
            }

            return;
        }

        $parent = realpath(dirname($path));
        if ($parent === false) {
            throw new \RuntimeException('Package path parent is unavailable.');
        }
        $parent = $this->normalize($parent);
        if ($parent !== $rootNormalized && ! str_starts_with($parent, $rootNormalized.DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Package path parent resolves outside the managed package root.');
        }
    }

    public function assertNoSymlinks(string $path): void
    {
        if (is_link($path)) {
            throw new \RuntimeException('Package trees may not contain symbolic links.');
        }
        if (! is_dir($path)) {
            return;
        }

        foreach (new \DirectoryIterator($path) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            if ($entry->isLink()) {
                throw new \RuntimeException('Package trees may not contain symbolic links.');
            }
            if ($entry->isDir()) {
                $this->assertNoSymlinks($entry->getPathname());
            }
        }
    }

    /** @phpstan-impure */
    public function pathExists(string $path): bool
    {
        clearstatcache(true, $path);

        return File::exists($path);
    }

    /** @phpstan-impure */
    public function renamePath(string $source, string $destination): bool
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            clearstatcache(true, $source);
            clearstatcache(true, $destination);
            if (@rename($source, $destination)) {
                return true;
            }
            usleep(100_000);
        }

        return false;
    }

    /** @phpstan-impure */
    public function deletePath(string $path): bool
    {
        if (is_link($path)) {
            return @unlink($path) || ! is_link($path);
        }
        if (! file_exists($path)) {
            return true;
        }

        if (is_dir($path)) {
            try {
                foreach (new \DirectoryIterator($path) as $entry) {
                    if ($entry->isDot()) {
                        continue;
                    }
                    if (! $this->deletePath($entry->getPathname())) {
                        return false;
                    }
                }
            } catch (Throwable) {
                return false;
            }

            $removed = @rmdir($path);
            clearstatcache(true, $path);

            return $removed || ! file_exists($path);
        }

        $removed = @unlink($path);
        clearstatcache(true, $path);

        return $removed || ! file_exists($path);
    }

    public function deletePathWithRetry(string $path): bool
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            if ($this->deletePath($path)) {
                return true;
            }
            usleep(100_000);
        }

        return false;
    }

    /**
     * Copy a package while removing files that no longer exist in the source.
     *
     * @phpstan-impure
     */
    public function copyDirectoryExactly(string $source, string $destination): bool
    {
        if (! is_dir($source)) {
            return false;
        }

        $sourceFiles = [];
        foreach (File::allFiles($source) as $file) {
            $relative = $this->relativePath($source, $file->getPathname());
            $sourceFiles[$relative] = $file->getPathname();
        }

        if (File::exists($destination)) {
            foreach (File::allFiles($destination) as $file) {
                $relative = $this->relativePath($destination, $file->getPathname());
                if (! array_key_exists($relative, $sourceFiles) && ! $this->deletePath($file->getPathname())) {
                    return false;
                }
            }

            $directories = File::allDirectories($destination);
            usort($directories, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));
            foreach ($directories as $directory) {
                $relative = $this->relativePath($destination, $directory);
                $sourceDirectory = $source.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
                if (! is_dir($sourceDirectory) && ! $this->deletePath($directory)) {
                    return false;
                }
            }
        }

        if (! File::copyDirectory($source, $destination)) {
            return false;
        }

        foreach ($sourceFiles as $relative => $sourceFile) {
            $destinationFile = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! File::exists($destinationFile)
                || hash_file('sha256', $sourceFile) === false
                || hash_file('sha256', $destinationFile) !== hash_file('sha256', $sourceFile)
            ) {
                return false;
            }
        }

        foreach (File::allFiles($destination) as $file) {
            if (! array_key_exists($this->relativePath($destination, $file->getPathname()), $sourceFiles)) {
                return false;
            }
        }

        return true;
    }

    private function relativePath(string $root, string $path): string
    {
        $root = $this->normalize($root);
        $path = $this->normalize($path);

        return trim(str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root))), '/');
    }

    public function packageTreeFingerprint(string $path): ?string
    {
        if (is_link($path) || ! file_exists($path)) {
            return null;
        }
        if (! is_dir($path)) {
            $hash = hash_file('sha256', $path);

            return $hash === false ? null : 'file:'.$hash;
        }

        $this->assertNoSymlinks($path);
        $entries = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            $relative = $this->relativePath($path, $entry->getPathname());
            if ($entry->isDir()) {
                $entries[] = 'D|'.$relative;

                continue;
            }

            $hash = hash_file('sha256', $entry->getPathname());
            if ($hash === false) {
                throw new \RuntimeException('Unable to fingerprint the package files.');
            }
            $entries[] = 'F|'.$relative.'|'.$hash;
        }
        sort($entries);

        return 'directory:'.hash('sha256', implode("\n", $entries));
    }

    /** @param array<string, mixed>|list<mixed> $payload */
    public function writeAtomicJson(string $path, array $payload, string $allowedRoot): void
    {
        $this->assertManagedPath($path, $allowedRoot);
        $temporary = $path.'.tmp.'.bin2hex(random_bytes(12));
        $this->assertManagedPath($temporary, $allowedRoot);
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        $handle = @fopen($temporary, 'wb');
        if ($handle === false) {
            throw new \RuntimeException('JSON journal could not be opened.');
        }
        try {
            $offset = 0;
            $length = strlen($json);
            while ($offset < $length) {
                $written = fwrite($handle, substr($json, $offset));
                if ($written === false || $written === 0) {
                    throw new \RuntimeException('JSON journal could not be written.');
                }
                $offset += $written;
            }
            if (! fflush($handle)) {
                throw new \RuntimeException('JSON journal could not be flushed.');
            }
            if (function_exists('fsync') && ! fsync($handle)) {
                throw new \RuntimeException('JSON journal could not be synced.');
            }
        } finally {
            fclose($handle);
        }

        try {
            for ($attempt = 0; $attempt < 4; $attempt++) {
                if (@rename($temporary, $path)) {
                    return;
                }
                usleep(100_000);
            }
            throw new \RuntimeException('JSON journal could not be atomically replaced.');
        } finally {
            if (File::exists($temporary)) {
                $this->deletePath($temporary);
            }
        }
    }

    public function normalize(string $path): string
    {
        return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }
}
