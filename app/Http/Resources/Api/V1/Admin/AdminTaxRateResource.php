<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\TaxRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaxRate
 */
final class AdminTaxRateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TaxRate $rate */
        $rate = $this->resource;

        return [
            'id' => $rate->id,
            'name' => $rate->name,
            'rate_bps' => $rate->rate_bps,
            'country' => $rate->country,
            'region' => $rate->region,
            'is_active' => $rate->is_active,
            'is_disabled' => $rate->is_disabled,
            'applies_to_shipping' => $rate->applies_to_shipping,
            'created_at' => $rate->created_at?->toIso8601String(),
            'updated_at' => $rate->updated_at?->toIso8601String(),
        ];
    }
}
