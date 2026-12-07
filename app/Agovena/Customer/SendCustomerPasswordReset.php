<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Audit\AuditLogger;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Staff-triggered "forgot password" email. Staff never see or choose the password:
 * the customer gets the same single-use, expiring reset link as the storefront flow,
 * including its per-user throttle.
 */
final class SendCustomerPasswordReset
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Customer $customer): void
    {
        $customer->loadMissing('user');
        $user = $customer->user;
        if (! $user instanceof User || $customer->anonymized_at !== null) {
            throw ValidationException::withMessages([
                'customer' => [__('api.customers.password_reset_unavailable')],
            ]);
        }

        $status = Password::broker('users')->sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        $this->audit->log('customer.password_reset_sent', $customer, ['user_id' => $user->id]);
    }
}
