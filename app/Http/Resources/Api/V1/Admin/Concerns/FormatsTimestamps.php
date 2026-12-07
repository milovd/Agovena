<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin\Concerns;

use Carbon\CarbonInterface;

/**
 * For models without typed timestamp properties: ISO 8601 or null.
 */
trait FormatsTimestamps
{
    protected function iso(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }
}
