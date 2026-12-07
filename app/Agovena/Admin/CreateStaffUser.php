<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

/**
 * Creates a staff login with one role, as the Admin "new user" form does. The
 * role must be grantable by the acting staff member (owner only for "owner").
 */
final class CreateStaffUser
{
    public function __construct(private readonly AdminRoleAssignmentPolicy $roles) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(User $actor, string $nameField = 'name', string $emailField = 'email', string $passwordField = 'password', string $roleField = 'role'): array
    {
        $roleNames = $this->roles->grantableRoles($actor)->pluck('name')->all();

        return [
            $nameField => ['required', 'string', 'max:255'],
            $emailField => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            $passwordField => ['required', 'string', Password::defaults()],
            $roleField => ['required', 'string', Rule::in($roleNames)],
        ];
    }

    public function handle(User $actor, string $name, string $email, string $password, string $roleName, string $roleField = 'role'): User
    {
        $role = Role::query()
            ->where('guard_name', User::GUARD)
            ->where('name', $roleName)
            ->with('permissions')
            ->firstOrFail();
        $this->roles->assertCanGrantRole($actor, $role, $roleField);

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->syncRoles([$role->name]);

        return $user;
    }
}
