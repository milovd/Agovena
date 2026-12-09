<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Api\ApiError;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API counterpart of customer.verified. Module customer APIs can match guest purchases by
 * email address, so an account only sees them once it proved it owns that address.
 */
final class EnsureApiEmailIsVerified
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail()) {
            return ApiError::json('email_unverified', __('api.auth.email_unverified'), 403);
        }

        return $next($request);
    }
}
