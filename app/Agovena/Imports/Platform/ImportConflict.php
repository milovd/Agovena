<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use InvalidArgumentException;

/**
 * A record that cannot be imported because Agovena already has something with the same
 * identity: an e-mail address, a number or a code. The dry-run lists conflicts separately so
 * the merchant can resolve them (a number prefix, linking customers) before importing.
 */
final class ImportConflict extends InvalidArgumentException
{
    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }
}
