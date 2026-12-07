<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/**
 * Protects accounts with Admin access against customer-account actions (profile, password,
 * 2FA, email verification, anonymize, delete). An Admin account can only be changed by a
 * staff member who holds every effective permission of that account; owner accounts only by
 * an owner. Staff never remove their own account through these actions. Ordinary customer
 * accounts without Admin access are not affected.
 */
final class StaffAccountGuard
{
    public function __construct(private readonly AdminRoleAssignmentPolicy $roles) {}

    public function canManage(User $actor, Customer|User|null $target): bool
    {
        return $this->refusal($actor, $this->accountUser($target), false) === null;
    }

    public function canRemove(User $actor, Customer|User|null $target): bool
    {
        return $this->refusal($actor, $this->accountUser($target), true) === null;
    }

    public function assertCanManage(User $actor, Customer|User|null $target, string $field = 'customer'): void
    {
        $this->assert($actor, $target, $field, false);
    }

    public function assertCanRemove(User $actor, Customer|User|null $target, string $field = 'customer'): void
    {
        $this->assert($actor, $target, $field, true);
    }

    private function assert(User $actor, Customer|User|null $target, string $field, bool $removal): void
    {
        $message = $this->refusal($actor, $this->accountUser($target), $removal);
        if ($message === null) {
            return;
        }

        throw ValidationException::withMessages([$field => __($message)]);
    }

    /**
     * The translation key explaining why the actor may not act on the account, or null.
     */
    private function refusal(User $actor, ?User $target, bool $removal): ?string
    {
        if ($target === null) {
            return null;
        }

        if ($actor->is($target)) {
            return $removal ? 'admin.customers.cannot_remove_own_account' : null;
        }

        $target->loadMissing(['roles.permissions', 'permissions']);
        if (! $target->canAccessAdmin()) {
            return null;
        }

        if ($target->hasRole('owner', User::GUARD)) {
            return $actor->hasRole('owner', User::GUARD) ? null : 'admin.customers.cannot_change_owner_account';
        }

        foreach ($target->getAllPermissions() as $permission) {
            if (! $permission instanceof Permission || ! $this->roles->hasEffectivePermission($actor, $permission->name)) {
                return 'admin.customers.cannot_change_staff_account';
            }
        }

        return null;
    }

    private function accountUser(Customer|User|null $target): ?User
    {
        if (! $target instanceof Customer) {
            return $target;
        }

        $target->loadMissing('user');

        return $target->user instanceof User ? $target->user : null;
    }
}
