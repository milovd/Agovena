<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookUrlValidator;
use App\Http\Requests\Api\V1\Admin\WebhookEndpointRequest;
use App\Http\Resources\Api\V1\Admin\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class WebhooksController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'active' => ['nullable', 'boolean'],
        ]);

        $query = WebhookEndpoint::query();
        if (array_key_exists('active', $filters) && $filters['active'] !== null) {
            $query->where('active', (bool) $filters['active']);
        }

        return WebhookEndpointResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'url'],
            ['id', 'name', 'active', 'failure_count', 'last_delivered_at', 'created_at'],
        ));
    }

    public function events(WebhookEventCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->all()]);
    }

    public function show(WebhookEndpoint $webhook): WebhookEndpointResource
    {
        return new WebhookEndpointResource($webhook);
    }

    public function store(WebhookEndpointRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $this->assertUrlAllowed((string) $data['url']);

        $endpoint = WebhookEndpoint::query()->create([
            'name' => $data['name'],
            'destination' => $data['destination'] ?? 'http',
            'url' => $data['url'],
            'secret' => $data['secret'],
            'events' => array_values($data['events']),
            'active' => (bool) ($data['active'] ?? true),
        ]);
        $audit->log('webhook.endpoint_created', $endpoint, [
            'name' => $endpoint->name,
            'destination' => $endpoint->destination,
            'events' => $endpoint->events,
            'source' => 'api',
        ]);

        return (new WebhookEndpointResource($endpoint))->response()->setStatusCode(201);
    }

    public function update(WebhookEndpointRequest $request, WebhookEndpoint $webhook, AuditLogger $audit): WebhookEndpointResource
    {
        $data = $request->validated();
        if (array_key_exists('url', $data)) {
            $this->assertUrlAllowed((string) $data['url']);
        }

        $before = ['name' => $webhook->name, 'destination' => $webhook->destination, 'url' => $webhook->url, 'events' => $webhook->events, 'active' => $webhook->active];
        foreach (['name', 'destination', 'url', 'active'] as $field) {
            if (array_key_exists($field, $data)) {
                $webhook->{$field} = $data[$field];
            }
        }
        if (array_key_exists('events', $data)) {
            $webhook->events = array_values($data['events']);
        }
        if (filled($data['secret'] ?? null)) {
            $webhook->secret = $data['secret'];
        }
        $webhook->save();
        $audit->logChange('webhook.endpoint_updated', $webhook, $before, [
            'name' => $webhook->name,
            'destination' => $webhook->destination,
            'url' => $webhook->url,
            'events' => $webhook->events,
            'active' => $webhook->active,
        ], ['source' => 'api']);

        return new WebhookEndpointResource($webhook->refresh());
    }

    public function destroy(WebhookEndpoint $webhook, AuditLogger $audit): JsonResponse
    {
        $audit->log('webhook.endpoint_deleted', $webhook, ['name' => $webhook->name, 'source' => 'api']);
        $webhook->delete();

        return response()->json(['ok' => true]);
    }

    private function assertUrlAllowed(string $url): void
    {
        if (! WebhookUrlValidator::isAllowed($url)) {
            throw ValidationException::withMessages([
                'url' => [__('admin.webhooks.validation_url')],
            ]);
        }
    }
}
