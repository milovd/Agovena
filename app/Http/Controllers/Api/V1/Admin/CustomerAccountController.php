<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Auth\SetUserEmailVerification;
use App\Agovena\Auth\TotpTwoFactor;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Customer\SendCustomerPasswordReset;
use App\Agovena\Privacy\AnonymizeCustomer;
use App\Agovena\Privacy\DeleteCustomerAccount;
use App\Http\Requests\Api\V1\Admin\CreditAdjustmentRequest;
use App\Http\Requests\Api\V1\Admin\EmailVerificationRequest;
use App\Http\Resources\Api\V1\Admin\AdminCreditEntryResource;
use App\Http\Resources\Api\V1\Admin\AdminCustomerResource;
use App\Models\Customer;
use App\Models\CustomerCreditAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Customer account actions from the Admin customer screen. Passwords are never set
 * or returned (the customer gets a reset link) and 2FA secrets are never exposed;
 * disabling 2FA is its own explicit action, as in Admin.
 */
final class CustomerAccountController
{
    public function adjustCredit(CreditAdjustmentRequest $request, Customer $customer, CustomerCreditLedger $ledger): JsonResponse
    {
        $type = (string) $request->validated('type');
        $amount = (int) $request->validated('amount');
        $reason = (string) $request->validated('reason');
        $staff = $this->staff($request);

        // The ledger writes the customer_credit.adjusted audit entry.
        $entry = $type === 'credit'
            ? $ledger->credit($customer, $amount, $reason, staff: $staff)
            : $ledger->debit($customer, $amount, $reason, staff: $staff);
        $currency = CustomerCreditAccount::query()->where('customer_id', $customer->id)->value('currency');

        return (new AdminCreditEntryResource($entry))
            ->additional(['meta' => [
                'currency' => $currency,
                'balance' => $ledger->balance($customer, is_string($currency) ? $currency : null),
                'available' => $ledger->available($customer, is_string($currency) ? $currency : null),
            ]])
            ->response()
            ->setStatusCode(201);
    }

    public function sendPasswordReset(Customer $customer, SendCustomerPasswordReset $reset): JsonResponse
    {
        $reset->handle($customer);

        return response()->json(['ok' => true]);
    }

    public function disableTwoFactor(Customer $customer, TotpTwoFactor $totp, AuditLogger $audit): AdminCustomerResource
    {
        $user = $this->accountUser($customer);
        if ($user->hasTwoFactorEnabled()) {
            $totp->disable($user);
            $audit->log('customer.two_factor_disabled', $customer, ['source' => 'api', 'user_id' => $user->id]);
        }

        return $this->customerResource($customer);
    }

    public function emailVerification(EmailVerificationRequest $request, Customer $customer, SetUserEmailVerification $verification): AdminCustomerResource
    {
        $verification->handle($this->accountUser($customer), $request->boolean('verified'));

        return $this->customerResource($customer);
    }

    public function anonymize(Customer $customer, AnonymizeCustomer $anonymize): AdminCustomerResource
    {
        return $this->customerResource($anonymize->handle($customer));
    }

    public function destroy(Customer $customer, DeleteCustomerAccount $deletion): JsonResponse
    {
        try {
            $deletion->handle($customer);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['customer' => collect($exception->errors())->flatten()->all()]);
        }

        return response()->json(['ok' => true]);
    }

    private function accountUser(Customer $customer): User
    {
        $customer->loadMissing('user');
        if (! $customer->user instanceof User) {
            throw ValidationException::withMessages(['customer' => [__('admin.customers.password_no_user')]]);
        }

        return $customer->user;
    }

    private function customerResource(Customer $customer): AdminCustomerResource
    {
        return new AdminCustomerResource($customer->refresh()->load('user')->loadCount('orders'));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
