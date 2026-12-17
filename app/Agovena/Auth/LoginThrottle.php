<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use App\Agovena\Security\ClientAddress;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Failed password limits shared by the storefront login and the API password grant.
 *
 * Guesses count per email and address, so one address cannot lock the owner of an account
 * out. A much higher ceiling per email across all addresses bounds a distributed attack, and a
 * ceiling per address across all emails (AGOVENA_LOGIN_IP_LIMIT_PER_HOUR) bounds one address
 * trying many accounts. A correct password does not reset that last one.
 */
final class LoginThrottle
{
    /** @var array<string, array{int, int}> limiter => [max failures, decay seconds] */
    private const LIMITS = [
        'burst' => [5, 60],
        'source' => [10, 1800],
        'account' => [50, 3600],
        'ip' => [100, 3600],
    ];

    /** Seconds until a new attempt is allowed, or null when the attempt may go ahead. */
    public function availableIn(string $email, ?string $ip): ?int
    {
        $wait = null;
        foreach ($this->keys($email, $ip) as $limiter => $key) {
            if (RateLimiter::tooManyAttempts($key, $this->limit($limiter)[0])) {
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
            [$max, $decay] = $this->limit($limiter);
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

    /** @return array{int, int} max failures, decay seconds */
    private function limit(string $limiter): array
    {
        if ($limiter === 'ip') {
            return [(int) config('agovena.security.auth_ip_limits.login_failures_per_hour', self::LIMITS['ip'][0]), self::LIMITS['ip'][1]];
        }

        return self::LIMITS[$limiter];
    }

    /** @return array<'burst'|'source'|'account'|'ip', string> the ip limiter only while it is switched on */
    private function keys(string $email, ?string $ip): array
    {
        $account = hash('sha256', mb_strtolower(trim($email)));
        $source = $account.'|'.(string) $ip;
        $keys = [
            'burst' => 'login-burst:'.$source,
            'source' => 'login-source:'.$source,
            'account' => 'login-account:'.$account,
        ];

        if ($this->limit('ip')[0] > 0) {
            $keys['ip'] = 'login-ip:'.ClientAddress::limiterKey($ip);
        }

        return $keys;
    }
}
