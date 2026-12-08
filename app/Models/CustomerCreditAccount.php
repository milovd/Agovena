<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $currency
 * @property int $balance_amount
 * @property int $reserved_amount
 */
#[Fillable(['customer_id', 'currency', 'balance_amount', 'reserved_amount'])]
class CustomerCreditAccount extends Model
{
    protected function casts(): array
    {
        return [
            'balance_amount' => 'integer',
            'reserved_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
