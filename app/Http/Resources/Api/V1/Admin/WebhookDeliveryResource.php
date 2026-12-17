<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One delivery of a webhook: its status and timing, without the payload or response body.
 *
 * @mixin WebhookDelivery
 */
final class WebhookDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var WebhookDelivery $delivery */
        $delivery = $this->resource;
        $payload = is_array($delivery->payload) ? $delivery->payload : [];

        return [
            'id' => $delivery->id,
            'delivery_id' => $delivery->delivery_id,
            'webhook_id' => $delivery->webhook_endpoint_id,
            'event' => $delivery->event_type,
            'event_version' => is_int($payload['version'] ?? null) ? $payload['version'] : 1,
            'status' => $delivery->status,
            'attempt_count' => (int) $delivery->attempt_count,
            'response_status' => $delivery->response_status !== null ? (int) $delivery->response_status : null,
            'failure_code' => $delivery->failure_code,
            'next_attempt_at' => $delivery->next_attempt_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
            'created_at' => $delivery->created_at?->toIso8601String(),
        ];
    }
}
