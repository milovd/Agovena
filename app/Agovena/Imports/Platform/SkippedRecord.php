<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use RuntimeException;

/**
 * Thrown by a writer for a record Agovena deliberately does not import (a balance in another
 * currency, a service without the Provisioning Module). The record is counted as skipped with
 * the warning code, not as a failure.
 */
final class SkippedRecord extends RuntimeException
{
    public function __construct(public readonly string $warning)
    {
        parent::__construct($warning);
    }
}
