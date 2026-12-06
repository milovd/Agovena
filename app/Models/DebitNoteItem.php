<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Invoices\ImmutableDocumentException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $debit_note_id
 * @property string $label
 * @property int $quantity
 * @property int $unit_amount
 * @property int $line_total_amount
 * @property string $currency
 */
#[Fillable([
    'debit_note_id',
    'label',
    'quantity',
    'unit_amount',
    'line_total_amount',
    'currency',
])]
class DebitNoteItem extends Model
{
    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw ImmutableDocumentException::lines('debit note');
        });

        static::deleting(static function (): never {
            throw ImmutableDocumentException::lines('debit note');
        });
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_amount' => 'integer',
            'line_total_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<DebitNote, $this> */
    public function debitNote(): BelongsTo
    {
        return $this->belongsTo(DebitNote::class);
    }
}
