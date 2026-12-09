<?php

declare(strict_types=1);

namespace Agovena\Extensions\ConnectionTargetFixture;

use App\Agovena\Extensions\Contracts\Extension;
use Illuminate\Support\ServiceProvider;

final class ConnectionTargetFixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConnectionTargetFixtureExtension::class);
    }

    public function extension(): Extension
    {
        return $this->app->make(ConnectionTargetFixtureExtension::class);
    }
}
