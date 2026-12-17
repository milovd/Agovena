<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $delivery_id
 * @property int $webhook_endpoint_id
 * @property string $event_type
 * @property array<string, mixed>|null $payload
 * @property string $status
 * @property int $attempt_count
 * @property int|null $response_status
 * @property string|null $failure_code
 * @property string|null $last_error
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property-read WebhookEndpoint|null $endpoint
 */
class WebhookDelivery extends Model
{
    protected $fillable = [
        'delivery_id',
        'webhook_endpoint_id',
        'event_type',
        'payload',
        'status',
        'attempt_count',
        'response_status',
        'response_body',
        'last_error',
        'failure_code',
        'next_attempt_at',
        'failed_at',
        'dead_lettered_at',
        'delivered_at',
        'lease_token',
        'lease_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'next_attempt_at' => 'datetime',
            'failed_at' => 'datetime',
            'dead_lettered_at' => 'datetime',
            'delivered_at' => 'datetime',
            'lease_expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WebhookEndpoint, $this> */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
