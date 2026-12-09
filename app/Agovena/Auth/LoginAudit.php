<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use App\Agovena\Audit\AuditLogger;
use App\Models\User;

/**
 * Audit entries for sign-in attempts. Failures never store the password or the full email:
 * a masked hint for people and a keyed hash to group attempts on one address.
 */
final class LoginAudit
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, string>  $details */
    public function succeeded(User $user, string $method, array $details = []): void
    {
        $this->audit->log('auth.login', $user, ['method' => $method, ...$details]);
    }

    public function failed(string $email, string $channel): void
    {
        $this->audit->log(
            'auth.login_failed',
            User::query()->where('email', $email)->first(),
            $this->identify($email, $channel),
            outcome: 'failure',
            severity: 'warning',
        );
    }

    /** @param  list<string>  $limiters */
    public function lockedOut(string $email, string $channel, array $limiters): void
    {
        $this->audit->log(
            'auth.lockout',
            null,
            [...$this->identify($email, $channel), 'limiters' => $limiters],
            outcome: 'denied',
            severity: 'warning',
        );
    }

    public function twoFactorLimitReached(User $user): void
    {
        $this->audit->log('auth.two_factor_failed_limit', $user, [
            'max_attempts' => TwoFactorThrottle::ACCOUNT_MAX,
            'window_seconds' => TwoFactorThrottle::ACCOUNT_DECAY,
        ], outcome: 'denied', severity: 'critical');
    }

    /** @return array{login_hint: string, login_hash: string, channel: string} */
    private function identify(string $email, string $channel): array
    {
        $normalized = mb_strtolower(trim($email));
        $local = (string) strstr($normalized, '@', true);
        $domain = (string) substr((string) strrchr($normalized, '@'), 1);

        return [
            'login_hint' => $local === '' || $domain === '' ? '***' : mb_substr($local, 0, 1).'***@'.$domain,
            'login_hash' => hash_hmac('sha256', $normalized, (string) config('app.key')),
            'channel' => $channel,
        ];
    }
}
