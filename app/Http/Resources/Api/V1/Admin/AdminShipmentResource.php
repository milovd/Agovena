<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Physical\Models\Shipment;
use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shipment
 */
final class AdminShipmentResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Shipment $shipment */
        $shipment = $this->resource;
        $shipment->loadMissing('items');

        return [
            'id' => $shipment->id,
            'order_id' => $shipment->order_id,
            'status' => $shipment->status->value,
            'shipping_method_id' => $shipment->shipping_method_id,
            'shipping_method_label' => $shipment->shipping_method_label,
            'shipping_amount' => $shipment->shipping_amount,
            'currency' => $shipment->currency,
            'carrier_name' => $shipment->carrier_name,
            'carrier_id' => $shipment->carrier_id,
            'external_ref' => $shipment->external_ref,
            'tracking_number' => $shipment->tracking_number,
            'tracking_url' => $shipment->tracking_url,
            'has_label' => filled($shipment->label_path),
            'items' => $shipment->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
            ])->values()->all(),
            'shipped_at' => $shipment->shipped_at?->toIso8601String(),
            'delivered_at' => $shipment->delivered_at?->toIso8601String(),
            'created_at' => $this->iso($shipment->getAttribute('created_at')),
        ];
    }
}
