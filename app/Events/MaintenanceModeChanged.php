<?php

declare(strict_types=1);

namespace App\Events;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Storefront maintenance mode was turned on or off. Updating the message while it is on does not count.
 */
final class MaintenanceModeChanged
{
    use Dispatchable;

    public function __construct(
        public bool $enabled,
        public ?CarbonInterface $endsAt = null,
    ) {}
}
