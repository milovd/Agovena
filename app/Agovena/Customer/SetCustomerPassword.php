<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Auth\RevokeApiTokens;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Sets a new password on a customer or staff login from Admin. The password must
 * meet the password policy, also when a caller skipped its own form validation. Every
 * API token of the account is revoked with the change.
 */
final class SetCustomerPassword
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RevokeApiTokens $tokens,
    ) {}

    /**
     * @return int The number of API tokens that were revoked.
     */
    public function handle(Customer $customer, string $password): int
    {
        $user = $customer->user;
        if ($user === null) {
            throw ValidationException::withMessages([
                'password' => __('admin.customers.password_no_user'),
            ]);
        }

        Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]])->validate();

        $revoked = DB::transaction(function () use ($user, $password): int {
            $user->forceFill([
                'password' => $password,
                'remember_token' => null,
            ])->save();

            return $this->tokens->afterPasswordChange($user);
        });

        $this->audit->log('customer.password_changed', $customer);

        return $revoked;
    }
}
