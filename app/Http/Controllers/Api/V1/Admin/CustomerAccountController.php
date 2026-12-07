<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\StaffAccountGuard;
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
 * disabling 2FA is its own explicit action, as in Admin. Accounts with Admin access are
 * guarded by StaffAccountGuard, the same rule as the Admin customer screen.
 */
final class CustomerAccountController
{
    public function __construct(private readonly StaffAccountGuard $accounts) {}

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

    public function sendPasswordReset(Request $request, Customer $customer, SendCustomerPasswordReset $reset): JsonResponse
    {
        $this->accounts->assertCanManage($this->staff($request), $customer);
        $reset->handle($customer);

        return response()->json(['ok' => true]);
    }

    public function disableTwoFactor(Request $request, Customer $customer, TotpTwoFactor $totp, AuditLogger $audit): AdminCustomerResource
    {
        $user = $this->accountUser($customer);
        $this->accounts->assertCanManage($this->staff($request), $user);
        if ($user->hasTwoFactorEnabled()) {
            $totp->disable($user);
            $audit->log('customer.two_factor_disabled', $customer, ['source' => 'api', 'user_id' => $user->id]);
        }

        return $this->customerResource($customer);
    }

    public function emailVerification(EmailVerificationRequest $request, Customer $customer, SetUserEmailVerification $verification): AdminCustomerResource
    {
        $user = $this->accountUser($customer);
        $this->accounts->assertCanManage($this->staff($request), $user);
        $verification->handle($user, $request->boolean('verified'));

        return $this->customerResource($customer);
    }

    public function anonymize(Request $request, Customer $customer, AnonymizeCustomer $anonymize): AdminCustomerResource
    {
        return $this->customerResource($anonymize->handle($customer, $this->staff($request)));
    }

    public function destroy(Request $request, Customer $customer, DeleteCustomerAccount $deletion): JsonResponse
    {
        $this->accounts->assertCanRemove($this->staff($request), $customer);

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
