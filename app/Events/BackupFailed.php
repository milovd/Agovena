<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A database backup failed in agovena:backup (scheduled or from the command line).
 */
final class BackupFailed
{
    use Dispatchable;

    public function __construct(public string $errorCode) {}
}
