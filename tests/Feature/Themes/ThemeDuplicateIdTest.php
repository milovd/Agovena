<?php

declare(strict_types=1);

use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Theme\ThemeManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * A copy of a Theme folder carries the manifest id of the original until its theme.json is changed:
 * while agovena:make-theme copies themes/default, or when someone copies the folder by hand. Such a
 * copy must not take over the installed Theme with that id. Before this rule, a request that booted
 * during a copy rendered from the copy, and failed once the copy was removed.
 */

/**
 * @param  array<string, string>  $folders  folder name => manifest id
 */
function themesRootWithFolders(array $folders): string
{
    $root = storage_path('framework/testing/themes-dup-'.Str::lower(Str::random(8)));
    foreach ($folders as $folder => $id) {
        File::ensureDirectoryExists($root.'/'.$folder.'/views');
        File::put($root.'/'.$folder.'/theme.json', (string) json_encode([
            'id' => $id,
            'name' => 'Theme in '.$folder,
            'version' => '1.0.0',
            'css' => 'themes/'.$folder.'/resources/css/theme.css',
        ]));
    }

    return $root;
}

test('a folder that still carries the id of another Theme does not replace that Theme', function (): void {
    $root = themesRootWithFolders(['aa-copy' => 'default', 'default' => 'default', 'zz-copy' => 'default']);

    try {
        $themes = new ThemeManager(app(SettingsRepository::class), $root);

        expect(array_keys($themes->all()))->toBe(['default'])
            ->and(realpath($themes->find('default')->basePath))->toBe(realpath($root.'/default'))
            ->and(realpath($themes->active()->viewsPath))->toBe(realpath($root.'/default/views'));
    } finally {
        File::deleteDirectory($root);
    }
});

test('a Theme whose folder name differs from its id still loads when no folder is named after that id', function (): void {
    $root = themesRootWithFolders(['default' => 'default', 'aurora-main' => 'aurora']);

    try {
        $themes = new ThemeManager(app(SettingsRepository::class), $root);

        expect(array_keys($themes->all()))->toBe(['aurora', 'default'])
            ->and(realpath($themes->find('aurora')->basePath))->toBe(realpath($root.'/aurora-main'));
    } finally {
        File::deleteDirectory($root);
    }
});

test('of two folders that both differ from the shared id, the first by name keeps it', function (): void {
    $root = themesRootWithFolders(['default' => 'default', 'aurora-a' => 'aurora', 'aurora-b' => 'aurora']);

    try {
        $themes = new ThemeManager(app(SettingsRepository::class), $root);

        expect(realpath($themes->find('aurora')->basePath))->toBe(realpath($root.'/aurora-a'));
    } finally {
        File::deleteDirectory($root);
    }
});
