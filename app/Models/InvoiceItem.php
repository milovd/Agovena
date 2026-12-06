<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Invoices\ImmutableDocumentException;
use App\Enums\InvoiceItemKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $invoice_id
 * @property InvoiceItemKind $kind
 * @property string $label
 * @property int $quantity
 * @property int $unit_amount
 * @property int $line_total_amount
 * @property string $currency
 */
#[Fillable([
    'invoice_id',
    'kind',
    'label',
    'quantity',
    'unit_amount',
    'line_total_amount',
    'currency',
    'options_snapshot',
])]
class InvoiceItem extends Model
{
    /**
     * Lines are written once when the invoice is issued. Removing a whole unpaid invoice goes
     * through DeleteInvoice, which deletes lines with a query and keeps its own checks.
     */
    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw ImmutableDocumentException::lines('invoice');
        });

        static::deleting(static function (): never {
            throw ImmutableDocumentException::lines('invoice');
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => InvoiceItemKind::class,
            'quantity' => 'integer',
            'unit_amount' => 'integer',
            'line_total_amount' => 'integer',
            'options_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
