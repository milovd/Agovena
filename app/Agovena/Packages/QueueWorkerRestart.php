<?php

declare(strict_types=1);

namespace App\Agovena\Packages;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Long-running queue workers boot the enabled packages once, when they start. After a package
 * is enabled, disabled, removed or updated they would keep running the old set: a new importer
 * or Module listener is then "not installed" inside the worker. This sends the same signal as
 * `php artisan queue:restart`, so each worker finishes its current job and exits, and the
 * process manager (systemd, Supervisor) starts it again with the new package set.
 */
final class QueueWorkerRestart
{
    public const CACHE_KEY = 'illuminate:queue:restart';

    public function __construct(private readonly Repository $cache) {}

    public function afterPackageChange(): void
    {
        try {
            $this->cache->forever(self::CACHE_KEY, Carbon::now()->getTimestamp());
        } catch (Throwable $exception) {
            // The package change itself succeeded; a cache outage must not undo or hide it.
            report($exception);
        }
    }
}
