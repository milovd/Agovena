<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Api\ApiError;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guard for the management API: the request must carry a token that has the
 * ability AND be made by a staff user who holds the matching permission.
 *
 * Session (cookie) requests skip the token ability check but still need the permission.
 */
final class EnsureApiTokenPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return ApiError::json('unauthenticated', __('api.unauthenticated'), 401);
        }

        if ($permissions === []) {
            return ApiError::json(
                'insufficient_scope',
                __('api.insufficient_scope'),
                403,
                ['required_ability' => ['unmapped_api_route']],
            );
        }

        // Any of the listed permissions satisfies the route (for example orders.cancel or invoices.void).
        $hasBearer = filled($request->bearerToken());
        $abilityGranted = false;
        foreach ($permissions as $permission) {
            $hasAbility = ! $hasBearer || $user->tokenCan($permission);
            if ($hasAbility && $user->can($permission)) {
                return $next($request);
            }
            $abilityGranted = $abilityGranted || $hasAbility;
        }

        if (! $abilityGranted) {
            return ApiError::json(
                'insufficient_scope',
                __('api.insufficient_scope'),
                403,
                ['required_ability' => array_values($permissions)],
            );
        }

        return ApiError::json(
            'insufficient_permission',
            __('api.insufficient_permission'),
            403,
            ['required_permission' => array_values($permissions)],
        );
    }
}
