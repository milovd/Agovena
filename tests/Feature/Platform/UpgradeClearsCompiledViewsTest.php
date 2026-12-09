<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * An update from a release archive keeps storage/ and copies the new sources with the archive
 * timestamps. Compiled views from the previous release are then newer than the new templates, so
 * Blade keeps serving the old markup. agovena:upgrade clears them so the new templates are used.
 */

beforeEach(function (): void {
    $this->compiledViews = storage_path('framework/testing/upgrade-compiled-views');
    File::ensureDirectoryExists($this->compiledViews);
    config(['view.compiled' => $this->compiledViews]);
});

afterEach(function (): void {
    File::deleteDirectory($this->compiledViews);
});

test('agovena:upgrade clears compiled views left by the previous release', function () {
    $stale = $this->compiledViews.'/'.sha1('theme::catalog.show').'.php';
    File::put($stale, '<?php /* compiled by the previous release */ ?>');
    touch($stale, time() + 3600);

    $this->artisan('agovena:upgrade', ['--without-package-updates' => true])
        ->expectsOutputToContain('Compiled views cleared')
        ->assertSuccessful();

    expect(File::exists($stale))->toBeFalse();
});

test('agovena:upgrade still succeeds when the compiled view path is missing', function () {
    File::deleteDirectory($this->compiledViews);

    $this->artisan('agovena:upgrade', ['--without-package-updates' => true])
        ->expectsOutputToContain('Application schema is current')
        ->assertSuccessful();
});
