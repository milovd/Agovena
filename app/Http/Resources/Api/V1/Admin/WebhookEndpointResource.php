<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookEndpoint
 */
final class WebhookEndpointResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var WebhookEndpoint $endpoint */
        $endpoint = $this->resource;
        $latest = $endpoint->relationLoaded('latestDelivery') ? $endpoint->latestDelivery : null;

        return [
            'id' => $endpoint->id,
            'name' => $endpoint->name,
            'destination' => $endpoint->destination ?? 'http',
            // The full URL is a credential (a Discord webhook URL lets anyone post) and is stored
            // encrypted; clients see scheme, host and the last four characters only.
            'url_masked' => $endpoint->maskedUrl(),
            'events' => $endpoint->events ?? [],
            'include_personal_data' => (bool) $endpoint->include_personal_data,
            'active' => (bool) $endpoint->active,
            'failure_count' => (int) $endpoint->failure_count,
            'last_failure_at' => $endpoint->last_failure_at?->toIso8601String(),
            'last_delivered_at' => $endpoint->last_delivered_at?->toIso8601String(),
            'rate_limited_until' => $endpoint->rate_limited_until?->isFuture() ? $endpoint->rate_limited_until->toIso8601String() : null,
            'last_delivery' => $latest instanceof WebhookDelivery ? (new WebhookDeliveryResource($latest))->toArray($request) : null,
            'created_at' => $endpoint->created_at?->toIso8601String(),
            'updated_at' => $endpoint->updated_at?->toIso8601String(),
        ];
    }
}
