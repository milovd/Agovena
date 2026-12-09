<?php

declare(strict_types=1);

namespace App\Agovena\Customer;

use App\Agovena\Admin\StaffAccountGuard;
use App\Agovena\Privacy\AnonymizeCustomer;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Bulk counterpart of deleting one customer in Admin: every customer goes through the same
 * AnonymizeCustomer action, so order and invoice history stays intact. Bulk never touches the
 * acting staff member or any account with Admin access, with or without a role (StaffAccountGuard);
 * those are managed one by one.
 */
final class DeleteSelectedCustomers
{
    public const MAX_SELECTION = 500;

    public function __construct(
        private readonly AnonymizeCustomer $anonymize,
        private readonly StaffAccountGuard $accounts,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return array{deleted: int, kept: int, skipped: int, failed: int}
     */
    public function handle(array $ids, User $staff): array
    {
        if (count($ids) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedCustomerIds' => __('admin.customers.bulk_limit')]);
        }

        $result = ['deleted' => 0, 'kept' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (array_unique($ids) as $id) {
            $customer = Customer::query()->with('user.roles')->find($id);
            if ($customer === null || ! $staff->can('customers.manage')) {
                $result['skipped']++;

                continue;
            }

            $user = $customer->user;
            if ($user === null || $user->anonymized_at !== null || $user->is($staff) || $user->roles->isNotEmpty() || ! $this->accounts->canRemove($staff, $customer)) {
                $result['kept']++;

                continue;
            }

            try {
                $this->anonymize->handle($customer, $staff);
                $result['deleted']++;
            } catch (Throwable $exception) {
                report($exception);
                $result['failed']++;
            }
        }

        return $result;
    }
}
