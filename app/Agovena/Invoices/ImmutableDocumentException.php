<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use LogicException;

/**
 * Raised when code tries to rewrite the commercial content of a numbered document.
 * Corrections go through credit notes or debit notes, never through an update.
 */
final class ImmutableDocumentException extends LogicException
{
    /**
     * @param  list<string>  $attributes
     */
    public static function attributes(string $document, string $number, array $attributes): self
    {
        return new self(sprintf(
            '%s %s is issued and cannot change: %s. Issue a credit note or debit note instead.',
            $document,
            $number,
            implode(', ', $attributes),
        ));
    }

    public static function statusTransition(string $number, string $from, string $to): self
    {
        return new self(sprintf('Invoice %s cannot move from %s to %s.', $number, $from, $to));
    }

    public static function lines(string $document): self
    {
        return new self(sprintf('Lines of an issued %s cannot be changed or removed.', $document));
    }
}
