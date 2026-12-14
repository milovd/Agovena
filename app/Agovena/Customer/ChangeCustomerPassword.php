<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Auth\RevokeApiTokens;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Changes the signed-in customer's own password. The new password must meet the
 * password policy, also when a caller skipped its own form validation. Every API token
 * of the account is revoked with the change.
 */
final class ChangeCustomerPassword
{
    public function __construct(private readonly RevokeApiTokens $tokens) {}

    /**
     * @return int The number of API tokens that were revoked.
     */
    public function handle(Customer $customer, string $currentPassword, string $newPassword): int
    {
        $user = $customer->user;
        if ($user === null || ! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('customer.profile.current_password_invalid'),
            ]);
        }

        Validator::make(['password' => $newPassword], ['password' => ['required', 'string', Password::defaults()]])->validate();

        // A new password hash ends the other sessions (AuthenticateSession) and a new
        // remember token ends remember-me cookies issued before the change.
        return DB::transaction(function () use ($user, $newPassword): int {
            $user->forceFill([
                'password' => $newPassword,
                'remember_token' => Str::random(60),
            ])->save();

            return $this->tokens->afterPasswordChange($user);
        });
    }
}
