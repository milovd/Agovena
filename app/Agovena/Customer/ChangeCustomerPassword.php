<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Models\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Changes the signed-in customer's own password. The new password must meet the
 * password policy, also when a caller skipped its own form validation.
 */
final class ChangeCustomerPassword
{
    public function handle(Customer $customer, string $currentPassword, string $newPassword): void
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
        $user->forceFill([
            'password' => $newPassword,
            'remember_token' => Str::random(60),
        ])->save();
    }
}
