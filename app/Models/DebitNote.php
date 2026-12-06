<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Invoices\ImmutableDocumentException;
use App\Enums\DebitNoteStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Additional charge against an issued invoice. The invoice itself is never rewritten.
 *
 * @property int $id
 * @property string $number
 * @property DebitNoteStatus $status
 * @property int $invoice_id
 * @property int|null $order_id
 * @property int|null $customer_id
 * @property int|null $created_by
 * @property string $customer_name
 * @property string $customer_email
 * @property string|null $billing_name
 * @property string|null $billing_company
 * @property string|null $billing_line1
 * @property string|null $billing_line2
 * @property string|null $billing_city
 * @property string|null $billing_region
 * @property string|null $billing_postal_code
 * @property string|null $billing_country
 * @property string|null $billing_phone
 * @property string|null $merchant_name
 * @property string|null $merchant_address
 * @property string|null $merchant_vat_number
 * @property string|null $merchant_company_number
 * @property Carbon $issued_at
 * @property string $reason
 * @property int $subtotal_amount
 * @property int $tax_amount
 * @property int $total_amount
 * @property string|null $tax_rate_name
 * @property int|null $tax_rate_bps
 * @property string $currency
 * @property array<int, array{key: string, label: string, value: string}>|null $custom_properties_snapshot
 * @property-read Collection<int, DebitNoteItem> $items
 * @property-read Invoice $invoice
 * @property-read Order|null $order
 * @property-read User|null $creator
 */
#[Fillable([
    'number',
    'status',
    'invoice_id',
    'order_id',
    'customer_id',
    'created_by',
    'customer_name',
    'customer_email',
    'billing_name',
    'billing_company',
    'billing_line1',
    'billing_line2',
    'billing_city',
    'billing_region',
    'billing_postal_code',
    'billing_country',
    'billing_phone',
    'merchant_name',
    'merchant_address',
    'merchant_vat_number',
    'merchant_company_number',
    'issued_at',
    'reason',
    'subtotal_amount',
    'tax_amount',
    'total_amount',
    'tax_rate_name',
    'tax_rate_bps',
    'currency',
    'custom_properties_snapshot',
])]
class DebitNote extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new RuntimeException('Numbered debit notes cannot be deleted.');
        });

        static::updating(static function (DebitNote $debitNote): never {
            throw ImmutableDocumentException::attributes(
                'Debit note',
                (string) $debitNote->getOriginal('number'),
                array_keys($debitNote->getDirty()),
            );
        });
    }

    protected function casts(): array
    {
        return [
            'status' => DebitNoteStatus::class,
            'issued_at' => 'date',
            'subtotal_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'tax_rate_bps' => 'integer',
            'custom_properties_snapshot' => 'array',
        ];
    }

    /** @return HasMany<DebitNoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DebitNoteItem::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
