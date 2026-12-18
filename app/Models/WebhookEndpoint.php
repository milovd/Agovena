<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $destination
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property bool $active
 * @property bool $include_personal_data
 * @property int $failure_count
 * @property Carbon|null $last_failure_at
 * @property Carbon|null $last_delivered_at
 * @property Carbon|null $rate_limited_until
 */
class WebhookEndpoint extends Model
{
    public const DESTINATIONS = ['http', 'discord'];

    protected $fillable = [
        'name',
        'destination',
        'url',
        'secret',
        'events',
        'active',
        'include_personal_data',
        'failure_count',
        'last_failure_at',
        'last_delivered_at',
        'rate_limited_until',
    ];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'secret' => 'encrypted',
            'events' => 'array',
            'active' => 'boolean',
            'include_personal_data' => 'boolean',
            'last_failure_at' => 'datetime',
            'last_delivered_at' => 'datetime',
            'rate_limited_until' => 'datetime',
        ];
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /** @return HasOne<WebhookDelivery, $this> */
    public function latestDelivery(): HasOne
    {
        return $this->hasOne(WebhookDelivery::class)->latestOfMany();
    }

    public function isDiscord(): bool
    {
        return $this->destination === 'discord';
    }

    /**
     * The URL as staff and API clients see it: scheme and host, then only the last four characters
     * of the rest, so two endpoints on one host stay apart without showing the token in the path.
     */
    public function maskedUrl(): string
    {
        $parts = parse_url((string) $this->url);
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
        if ($host === '') {
            return '…';
        }

        $rest = (string) ($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $tail = mb_strlen($rest) > 8 ? mb_substr($rest, -4) : '';

        return ($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').'/…'.$tail;
    }
}
