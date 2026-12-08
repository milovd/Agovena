<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Installation\ApplicationSchemaStatus;
use App\Agovena\Installation\EnsurePublicStorageLink;
use App\Agovena\Installation\InstallAgovena;
use App\Agovena\Installation\InstallationRequirements;
use App\Agovena\Installation\InstallationState;
use App\Agovena\Modules\ModuleManager;
use Illuminate\Contracts\Foundation\Application;

/**
 * Binds the installer and the schema status services.
 */
final class InstallationBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->singleton(InstallationState::class);
        $this->app->singleton(ApplicationSchemaStatus::class, function ($app): ApplicationSchemaStatus {
            return new ApplicationSchemaStatus(
                $app->make('migrator'),
                $app->make(ModuleManager::class),
                $app->make(ExtensionManager::class),
            );
        });
        $this->app->singleton(InstallationRequirements::class);
        $this->app->singleton(EnsurePublicStorageLink::class);
        $this->app->singleton(InstallAgovena::class);
    }
}
