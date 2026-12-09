<?php

declare(strict_types=1);

namespace Agovena\Extensions\LegacyConnectionFixture;

use App\Agovena\Extensions\Contracts\Extension;
use Illuminate\Support\ServiceProvider;

final class LegacyConnectionFixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LegacyConnectionFixtureExtension::class);
    }

    public function extension(): Extension
    {
        return $this->app->make(LegacyConnectionFixtureExtension::class);
    }
}
