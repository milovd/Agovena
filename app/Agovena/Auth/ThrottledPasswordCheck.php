<?php

declare(strict_types=1);

namespace App\Agovena\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Checks the signed-in user's own password before a sensitive account change. It shares
 * the per-user budget of the recent-password confirmation (5 wrong tries per 5 minutes),
 * so a hijacked session cannot guess the password through another form.
 */
final class ThrottledPasswordCheck
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 300;

    public static function throttleKey(User $user): string
    {
        return 'recent-password:'.$user->getAuthIdentifier();
    }

    /**
     * @throws ValidationException when the password is wrong or the budget is used up
     */
    public function verify(User $user, string $password, string $field, ?string $invalidMessage = null): void
    {
        $key = self::throttleKey($user);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                $field => __('admin.security.password_throttled', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        if ($password === '' || ! Hash::check($password, (string) $user->getAuthPassword())) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            throw ValidationException::withMessages([
                $field => $invalidMessage ?? __('admin.security.password_invalid'),
            ]);
        }

        RateLimiter::clear($key);
    }
}
