<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Api\ApiError;
use App\Agovena\Api\ApiTokenAbilities;
use App\Agovena\Api\ApiTokenExpiry;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Auth\LoginAudit;
use App\Agovena\Auth\LoginThrottle;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Auth\TwoFactorThrottle;
use App\Http\Resources\Api\V1\AccountResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

final class TokenController
{
    public function store(Request $request, AuditLogger $audit, TotpTwoFactor $totp, LoginThrottle $throttle, ApiTokenExpiry $expiry): JsonResponse
    {
        $maxDays = $expiry->maxDays();
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['sometimes', 'array', 'max:50'],
            'abilities.*' => ['string', Rule::in(ApiTokenAbilities::keys())],
            'two_factor_code' => ['sometimes', 'nullable', 'string', 'max:16'],
            // Password grants always expire: the default term, or a chosen one up to the maximum.
            'expires_in_days' => ['sometimes', 'integer', 'min:1', 'max:'.($maxDays ?? 3650)],
        ]);

        $email = mb_strtolower($data['email']);
        $ip = $request->ip();
        if ($throttle->availableIn($email, $ip) !== null) {
            throw ValidationException::withMessages([
                'email' => [__('api.auth.invalid')],
            ]);
        }

        $user = User::query()->where('email', $email)->first();
        if ($user === null || ! Hash::check($data['password'], (string) $user->password)) {
            $loginAudit = app(LoginAudit::class);
            $loginAudit->failed($email, 'api');
            $tripped = $throttle->failed($email, $ip);
            if ($tripped !== []) {
                $loginAudit->lockedOut($email, 'api', $tripped);
            }
            throw ValidationException::withMessages([
                'email' => [__('api.auth.invalid')],
            ]);
        }

        if ($user->anonymized_at !== null) {
            return ApiError::json('unauthorized', __('api.auth.unavailable'), 403);
        }

        $abilities = ApiTokenAbilities::normalize($data['abilities'] ?? [ApiTokenAbilities::ALL]);
        // A password grant skips sudo confirmation and expiry, so it never issues a
        // token that can act on a sensitive permission the user holds; those come from Admin.
        if ($this->grantsSensitivePermission($user, $abilities)) {
            return ApiError::json('sensitive_abilities_require_admin', __('api.auth.sensitive_requires_admin'), 403);
        }

        // The password alone must not mint a token for an account protected by two-factor.
        if ($user->hasTwoFactorEnabled()) {
            $code = trim((string) ($data['two_factor_code'] ?? ''));
            if ($code === '') {
                return ApiError::json('two_factor_required', __('api.auth.two_factor_required'), 403);
            }

            // Shares the limit of the login challenge, so a correct code is refused once it trips.
            $twoFactorThrottle = app(TwoFactorThrottle::class);
            if ($twoFactorThrottle->availableIn($user, $ip) !== null) {
                throw ValidationException::withMessages([
                    'two_factor_code' => [__('api.auth.two_factor_invalid')],
                ]);
            }

            if (! $totp->verify((string) $user->two_factor_secret, $code)) {
                $twoFactorThrottle->failed($user, $ip);
                throw ValidationException::withMessages([
                    'two_factor_code' => [__('api.auth.two_factor_invalid')],
                ]);
            }

            $twoFactorThrottle->succeeded($user, $ip);
        }

        $throttle->succeeded($email, $ip);
        $expiresAt = $expiry->endOfDayIn((int) ($data['expires_in_days'] ?? $expiry->defaultDays()));
        $new = $user->createToken($data['name'], $abilities, $expiresAt);
        $new->accessToken->forceFill(['ip_allowlist' => []])->save();
        $audit->log('api_token.created', $user, [
            'token_name' => $data['name'],
            'token_id' => $new->accessToken->id,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return response()->json([
            'token' => $new->plainTextToken,
            'token_type' => 'Bearer',
            'name' => $data['name'],
            'expires_at' => $expiresAt->toIso8601String(),
        ], 201);
    }

    /** @param  list<string>  $abilities */
    private function grantsSensitivePermission(User $user, array $abilities): bool
    {
        $requested = in_array(ApiTokenAbilities::ALL, $abilities, true) ? AdminApiAbilities::SENSITIVE : $abilities;

        foreach ($requested as $ability) {
            if (AdminApiAbilities::isSensitive($ability) && $user->can($ability)) {
                return true;
            }
        }

        return false;
    }

    public function destroy(Request $request, AuditLogger $audit): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $audit->log('api_token.revoked', $request->user(), [
                'token_name' => $token->name,
                'token_id' => $token->id,
            ]);
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): AccountResource
    {
        return new AccountResource(authenticated_customer());
    }

    public function updateMe(Request $request): AccountResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $user->name = $data['name'];
        $user->save();

        return new AccountResource(authenticated_customer());
    }
}
