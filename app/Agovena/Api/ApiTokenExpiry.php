<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use Illuminate\Support\Carbon;

/**
 * How long personal API tokens live (config agovena.security.api_tokens).
 *
 * Every new token gets an expiry: the default term unless the creator picks one, and never
 * later than the maximum. A maximum of 0 switches the limit off; only then may a token be
 * created without an expiry. Sanctum refuses an expired token with 401, and the scheduler
 * prunes it a week later.
 */
final class ApiTokenExpiry
{
    public const DEFAULT_DAYS = 90;

    public const MAX_DAYS = 365;

    /** Days until a token expires when its creator does not choose. */
    public function defaultDays(): int
    {
        $days = max(1, (int) config('agovena.security.api_tokens.default_days', self::DEFAULT_DAYS));
        $max = $this->maxDays();

        return $max === null ? $days : min($days, $max);
    }

    /** The longest term a token may get, or null when tokens may live without expiry. */
    public function maxDays(): ?int
    {
        $days = (int) config('agovena.security.api_tokens.max_days', self::MAX_DAYS);

        return $days > 0 ? $days : null;
    }

    /** Whether a token must have an expiry. */
    public function required(): bool
    {
        return $this->maxDays() !== null;
    }

    /** End of the day the term ends, in the store timezone. */
    public function endOfDayIn(int $days): Carbon
    {
        return now(config('app.timezone'))->addDays($days)->endOfDay();
    }

    public function defaultDate(): Carbon
    {
        return $this->endOfDayIn($this->defaultDays());
    }

    public function maxDate(): ?Carbon
    {
        $max = $this->maxDays();

        return $max === null ? null : $this->endOfDayIn($max);
    }
}
