<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Invoices\InvoiceImmutability;
use App\Enums\InvoiceItemKind;
use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Issued invoices snapshot commercial data. Later profile/product/tax changes must not rewrite this row.
 *
 * @property int $id
 * @property string $number
 * @property InvoiceStatus $status
 * @property int|null $order_id
 * @property int $payment_fee_amount
 * @property array<string, int|string|bool>|null $payment_fee_snapshot
 * @property int|null $customer_id
 * @property string|null $merchant_vat_number
 * @property string|null $merchant_company_number
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $issued_at
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read Order|null $order
 * @property-read Collection<int, DebitNote> $debitNotes
 */
#[Fillable([
    'number',
    'status',
    'order_id',
    'customer_id',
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
    'due_at',
    'subtotal_amount',
    'discount_amount',
    'credit_amount',
    'tax_amount',
    'payment_fee_amount',
    'payment_fee_snapshot',
    'tax_rate_name',
    'tax_rate_bps',
    'total_amount',
    'currency',
    'custom_properties_snapshot',
    'paid_at',
])]
class Invoice extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new RuntimeException('Numbered invoices cannot be deleted.');
        });

        static::updating(static function (Invoice $invoice): void {
            InvoiceImmutability::assertUpdatable($invoice);
        });
    }

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issued_at' => 'date',
            'due_at' => 'date',
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'credit_amount' => 'integer',
            'tax_amount' => 'integer',
            'payment_fee_amount' => 'integer',
            'payment_fee_snapshot' => 'array',
            'tax_rate_bps' => 'integer',
            'total_amount' => 'integer',
            'custom_properties_snapshot' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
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

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /** @return HasMany<DebitNote, $this> */
    public function debitNotes(): HasMany
    {
        return $this->hasMany(DebitNote::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function creditedAmount(): int
    {
        return (int) $this->creditNotes()->sum('total_amount');
    }

    public function remainingCreditable(): int
    {
        return max(0, (int) $this->total_amount - $this->creditedAmount());
    }

    public function creditedQuantityFor(InvoiceItem $item): int
    {
        return (int) CreditNoteItem::query()->where('invoice_item_id', $item->id)->sum('quantity');
    }

    public function remainingQuantityFor(InvoiceItem $item): int
    {
        return max(0, (int) $item->quantity - $this->creditedQuantityFor($item));
    }

    public function canVoid(): bool
    {
        return $this->status === InvoiceStatus::Issued
            && $this->paid_at === null
            && $this->creditNotes()->doesntExist();
    }

    public function canChangeOrderAssociation(): bool
    {
        return $this->status === InvoiceStatus::Issued
            && $this->paid_at === null
            && $this->creditNotes()->doesntExist()
            && $this->refunds()->doesntExist();
    }

    public function canIssueCreditNote(): bool
    {
        return $this->status === InvoiceStatus::Paid && $this->remainingCreditable() > 0;
    }

    /**
     * Debit notes add a charge to a settled invoice. Unpaid invoices are corrected by voiding and
     * reissuing them instead, so they never carry a debit note.
     */
    public function canIssueDebitNote(): bool
    {
        return $this->status === InvoiceStatus::Paid;
    }

    /**
     * Whether the invoice lines were priced without tax and tax was added on top. Documents do not
     * store the price mode, so it is read from the stored amounts. Expects the items to be loaded.
     */
    public function taxIsAddedOnTop(): bool
    {
        if ($this->items->contains(fn (InvoiceItem $item): bool => $item->kind === InvoiceItemKind::Tax)) {
            return true;
        }

        $shipping = (int) $this->items
            ->filter(fn (InvoiceItem $item): bool => $item->kind === InvoiceItemKind::Shipping)
            ->sum(fn (InvoiceItem $item): int => (int) $item->line_total_amount);

        return (int) $this->total_amount
            > ((int) $this->subtotal_amount - (int) $this->discount_amount - (int) $this->credit_amount + $shipping);
    }

    /** @return Collection<int, InvoiceItem> */
    public function creditableItems(): Collection
    {
        return $this->items
            ->filter(fn (InvoiceItem $item): bool => in_array($item->kind, [
                InvoiceItemKind::Product,
                InvoiceItemKind::Shipping,
            ], true))
            ->values();
    }
}
