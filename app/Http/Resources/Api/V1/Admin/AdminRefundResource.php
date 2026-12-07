<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
final class AdminRefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Refund $refund */
        $refund = $this->resource;

        return [
            'id' => $refund->id,
            'order_id' => $refund->order_id,
            'payment_id' => $refund->payment_id,
            'invoice_id' => $refund->invoice_id,
            'credit_note_id' => $refund->credit_note_id,
            'amount' => $refund->amount,
            'currency' => $refund->currency,
            'status' => $refund->status->value,
            'reason' => $refund->reason,
            'provider_reference' => $refund->provider_reference,
            'completed_at' => $refund->completed_at?->toIso8601String(),
            'created_at' => $refund->created_at?->toIso8601String(),
        ];
    }
}
