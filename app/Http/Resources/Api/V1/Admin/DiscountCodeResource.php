<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\DiscountCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DiscountCode
 */
final class DiscountCodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DiscountCode $discount */
        $discount = $this->resource;

        return [
            'id' => $discount->id,
            'code' => $discount->code,
            'type' => $discount->type,
            'value' => $discount->value,
            'currency' => $discount->currency,
            'starts_at' => $discount->starts_at?->toIso8601String(),
            'ends_at' => $discount->ends_at?->toIso8601String(),
            'max_uses' => $discount->max_uses,
            'max_uses_per_customer' => $discount->max_uses_per_customer,
            'min_subtotal_amount' => $discount->min_subtotal_amount,
            'is_active' => $discount->is_active,
            'redemptions_count' => (int) ($discount->redemptions_count ?? $discount->redemptions()->count()),
            'created_at' => $discount->created_at?->toIso8601String(),
            'updated_at' => $discount->updated_at?->toIso8601String(),
        ];
    }
}
