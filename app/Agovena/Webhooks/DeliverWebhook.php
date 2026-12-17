<?php

declare(strict_types=1);

namespace App\Agovena\Webhooks;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends one queued delivery. Failures are recorded on the delivery and picked up again by
 * agovena:deliver-webhooks once next_attempt_at has passed (60 s, 5 min, 30 min, 2 h), up to
 * five attempts.
 *
 * Rate limits are respected per webhook: a 429 pauses the webhook for the time the endpoint asks
 * for (retry_after in the JSON body, as Discord sends it, or the Retry-After header) without
 * using up an attempt, and an endpoint that reports an empty rate limit bucket
 * (X-RateLimit-Remaining: 0) pauses the webhook until the bucket resets. Deliveries that come up
 * during a pause wait until it ends. A delivery that is still rate limited a day after it was
 * created stops with failure code rate_limited.
 */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800, 7200];

    public const MAX_RATE_LIMIT_WAIT_SECONDS = 3600;

    public const RATE_LIMIT_GIVE_UP_HOURS = 24;

    public function __construct(public int $deliveryId, public bool $allowInactive = false) {}

    private string $leaseToken = '';

    public function handle(): void
    {
        $this->leaseToken = bin2hex(random_bytes(32));
        $claimed = WebhookDelivery::query()
            ->whereKey($this->deliveryId)
            ->whereIn('status', ['queued', 'retrying'])
            ->update(['status' => 'in_progress', 'lease_token' => $this->leaseToken, 'lease_expires_at' => now()->addMinutes(15)]);
        if ($claimed !== 1) {
            return;
        }

        $delivery = WebhookDelivery::query()->with('endpoint')->findOrFail($this->deliveryId);
        $endpoint = $delivery->endpoint;

        if ($endpoint === null) {
            return;
        }

        if (! $endpoint->active && ! ($this->allowInactive && $delivery->event_type === CoreWebhookEvents::TEST_EVENT)) {
            $this->ownedQuery()->update(['status' => 'skipped', 'lease_token' => null, 'lease_expires_at' => null]);

            return;
        }

        if ($endpoint->rate_limited_until !== null && $endpoint->rate_limited_until->isFuture()) {
            $this->waitForRateLimit($endpoint->rate_limited_until);

            return;
        }

        $delivery->increment('attempt_count');
        $delivery->refresh();

        $resolvedIp = WebhookUrlValidator::allowedPublicIp($endpoint->url);
        if ($resolvedIp === null) {
            $this->recordFailure($delivery, 'Endpoint URL rejected by SSRF policy.', false, 'ssrf_rejected');

            return;
        }

        $body = json_encode(WebhookPayloadFormatter::format($endpoint->destination ?? 'http', $delivery->payload), JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();
        $payload = is_array($delivery->payload) ? $delivery->payload : [];
        try {
            $parts = parse_url($endpoint->url);
            $host = (string) ($parts['host'] ?? '');
            $port = (int) ($parts['port'] ?? 443);
            $resolveAddress = filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                ? '['.$resolvedIp.']'
                : $resolvedIp;

            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [
                        CURLOPT_RESOLVE => [$host.':'.$port.':'.$resolveAddress],
                    ],
                ])
                ->acceptJson()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Agovena-Webhooks/1',
                    'X-Agovena-Event' => $delivery->event_type,
                    'X-Agovena-Event-Version' => (string) ($payload['version'] ?? 1),
                    'X-Agovena-Delivery' => $delivery->delivery_id,
                    'X-Agovena-Timestamp' => (string) $timestamp,
                    'X-Agovena-Signature' => WebhookSigner::sign($endpoint->secret, $timestamp, $body),
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
        } catch (Throwable) {
            $this->recordFailure($delivery, 'Webhook request failed before a response was received.', true, 'transport_error');

            return;
        }

        if ($response->successful()) {
            $this->ownedQuery()->update([
                'status' => 'delivered',
                'response_status' => $response->status(),
                'response_body' => null,
                'last_error' => null,
                'failure_code' => null,
                'next_attempt_at' => null,
                'delivered_at' => now(),
                'lease_token' => null,
                'lease_expires_at' => null,
            ]);
            $endpoint->update([
                'failure_count' => 0,
                'last_delivered_at' => now(),
                'rate_limited_until' => $this->emptyBucketResetsAt($response),
            ]);

            return;
        }

        if ($response->status() === 429) {
            $this->recordRateLimit($delivery, $endpoint, $response);

            return;
        }

        $this->recordFailure(
            $delivery,
            'Webhook endpoint returned HTTP '.$response->status().'.',
            $response->serverError(),
            'http_'.$response->status(),
            $response,
        );
    }

    public function failed(Throwable $exception): void
    {
        $this->ownedQuery()->update([
            'status' => 'dead_letter',
            'failure_code' => 'retry_exhausted',
            'failed_at' => now(),
            'dead_lettered_at' => now(),
            'last_error' => 'Webhook delivery exhausted retries.',
            'lease_token' => null,
            'lease_expires_at' => null,
        ]);
    }

    /**
     * Seconds the endpoint asks us to wait after a 429: retry_after from a JSON body (Discord,
     * seconds as a float), or a Retry-After header in seconds. Null when it says nothing.
     */
    public static function retryAfterSeconds(Response $response): ?int
    {
        try {
            $json = $response->json();
        } catch (Throwable) {
            $json = null;
        }

        $candidates = [
            is_array($json) ? ($json['retry_after'] ?? null) : null,
            $response->header('Retry-After'),
            $response->header('X-RateLimit-Reset-After'),
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && (float) $candidate >= 0) {
                return (int) min(self::MAX_RATE_LIMIT_WAIT_SECONDS, max(1, (int) ceil((float) $candidate)));
            }
        }

        return null;
    }

    private function emptyBucketResetsAt(Response $response): ?Carbon
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        $resetAfter = $response->header('X-RateLimit-Reset-After');
        if ($remaining !== '0' || ! is_numeric($resetAfter)) {
            return null;
        }

        $seconds = (float) $resetAfter;
        if ($seconds <= 0) {
            return null;
        }

        // Timestamps are stored in whole seconds: round up so the pause never ends early.
        return now()->addSeconds((int) ceil(min($seconds, self::MAX_RATE_LIMIT_WAIT_SECONDS)));
    }

    private function recordRateLimit(WebhookDelivery $delivery, WebhookEndpoint $endpoint, Response $response): void
    {
        $wait = self::retryAfterSeconds($response) ?? $this->backoff[0];
        $until = now()->addSeconds($wait);
        $endpoint->update(['rate_limited_until' => $until, 'last_failure_at' => now()]);

        if ($delivery->created_at !== null && $delivery->created_at->lte(now()->subHours(self::RATE_LIMIT_GIVE_UP_HOURS))) {
            $this->ownedQuery()->update([
                'status' => 'dead_letter',
                'response_status' => 429,
                'failure_code' => 'rate_limited',
                'last_error' => 'Webhook endpoint kept rate limiting this delivery.',
                'failed_at' => now(),
                'dead_lettered_at' => now(),
                'next_attempt_at' => null,
                'lease_token' => null,
                'lease_expires_at' => null,
            ]);

            return;
        }

        // A rate limited request is not a failed attempt: it never reached the receiver.
        $this->ownedQuery()->update([
            'status' => 'retrying',
            'attempt_count' => max(0, (int) $delivery->attempt_count - 1),
            'response_status' => 429,
            'failure_code' => 'http_429',
            'last_error' => 'Webhook endpoint returned HTTP 429. Waiting '.$wait.' s as it asked.',
            'next_attempt_at' => $until,
            'lease_token' => null,
            'lease_expires_at' => null,
        ]);
        $this->redispatchAt($until);
    }

    private function waitForRateLimit(Carbon $until): void
    {
        $this->ownedQuery()->update([
            'status' => 'retrying',
            'next_attempt_at' => $until,
            'lease_token' => null,
            'lease_expires_at' => null,
        ]);
        $this->redispatchAt($until);
    }

    /**
     * On a real queue, try again when the wait ends instead of on the next scheduler run. The
     * claim at the start of handle() keeps this and agovena:deliver-webhooks from sending twice.
     * The sync queue runs jobs at once, so there agovena:deliver-webhooks picks it up.
     */
    private function redispatchAt(Carbon $until): void
    {
        if (config('queue.default') === 'sync') {
            return;
        }

        self::dispatch($this->deliveryId, $this->allowInactive)->delay($until);
    }

    private function recordFailure(
        WebhookDelivery $delivery,
        string $error,
        bool $retryable,
        string $failureCode,
        ?Response $response = null,
    ): void {
        $endpoint = $delivery->endpoint;
        $attempt = (int) $delivery->attempt_count;
        $exhausted = ! $retryable || $attempt >= $this->tries;

        $this->ownedQuery()->update([
            'status' => $exhausted ? 'dead_letter' : 'retrying',
            'response_status' => $response?->status(),
            'response_body' => null,
            'failure_code' => $failureCode,
            'last_error' => $error,
            'failed_at' => $exhausted ? now() : null,
            'dead_lettered_at' => $exhausted ? now() : null,
            'next_attempt_at' => $exhausted ? null : now()->addSeconds($this->backoff[min($attempt - 1, count($this->backoff) - 1)]),
            'lease_token' => null,
            'lease_expires_at' => null,
        ]);

        $endpoint?->increment('failure_count');
        $endpoint?->update(['last_failure_at' => now()]);
    }

    /**
     * @return Builder<WebhookDelivery>
     */
    private function ownedQuery(): Builder
    {
        return WebhookDelivery::query()
            ->whereKey($this->deliveryId)
            ->where('lease_token', $this->leaseToken)
            ->where('lease_expires_at', '>', now());
    }
}
