<?php

declare(strict_types=1);

use App\Agovena\Packages\PackageArtwork;
use App\Agovena\Theme\ThemeManager;
use App\Agovena\Theme\ThemeSettingsSchema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class);

test('make-theme copies the default theme into a temp root and rewrites its paths', function (): void {
    $root = storage_path('framework/testing/themes-'.Str::lower(Str::random(6)));
    $id = 'probe-copy';
    File::ensureDirectoryExists($root);

    try {
        $this->artisan('agovena:make-theme', ['id' => $id, '--path' => $root])
            ->assertSuccessful();

        $theme = $root.'/'.$id;
        $defaultFiles = collect(File::allFiles(base_path('themes/default')))
            ->map(fn ($file): string => $file->getRelativePathname())
            ->sort()
            ->values();
        $copiedFiles = collect(File::allFiles($theme))
            ->map(fn ($file): string => $file->getRelativePathname())
            ->sort()
            ->values();

        expect($copiedFiles->all())->toBe($defaultFiles->all());

        $manifest = json_decode((string) File::get($theme.'/theme.json'), true);
        expect($manifest['id'])->toBe($id)
            ->and($manifest['name'])->toBe('Probe Copy')
            ->and($manifest['version'])->toBe('0.1.0')
            ->and($manifest['css'])->toBe("themes/{$id}/resources/css/theme.css")
            ->and($manifest['admin_css'])->toBe("themes/{$id}/resources/css/admin.css")
            ->and($manifest['preview'])->toBe('preview.png')
            ->and($manifest['capabilities'])->toContain('storefront', 'admin');

        $textFiles = collect(File::allFiles($theme))
            ->filter(fn ($file): bool => in_array($file->getExtension(), ['php', 'css', 'js', 'json', 'md'], true));
        foreach ($textFiles as $file) {
            expect((string) File::get($file->getPathname()))->not->toContain('themes/default/', $file->getRelativePathname());
        }
        expect((string) File::get($theme.'/views/layouts/storefront.blade.php'))->toContain("themes/{$id}/resources/css/theme.css")
            ->and(File::exists($theme.'/resources/css/theme.css'))->toBeTrue()
            ->and(File::exists($theme.'/resources/css/admin.css'))->toBeTrue()
            ->and(File::exists($theme.'/settings.schema.php'))->toBeTrue()
            ->and(require $theme.'/settings.schema.php')->toBeInstanceOf(ThemeSettingsSchema::class);

        $this->artisan('agovena:make-theme', ['id' => $id, '--path' => $root])->assertFailed();
        $this->artisan('agovena:make-theme', ['id' => $id, '--path' => $root, '--force' => true])->assertSuccessful();
    } finally {
        File::deleteDirectory($root);
    }
});

test('make-theme refuses the reserved default id', function (): void {
    $this->artisan('agovena:make-theme', ['id' => 'default'])->assertFailed();

    expect(json_decode((string) File::get(base_path('themes/default/theme.json')), true)['name'])->toBe('Default');
});

test('a copied theme is discovered, previews, renders the storefront, and is listed in Admin', function (): void {
    $id = 'probe-'.Str::lower(Str::random(5));
    $theme = base_path('themes'.DIRECTORY_SEPARATOR.$id);

    try {
        $this->artisan('agovena:make-theme', ['id' => $id])->assertSuccessful();

        // ThemeManager scanned themes/ at boot; a fresh instance sees the new directory.
        $this->app->forgetInstance(ThemeManager::class);
        $themes = app(ThemeManager::class);
        $found = $themes->find($id);
        expect($found)->not->toBeNull()
            ->and($found->cssEntry)->toBe("themes/{$id}/resources/css/theme.css")
            ->and($found->adminCssEntry)->toBe("themes/{$id}/resources/css/admin.css")
            ->and(realpath($found->viewsPath))->toBe(realpath($theme.DIRECTORY_SEPARATOR.'views'));

        $preview = app(PackageArtwork::class)->resolve($found->basePath, $found->previewReference, themePreview: true);
        expect($preview)->not->toBeNull();
        $image = getimagesize($preview);
        expect($image[2])->toBe(IMAGETYPE_PNG)
            ->and($image[0])->toBeGreaterThanOrEqual(640)
            ->and($image[1])->toBeGreaterThanOrEqual(360);

        $staff = $this->createStaff(permissions: ['admin.access', 'theme.view']);
        $previewUrl = route('admin.appearance.themes.preview', ['id' => $id]);
        $this->actingAs($staff)->get($previewUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($staff)->get(route('admin.appearance.themes'))
            ->assertOk()
            ->assertSee('Probe '.Str::headline(substr($id, 6)))
            ->assertSee('src="'.$previewUrl.'"', false);

        $themes->activate($id);
        expect(app(ThemeManager::class)->active()->id)->toBe($id);

        // The service provider maps theme:: at boot; mirror that for the now-active copy
        // and render the storefront through the copied views.
        View::replaceNamespace('theme', $found->viewsPath);
        expect(realpath(View::getFinder()->find('theme::layouts.storefront')))
            ->toBe(realpath($theme.'/views/layouts/storefront.blade.php'));
        $this->get('/')->assertOk()->assertSee('data-theme="light"', false);
    } finally {
        app(ThemeManager::class)->activate('default');
        File::deleteDirectory($theme);
    }
});
