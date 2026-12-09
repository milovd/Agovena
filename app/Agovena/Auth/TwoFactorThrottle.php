<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use App\Models\User;
use App\Notifications\TwoFactorAttemptsLimited;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Wrong two-factor and recovery codes for every path that completes a login.
 *
 * A short limit per account and address slows one client down; a limit per account across
 * all addresses stops guessing from many addresses. Once that one trips, even a correct code
 * is refused until it expires and the owner is told by mail, once per window.
 */
final class TwoFactorThrottle
{
    public const SOURCE_MAX = 5;

    public const SOURCE_DECAY = 60;

    public const ACCOUNT_MAX = 10;

    public const ACCOUNT_DECAY = 900;

    /** Seconds until a new code is accepted, or null when the attempt may go ahead. */
    public function availableIn(User $user, ?string $ip): ?int
    {
        $wait = null;
        foreach ($this->limits($user, $ip) as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait ?? 0, RateLimiter::availableIn($key));
            }
        }

        return $wait;
    }

    /** Count a wrong code; true when this one exhausted the limit for the account. */
    public function failed(User $user, ?string $ip): bool
    {
        foreach ($this->limits($user, $ip) as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }

        if (RateLimiter::attempts($this->accountKey($user)) < self::ACCOUNT_MAX) {
            return false;
        }

        if (Cache::add('two-factor-alert:'.$user->getKey(), true, now()->addSeconds(self::ACCOUNT_DECAY))) {
            app(LoginAudit::class)->twoFactorLimitReached($user);
            $user->notify(new TwoFactorAttemptsLimited(now()));
        }

        return true;
    }

    public function succeeded(User $user, ?string $ip): void
    {
        foreach (array_keys($this->limits($user, $ip)) as $key) {
            RateLimiter::clear($key);
        }
    }

    /** @return array<string, array{int, int}> key => [max attempts, decay seconds] */
    private function limits(User $user, ?string $ip): array
    {
        return [
            'two-factor:'.$user->getKey().'|'.(string) $ip => [self::SOURCE_MAX, self::SOURCE_DECAY],
            $this->accountKey($user) => [self::ACCOUNT_MAX, self::ACCOUNT_DECAY],
        ];
    }

    private function accountKey(User $user): string
    {
        return 'two-factor-account:'.$user->getKey();
    }
}
