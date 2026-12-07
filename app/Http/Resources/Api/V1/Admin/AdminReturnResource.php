<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Physical\Models\ReturnRequest;
use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReturnRequest
 */
final class AdminReturnResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ReturnRequest $return */
        $return = $this->resource;
        $return->loadMissing('items');

        return [
            'id' => $return->id,
            'order_id' => $return->order_id,
            'customer_id' => $return->customer_id,
            'customer_email' => $return->customer_email,
            'status' => $return->status->value,
            'reason' => $return->reason,
            'staff_notes' => $return->staff_notes,
            'items' => $return->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
                'restocked_quantity' => $item->restocked_quantity,
            ])->values()->all(),
            'requested_at' => $return->requested_at?->toIso8601String(),
            'approved_at' => $return->approved_at?->toIso8601String(),
            'rejected_at' => $return->rejected_at?->toIso8601String(),
            'received_at' => $return->received_at?->toIso8601String(),
            'completed_at' => $return->completed_at?->toIso8601String(),
            'cancelled_at' => $return->cancelled_at?->toIso8601String(),
            'created_at' => $this->iso($return->getAttribute('created_at')),
        ];
    }
}
