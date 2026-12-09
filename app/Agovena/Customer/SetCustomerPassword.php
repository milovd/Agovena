<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Audit\AuditLogger;
use App\Models\Customer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Sets a new password on a customer or staff login from Admin. The password must
 * meet the password policy, also when a caller skipped its own form validation.
 */
final class SetCustomerPassword
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Customer $customer, string $password): void
    {
        $user = $customer->user;
        if ($user === null) {
            throw ValidationException::withMessages([
                'password' => __('admin.customers.password_no_user'),
            ]);
        }

        Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]])->validate();

        $user->forceFill([
            'password' => $password,
            'remember_token' => null,
        ])->save();

        $this->audit->log('customer.password_changed', $customer);
    }
}
