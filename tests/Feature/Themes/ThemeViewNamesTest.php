<?php

declare(strict_types=1);

use App\Agovena\Theme\ThemeManager;
use Illuminate\Support\Facades\File;

/**
 * Theme::view() is typed view-string: every page Core renders through it must exist in the
 * Default Theme, which ThemeViews registers as the fallback behind the active Theme. This test
 * keeps that claim true for every literal name in app/.
 */
it('resolves every Theme view name Core renders from the Default Theme', function (): void {
    $names = [];

    foreach (File::allFiles(app_path()) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/->view\\('([a-z0-9._-]+)'\\)/", (string) file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $name) {
            $names[$name] = true;
        }
    }

    expect(count($names))->toBeGreaterThan(30);

    $theme = app(ThemeManager::class)->find('default');
    expect($theme)->not->toBeNull();

    $missing = [];
    foreach (array_keys($names) as $name) {
        $path = $theme->viewsPath.'/'.str_replace('.', '/', $name).'.blade.php';
        if (! is_file($path)) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([]);
});

it('returns null for an optional Theme view no Theme ships', function (): void {
    $theme = app(ThemeManager::class)->active();

    expect($theme->optionalView('qa-mnt1.does-not-exist'))->toBeNull()
        ->and($theme->optionalView('cart.index'))->toBe('theme::cart.index')
        ->and($theme->view('cart.index'))->toBe('theme::cart.index');
});
