<?php

declare(strict_types=1);

namespace App\Agovena\Packages\Integrity;

/**
 * A deterministic sha256 over a package's file tree: every regular file with its path relative
 * to the package root (forward slashes), sorted by path in byte order, as the lines
 * "<sha256 of the content>  <path>\n" that sha256sum prints; the tree hash is the sha256 of those
 * lines. Modification times, permissions and empty directories do not count, so the same files
 * give the same hash on every server. Reproduce it in a shell from the package directory:
 *
 *     find . -type f | sed 's|^\./||' | LC_ALL=C sort | while IFS= read -r f; do sha256sum "$f"; done | sha256sum
 */
final class PackageTreeHash
{
    public function of(string $directory): string
    {
        return hash('sha256', $this->manifest($directory));
    }

    /**
     * The sha256sum lines the tree hash is computed over.
     */
    public function manifest(string $directory): string
    {
        $root = realpath($directory);
        if ($root === false || ! is_dir($root) || is_link($directory)) {
            throw new \RuntimeException('The package directory does not exist.');
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            if ($entry->isLink()) {
                throw new \RuntimeException('Package files may not be symbolic links.');
            }
            if (! $entry->isFile()) {
                continue;
            }

            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($root) + 1));
            $files[$relative] = $entry->getPathname();
        }
        ksort($files, SORT_STRING);

        $lines = '';
        foreach ($files as $relative => $path) {
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                throw new \RuntimeException('A package file could not be read.');
            }
            $lines .= $hash.'  '.$relative."\n";
        }

        return $lines;
    }
}
