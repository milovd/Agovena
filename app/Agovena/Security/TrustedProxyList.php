<?php

declare(strict_types=1);

namespace App\Agovena\Security;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * The reverse proxies whose X-Forwarded-* headers Agovena believes (TRUSTED_PROXIES).
 *
 * Read from config after the environment is loaded, so a value in .env or a cached config
 * reaches web requests. bootstrap/app.php cannot read it: its middleware callback runs when
 * the HTTP kernel is resolved, before .env is loaded.
 */
final class TrustedProxyList
{
    /**
     * Values that trust every caller. They would let any client spoof its address past the
     * per-IP limits and the API IP allowlist, so a list containing one trusts no proxy at all.
     */
    private const TRUST_ALL = ['*', '**', 'REMOTE_ADDR'];

    /**
     * @return list<string>
     */
    public static function parse(mixed $value): array
    {
        $entries = match (true) {
            is_string($value) => explode(',', $value),
            is_array($value) => $value,
            default => [],
        };

        $proxies = [];
        foreach ($entries as $entry) {
            if (! is_string($entry) || trim($entry) === '') {
                continue;
            }
            $proxies[] = trim($entry);
        }

        if (array_intersect($proxies, self::TRUST_ALL) !== []) {
            return [];
        }

        return $proxies;
    }

    /**
     * Sets the proxies on Laravel's global TrustProxies middleware for this application.
     */
    public static function apply(): void
    {
        TrustProxies::at(self::parse(config('agovena.security.trusted_proxies')));
    }
}
