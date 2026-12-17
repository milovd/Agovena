<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Agovena\Security\SensitiveDataRedactor;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Queues a delivery of an event for every active webhook that subscribes to it.
 *
 * Only events in the catalog are sent, and only the fields their definition declares: the
 * schema is the allowlist of what leaves the store. Personal fields are dropped for webhooks
 * that do not include customer details. Deliveries are created in the caller's transaction and
 * dispatched after it commits, so a rolled back change sends nothing.
 *
 * Modules publish their own registered events here too: publish('service.provisioned', [...]).
 */
final class WebhookEventPublisher
{
    public const ENVELOPE_VERSION = 1;

    public function __construct(private readonly WebhookEventCatalog $catalog) {}

    /** @param array<string, mixed> $data */
    public function publish(string $eventType, array $data): void
    {
        $definition = $this->catalog->find($eventType);
        if ($definition === null || ! $definition->subscribable) {
            Log::debug('Webhook event ignored: it is not in the catalog.', ['event_type' => $eventType]);

            return;
        }

        $adminUrl = $this->adminUrl($definition, $data);

        WebhookEndpoint::query()
            ->where('active', true)
            ->get()
            ->each(function (WebhookEndpoint $endpoint) use ($definition, $data, $adminUrl): void {
                if (! WebhookEventCatalog::subscribes($endpoint->events ?? [], $definition->name)) {
                    return;
                }

                $this->queue($endpoint, $definition, $data, $adminUrl);
            });
    }

    /**
     * Publish an event only the first time for this key, for events found by a scan (an invoice
     * that became overdue, a new package version). Returns false when it was sent before.
     *
     * @param  array<string, mixed>  $data
     */
    public function publishOnce(string $eventType, string $dedupeKey, array $data): bool
    {
        $dedupeKey = mb_substr($dedupeKey, 0, 191);

        try {
            $inserted = DB::table('webhook_event_markers')->insertOrIgnore([
                'event_type' => $eventType,
                'dedupe_key' => $dedupeKey,
                'created_at' => now(),
            ]);
        } catch (QueryException $exception) {
            report($exception);

            return false;
        }

        if ($inserted !== 1) {
            return false;
        }

        $this->publish($eventType, $data);

        return true;
    }

    /**
     * Send a test message to one webhook, active or not, and return its delivery.
     */
    public function sendTest(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $definition = $this->catalog->find(CoreWebhookEvents::TEST_EVENT);
        assert($definition instanceof WebhookEventDefinition);

        $delivery = $this->queue($endpoint, $definition, [
            'message' => __('admin.webhooks.test_message'),
            'webhook_name' => $endpoint->name,
        ], $this->adminUrl($definition, []), dispatch: false);

        DeliverWebhook::dispatch($delivery->id, allowInactive: true);

        return $delivery->refresh();
    }

    /** @param array<string, mixed> $data */
    private function queue(
        WebhookEndpoint $endpoint,
        WebhookEventDefinition $definition,
        array $data,
        ?string $adminUrl,
        bool $dispatch = true,
    ): WebhookDelivery {
        $delivery = WebhookDelivery::query()->create([
            'delivery_id' => (string) Str::uuid(),
            'webhook_endpoint_id' => $endpoint->id,
            'event_type' => $definition->name,
            'payload' => [
                'id' => (string) Str::uuid(),
                'type' => $definition->name,
                'version' => $definition->version,
                'created_at' => now()->toIso8601String(),
                'data' => SensitiveDataRedactor::redact($definition->payloadData($data, (bool) $endpoint->include_personal_data)),
                'links' => ['admin' => $adminUrl],
            ],
            'status' => 'queued',
        ]);

        if ($dispatch) {
            DeliverWebhook::dispatch($delivery->id)->afterCommit();
        }

        return $delivery;
    }

    /** @param array<string, mixed> $data */
    private function adminUrl(WebhookEventDefinition $definition, array $data): ?string
    {
        if ($definition->adminRoute === null || ! Route::has($definition->adminRoute)) {
            return null;
        }

        try {
            if ($definition->adminRouteField === null) {
                return route($definition->adminRoute);
            }

            $parameter = $data[$definition->adminRouteField] ?? null;
            if (! is_int($parameter) && ! (is_string($parameter) && $parameter !== '')) {
                return null;
            }

            return route($definition->adminRoute, [$parameter]);
        } catch (\Throwable) {
            return null;
        }
    }
}
