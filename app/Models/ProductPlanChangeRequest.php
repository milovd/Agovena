<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_plan_change_id',
    'customer_id',
    'subscription_id',
    'from_product_id',
    'to_product_id',
    'order_id',
    'timing',
    'status',
    'active_request_key',
])]
class ProductPlanChangeRequest extends Model
{
    /**
     * @return BelongsTo<ProductPlanChange, $this>
     */
    public function planChange(): BelongsTo
    {
        return $this->belongsTo(ProductPlanChange::class, 'product_plan_change_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function toProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'to_product_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function fromProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'from_product_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
