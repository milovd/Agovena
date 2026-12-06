<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Orders\OrderListStatus;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
final class AdminOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $base = (new OrderResource($order))->toArray($request);
        $payment = $order->payment;

        return array_merge($base, [
            'list_status' => OrderListStatus::for($order)->value,
            'shipping_amount' => $order->shipping_amount,
            'discount_amount' => $order->discount_amount,
            'payment' => $payment === null || ! is_array($base['payment']) ? null : array_merge($base['payment'], [
                'method' => $payment->method,
                'reference' => $payment->reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ]),
            'items' => $order->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'label' => $item->label,
                'quantity' => $item->quantity,
                'unit_amount' => $item->unit_amount,
                'line_total_amount' => $item->line_total_amount,
            ])->values()->all(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ]);
    }
}
