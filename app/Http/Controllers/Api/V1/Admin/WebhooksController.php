<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Webhooks\WebhookEndpointRules;
use App\Agovena\Webhooks\WebhookEventCatalog;
use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookUrlValidator;
use App\Http\Requests\Api\V1\Admin\WebhookEndpointRequest;
use App\Http\Resources\Api\V1\Admin\WebhookDeliveryResource;
use App\Http\Resources\Api\V1\Admin\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
            ['name'],
            ['id', 'name', 'active', 'failure_count', 'last_delivered_at', 'created_at'],
        ));
    }

    /**
     * Event names in "data" (unchanged since v0.0.1) plus the documented schema of every event
     * in "definitions" and the groups the Admin form uses.
     */
    public function events(WebhookEventCatalog $catalog): JsonResponse
    {
        $groups = [];
        foreach ($catalog->groups() as $key => $group) {
            $groups[] = [
                'key' => $key,
                'label' => $group['label'],
                'events' => array_map(static fn ($definition): string => $definition->name, $group['events']),
            ];
        }

        return response()->json([
            'data' => $catalog->all(),
            'definitions' => $catalog->schema(),
            'groups' => $groups,
        ]);
    }

    public function show(WebhookEndpoint $webhook): WebhookEndpointResource
    {
        return new WebhookEndpointResource($webhook->load('latestDelivery'));
    }

    public function deliveries(Request $request, WebhookEndpoint $webhook): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['queued', 'in_progress', 'retrying', 'delivered', 'dead_letter', 'skipped'])],
            'event' => ['nullable', 'string', 'max:64'],
        ]);

        $query = $webhook->deliveries()->getQuery();
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['event'] ?? null)) {
            $query->where('event_type', $filters['event']);
        }

        return WebhookDeliveryResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['delivery_id', 'event_type'],
            ['id', 'created_at', 'status', 'event_type'],
            '-id',
        ));
    }

    public function store(WebhookEndpointRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $this->assertUrlAllowed((string) $data['url']);
        $rules = new WebhookEndpointRules(app(WebhookEventCatalog::class));

        $endpoint = WebhookEndpoint::query()->create([
            'name' => $data['name'],
            'destination' => $data['destination'] ?? 'http',
            'url' => $data['url'],
            // Discord does not check signatures, so its secret may be left out.
            'secret' => filled($data['secret'] ?? null) ? $data['secret'] : Str::random(48),
            'events' => $rules->normaliseEvents($data['events']),
            'include_personal_data' => (bool) ($data['include_personal_data'] ?? false),
            'active' => (bool) ($data['active'] ?? true),
        ]);
        $audit->log('webhook.endpoint_created', $endpoint, [
            'name' => $endpoint->name,
            'destination' => $endpoint->destination,
            'events' => $endpoint->events,
            'include_personal_data' => (bool) $endpoint->include_personal_data,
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
        $destination = (string) ($data['destination'] ?? $webhook->destination ?? 'http');
        if ($destination === 'discord' && ! array_key_exists('url', $data) && ! WebhookEndpointRules::isDiscordWebhookUrl($webhook->url)) {
            throw ValidationException::withMessages([
                'url' => [__('admin.webhooks.validation_discord_url')],
            ]);
        }

        $before = $this->auditState($webhook);
        foreach (['name', 'destination', 'url', 'active', 'include_personal_data'] as $field) {
            if (array_key_exists($field, $data)) {
                $webhook->{$field} = $data[$field];
            }
        }
        if (array_key_exists('events', $data)) {
            $webhook->events = (new WebhookEndpointRules(app(WebhookEventCatalog::class)))->normaliseEvents($data['events']);
        }
        if (filled($data['secret'] ?? null)) {
            $webhook->secret = $data['secret'];
        }
        $webhook->save();
        $audit->logChange('webhook.endpoint_updated', $webhook, $before, $this->auditState($webhook), ['source' => 'api']);

        return new WebhookEndpointResource($webhook->refresh());
    }

    /**
     * Send a test message to the webhook, also when it is disabled. Returns the delivery; on the
     * sync queue it is already delivered or failed.
     */
    public function test(WebhookEndpoint $webhook, WebhookEventPublisher $publisher, AuditLogger $audit): JsonResponse
    {
        $delivery = $publisher->sendTest($webhook);
        $audit->log('webhook.test_sent', $webhook, [
            'delivery_id' => $delivery->delivery_id,
            'status' => $delivery->status,
            'source' => 'api',
        ]);

        return (new WebhookDeliveryResource($delivery))->response()->setStatusCode(202);
    }

    public function destroy(WebhookEndpoint $webhook, AuditLogger $audit): JsonResponse
    {
        $audit->log('webhook.endpoint_deleted', $webhook, ['name' => $webhook->name, 'source' => 'api']);
        $webhook->delete();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function auditState(WebhookEndpoint $webhook): array
    {
        return [
            'name' => $webhook->name,
            'destination' => $webhook->destination,
            'url_masked' => $webhook->maskedUrl(),
            'events' => $webhook->events,
            'include_personal_data' => (bool) $webhook->include_personal_data,
            'active' => $webhook->active,
        ];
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
