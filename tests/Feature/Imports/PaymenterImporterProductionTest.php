<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use Illuminate\Validation\ValidationException;

// From Paymenter importer 1.0.1 the manifest is production ready: a store with APP_ENV=production can
// enable it, which the migration guide relies on. It was tested against a real Paymenter 1.6.1.
it('lets a production store enable the Paymenter importer', function (): void {
    skipWhenExtensionOlderThan('paymenter-importer', '1.0.1', 'the production ready Paymenter importer');
    $extensions = app(ExtensionManager::class);
    expect($extensions->manifest('paymenter-importer')?->productionReady)->toBeTrue();

    $previous = app()->environment();
    app()->instance('env', 'production');
    try {
        if (! $extensions->isInstalled('paymenter-importer')) {
            $extensions->install('paymenter-importer');
        }
        $extensions->enable('paymenter-importer');
    } finally {
        app()->instance('env', $previous);
    }

    expect($extensions->isEnabled('paymenter-importer'))->toBeTrue();
});

it('still refuses an Extension that is not production ready on a production store', function (): void {
    $extensions = app(ExtensionManager::class);
    if ($extensions->manifest('whmcs-importer') === null) {
        $this->markTestSkipped('optional-packages without the WHMCS importer');
    }
    expect($extensions->manifest('whmcs-importer')?->productionReady)->toBeFalse();

    $previous = app()->environment();
    app()->instance('env', 'production');
    try {
        if (! $extensions->isInstalled('whmcs-importer')) {
            app()->instance('env', 'testing');
            $extensions->install('whmcs-importer');
            app()->instance('env', 'production');
        }
        expect(fn () => $extensions->enable('whmcs-importer'))->toThrow(ValidationException::class);
    } finally {
        app()->instance('env', $previous);
    }
});
