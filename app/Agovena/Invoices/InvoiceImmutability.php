<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;

/**
 * Model-level guard so no code path can rewrite what an issued invoice charged.
 *
 * Contact and address snapshot fields, the due date and the order link stay editable through
 * their own services (UpdateInvoice, LinkInvoiceToOrder, UnlinkInvoiceFromOrder). Status may only
 * move forward from issued to paid or void.
 */
final class InvoiceImmutability
{
    /** @var list<string> */
    public const FROZEN_ATTRIBUTES = [
        'number',
        'customer_id',
        'currency',
        'issued_at',
        'subtotal_amount',
        'discount_amount',
        'credit_amount',
        'tax_amount',
        'payment_fee_amount',
        'payment_fee_snapshot',
        'tax_rate_name',
        'tax_rate_bps',
        'total_amount',
        'merchant_vat_number',
        'merchant_company_number',
        'custom_properties_snapshot',
    ];

    public static function assertUpdatable(Invoice $invoice): void
    {
        $changed = array_values(array_filter(
            self::FROZEN_ATTRIBUTES,
            static fn (string $attribute): bool => $invoice->isDirty($attribute),
        ));

        if ($changed !== []) {
            throw ImmutableDocumentException::attributes('Invoice', (string) $invoice->getOriginal('number'), $changed);
        }

        if ($invoice->isDirty('status')) {
            self::assertStatusTransition($invoice);
        }

        $originalPaidAt = $invoice->getOriginal('paid_at');
        if ($originalPaidAt !== null && $invoice->isDirty('paid_at')) {
            throw ImmutableDocumentException::attributes('Invoice', (string) $invoice->getOriginal('number'), ['paid_at']);
        }
    }

    private static function assertStatusTransition(Invoice $invoice): void
    {
        $from = $invoice->getOriginal('status');
        $from = $from instanceof InvoiceStatus ? $from : InvoiceStatus::tryFrom((string) $from);
        $to = $invoice->status;

        $allowed = $from === InvoiceStatus::Issued
            && in_array($to, [InvoiceStatus::Paid, InvoiceStatus::Void], true);

        if (! $allowed) {
            throw ImmutableDocumentException::statusTransition(
                (string) $invoice->getOriginal('number'),
                $from === null ? 'unknown' : $from->value,
                $to->value,
            );
        }
    }
}
