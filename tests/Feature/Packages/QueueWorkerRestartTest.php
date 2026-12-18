<?php

declare(strict_types=1);

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Modules\ModuleManager;
use App\Agovena\Packages\QueueWorkerRestart;
use Illuminate\Support\Facades\Cache;

// A running `queue:work` boots the enabled packages once. Without this signal a worker that
// started before a package was enabled answered "the importer is not installed or not enabled".

it('tells running queue workers to restart when a Module is enabled or disabled', function (): void {
    $modules = app(ModuleManager::class);
    if (! $modules->isInstalled('events')) {
        $modules->install('events');
    }

    Cache::forget(QueueWorkerRestart::CACHE_KEY);
    $modules->enable('events');
    expect(Cache::get(QueueWorkerRestart::CACHE_KEY))->toBeInt();

    Cache::forget(QueueWorkerRestart::CACHE_KEY);
    $modules->disable('events');
    expect(Cache::get(QueueWorkerRestart::CACHE_KEY))->toBeInt();
});

it('tells running queue workers to restart when an Extension is enabled or disabled', function (): void {
    $extensions = app(ExtensionManager::class);
    $id = 'paymenter-importer';
    if ($extensions->manifest($id) === null) {
        $this->markTestSkipped('optional-packages without the Paymenter importer');
    }
    if (! $extensions->isInstalled($id)) {
        $extensions->install($id);
    }

    Cache::forget(QueueWorkerRestart::CACHE_KEY);
    $extensions->enable($id);
    expect(Cache::get(QueueWorkerRestart::CACHE_KEY))->toBeInt();

    Cache::forget(QueueWorkerRestart::CACHE_KEY);
    $extensions->disable($id);
    expect(Cache::get(QueueWorkerRestart::CACHE_KEY))->toBeInt();
});
