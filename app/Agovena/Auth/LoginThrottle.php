<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Failed password limits shared by the storefront login and the API password grant.
 *
 * Guesses count per email and address, so one address cannot lock the owner of an account
 * out. A much higher ceiling per email across all addresses bounds a distributed attack.
 */
final class LoginThrottle
{
    /** @var array<string, array{int, int}> limiter => [max failures, decay seconds] */
    private const LIMITS = [
        'burst' => [5, 60],
        'source' => [10, 1800],
        'account' => [50, 3600],
    ];

    /** Seconds until a new attempt is allowed, or null when the attempt may go ahead. */
    public function availableIn(string $email, ?string $ip): ?int
    {
        $wait = null;
        foreach ($this->keys($email, $ip) as $limiter => $key) {
            if (RateLimiter::tooManyAttempts($key, self::LIMITS[$limiter][0])) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /**
     * Count a failure.
     *
     * @return list<string> the limiters this failure exhausted, for the lockout audit entry
     */
    public function failed(string $email, ?string $ip): array
    {
        $tripped = [];
        foreach ($this->keys($email, $ip) as $limiter => $key) {
            [$max, $decay] = self::LIMITS[$limiter];
            if (RateLimiter::hit($key, $decay) >= $max) {
                $tripped[] = $limiter;
            }
        }

        return $tripped;
    }

    /** A correct password clears the limits of this address; the account ceiling keeps counting. */
    public function succeeded(string $email, ?string $ip): void
    {
        $keys = $this->keys($email, $ip);
        RateLimiter::clear($keys['burst']);
        RateLimiter::clear($keys['source']);
    }

    /** @return array{burst: string, source: string, account: string} */
    private function keys(string $email, ?string $ip): array
    {
        $account = hash('sha256', mb_strtolower(trim($email)));
        $source = $account.'|'.(string) $ip;

        return [
            'burst' => 'login-burst:'.$source,
            'source' => 'login-source:'.$source,
            'account' => 'login-account:'.$account,
        ];
    }
}
