<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Audit\AuditLogger;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\EmailAddressChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Updates the name and sign-in email of a customer login. Callers decide who may change
 * the email (the account holder with their password, staff behind the recent-password
 * gate); this action always tells the previous address and records the change.
 */
final class UpdateCustomerProfile
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, email: string}  $data
     */
    public function handle(Customer $customer, array $data): Customer
    {
        $user = $customer->user;
        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => __('customer.profile.email_taken'),
            ]);
        }

        $emailChanged = mb_strtolower($user->email) !== mb_strtolower($data['email']);

        if ($emailChanged) {
            $taken = User::query()
                ->where('email', $data['email'])
                ->whereKeyNot($user->id)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'email' => __('customer.profile.email_taken'),
                ]);
            }
        }

        $previousEmail = (string) $user->email;

        return DB::transaction(function () use ($user, $customer, $data, $emailChanged, $previousEmail): Customer {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            $customer->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
            ])->save();

            if ($emailChanged) {
                $user->sendEmailVerificationNotification();
                Notification::route('mail', $previousEmail)
                    ->notify(new EmailAddressChanged($data['email'], now()));
                $this->audit->log(
                    'customer.email_changed',
                    $customer,
                    ['user_id' => $user->id],
                    ['email' => $previousEmail],
                    ['email' => $data['email']],
                    severity: 'warning',
                    category: 'security',
                );
            }

            return $customer->fresh() ?? $customer;
        });
    }
}
