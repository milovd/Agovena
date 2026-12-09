<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Api\ApiError;
use App\Agovena\Auth\TotpTwoFactor;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The management API also accepts the browser session (Sanctum stateful requests). That session
 * must meet the same bar as /admin: Admin access and, when required, two-factor authentication
 * that was completed in this session. Bearer tokens are checked when they are issued instead.
 */
final class EnsurePrivilegedApiSession
{
    public function __construct(private readonly TotpTwoFactor $totp) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Sanctum resolves the web session before a bearer token, so a signed-in browser counts as a
        // session request even when it also sends an Authorization header.
        $user = $request->user();
        if (! $user instanceof User || ! Auth::guard('web')->check()) {
            return $next($request);
        }

        if (! $user->canAccessAdmin()) {
            return ApiError::json('unauthorized', __('api.http.403'), 403);
        }

        if ((bool) config('agovena.security.privileged_two_factor', true)
            && (! $user->hasTwoFactorEnabled() || $this->totp->requiresPrivilegedChallenge($user, Auth::guard('web')->viaRemember()))) {
            return ApiError::json('two_factor_required', __('api.auth.two_factor_session_required'), 403);
        }

        return $next($request);
    }
}
