<?php

declare(strict_types=1);

use App\Agovena\Packages\ZipPackageExtractor;
use Illuminate\Validation\ValidationException;

/**
 * Builds a ZIP whose single entry holds $realBytes zero bytes while the headers claim
 * $declaredBytes, the classic way to slip past a size cap that trusts the central directory.
 */
function sizeLyingZip(int $realBytes, int $declaredBytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'zipbomb');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('extension.json', str_repeat("\0", $realBytes));
    $zip->close();

    $bytes = (string) file_get_contents($path);
    $declared = pack('V', $declaredBytes);
    $local = strpos($bytes, "PK\x03\x04");
    $central = strpos($bytes, "PK\x01\x02");
    $bytes = substr_replace($bytes, $declared, $local + 22, 4);
    $bytes = substr_replace($bytes, $declared, $central + 24, 4);
    file_put_contents($path, $bytes);

    return $path;
}

function treeBytes(string $dir): int
{
    if (! is_dir($dir)) {
        return 0;
    }
    $size = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $size += $file->getSize();
    }

    return $size;
}

test('an entry that holds more bytes than its header declares is not extracted past the size cap', function () {
    config(['agovena.packages.zip_max_uncompressed_bytes' => 1024 * 1024]);
    $zip = sizeLyingZip(4 * 1024 * 1024, 100);
    $target = storage_path('framework/testing/zipbomb-'.bin2hex(random_bytes(4)));

    try {
        expect(fn () => app(ZipPackageExtractor::class)->extractArchiveTo($zip, $target))
            ->toThrow(ValidationException::class);
        expect(treeBytes($target))->toBeLessThanOrEqual(1024 * 1024);
    } finally {
        @unlink($zip);
        if (is_dir($target)) {
            File::deleteDirectory($target);
        }
    }
});

test('a well-formed archive still extracts files and folders', function () {
    $path = tempnam(sys_get_temp_dir(), 'zipok');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addEmptyDir('acme');
    $zip->addFromString('acme/extension.json', '{"id":"acme"}');
    $zip->addFromString('acme/src/Provider.php', '<?php // provider');
    $zip->close();
    $target = storage_path('framework/testing/zipok-'.bin2hex(random_bytes(4)));

    try {
        app(ZipPackageExtractor::class)->extractArchiveTo($path, $target);

        expect(file_get_contents($target.'/acme/extension.json'))->toBe('{"id":"acme"}')
            ->and(file_get_contents($target.'/acme/src/Provider.php'))->toBe('<?php // provider');
    } finally {
        @unlink($path);
        File::deleteDirectory($target);
    }
});
