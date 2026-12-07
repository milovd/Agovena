<?php

declare(strict_types=1);

use App\Agovena\Theme\ViteTags;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;

/**
 * Renders real Vite tags from a throwaway manifest. A stylesheet that is also announced with
 * rel="preload" shows a "preloaded but not used" console warning after a Livewire navigate,
 * because the already applied stylesheet never consumes the late preload.
 */
function renderedViteTags(callable $configure): string
{
    $directory = 'build-preload-test-'.bin2hex(random_bytes(4));
    $path = public_path($directory);
    File::ensureDirectoryExists($path);
    File::put($path.'/manifest.json', json_encode([
        'resources/js/storefront.js' => [
            'file' => 'assets/storefront-abc123.js',
            'src' => 'resources/js/storefront.js',
            'isEntry' => true,
            'imports' => ['_shared-def456.js'],
            'css' => ['assets/storefront-abc123.css'],
        ],
        '_shared-def456.js' => ['file' => 'assets/shared-def456.js'],
    ], JSON_THROW_ON_ERROR));

    try {
        $vite = new Vite;
        $vite->useBuildDirectory($directory);
        $configure($vite);

        return (string) $vite(['resources/js/storefront.js']);
    } finally {
        File::deleteDirectory($path);
    }
}

test('stock Vite announces the stylesheet twice, as a preload and as a stylesheet', function (): void {
    $html = renderedViteTags(static fn (Vite $vite) => null);

    expect($html)->toContain('rel="preload" as="style"')
        ->and($html)->toContain('rel="stylesheet"');
});

test('the stylesheet is linked once and without a preload tag', function (): void {
    $html = renderedViteTags(static fn (Vite $vite) => ViteTags::withoutStylePreload($vite));

    expect($html)->not->toContain('as="style"')
        ->and(substr_count($html, 'storefront-abc123.css'))->toBe(1)
        ->and($html)->toContain('rel="stylesheet"');
});

test('script chunks keep their modulepreload hints', function (): void {
    $html = renderedViteTags(static fn (Vite $vite) => ViteTags::withoutStylePreload($vite));

    expect($html)->toContain('rel="modulepreload"')
        ->and($html)->toContain('shared-def456.js')
        ->and($html)->toContain('<script type="module"');
});
