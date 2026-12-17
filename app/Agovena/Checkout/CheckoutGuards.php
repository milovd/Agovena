<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;

/**
 * Rate limits and error handling of the storefront checkout that do not depend on the cart.
 */
final class CheckoutGuards
{
    /**
     * Counts one attempt against every limiter, or returns the refusal message when one of
     * them is exhausted (then nothing is counted).
     *
     * @param  array<string, array{int, int}>  $limits  key => [max attempts, decay seconds]
     */
    public static function throttle(array $limits): ?string
    {
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return __('common.too_many_attempts', ['seconds' => RateLimiter::availableIn($key)]);
            }
        }

        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return null;
    }

    /**
     * One visitor: the session plus the IP address.
     */
    public static function visitorKey(): string
    {
        return hash('sha256', session()->getId()).'|'.request()->ip();
    }

    /**
     * Messages from the error bag that no field of the payment step renders, for example a
     * Module refusing the order because a code pool is empty. They must still reach the
     * customer, otherwise Place order looks like it did nothing.
     *
     * @return list<string>
     */
    public static function unattachedErrors(MessageBag $errors): array
    {
        $shownInPlace = ['payment_method', 'renewal_mode', 'cart', 'discount_code'];
        $messages = [];

        foreach ($errors->messages() as $key => $keyMessages) {
            if (in_array($key, $shownInPlace, true)) {
                continue;
            }
            foreach ($keyMessages as $message) {
                $messages[] = (string) $message;
            }
        }

        return array_values(array_unique($messages));
    }
}
