<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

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

        return [
            'id' => $endpoint->id,
            'name' => $endpoint->name,
            'destination' => $endpoint->destination ?? 'http',
            'url' => $endpoint->url,
            'events' => $endpoint->events ?? [],
            'active' => (bool) $endpoint->active,
            'failure_count' => (int) $endpoint->failure_count,
            'last_failure_at' => $endpoint->last_failure_at?->toIso8601String(),
            'last_delivered_at' => $endpoint->last_delivered_at?->toIso8601String(),
            'created_at' => $endpoint->created_at?->toIso8601String(),
            'updated_at' => $endpoint->updated_at?->toIso8601String(),
        ];
    }
}
