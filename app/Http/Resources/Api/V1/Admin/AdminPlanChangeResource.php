<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\ProductPlanChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductPlanChange
 */
final class AdminPlanChangeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ProductPlanChange $change */
        $change = $this->resource;

        return [
            'id' => $change->id,
            'from_product_id' => $change->from_product_id,
            'to_product_id' => $change->to_product_id,
            'change_type' => $change->change_type,
            'timing' => $change->timing,
            'is_active' => $change->is_active,
            'sort' => $change->sort,
        ];
    }
}
