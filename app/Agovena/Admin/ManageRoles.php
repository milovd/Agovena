<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Role create, update and delete for the Admin roles screen and the management API.
 * Every mutation re-checks the actor's effective permissions under row locks, so a
 * staff member can never build or edit a role carrying permissions they do not hold.
 */
final class ManageRoles
{
    public function __construct(
        private readonly AdminRoleAssignmentPolicy $assignment,
        private readonly AdminRegistrar $admin,
    ) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(?int $ignoreRoleId, string $nameField = 'name', string $permissionsField = 'permissions'): array
    {
        return [
            $nameField => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_\-]+$/',
                Rule::unique('roles', 'name')
                    ->where(fn ($query) => $query->where('guard_name', User::GUARD))
                    ->ignore($ignoreRoleId),
            ],
            $permissionsField => ['array'],
            $permissionsField.'.*' => ['string', Rule::in(array_keys($this->admin->permissions()))],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    public function create(User $actor, string $name, array $permissions, string $permissionsField = 'permissions'): Role
    {
        return DB::transaction(function () use ($actor, $name, $permissions, $permissionsField): Role {
            [$lockedActor] = $this->lockRoleMutationContext($actor, null);
            abort_unless($this->assignment->hasEffectivePermission($lockedActor, 'roles.create'), 403);
            $this->assertGrantablePermissions($lockedActor, $permissions, $permissionsField);

            $role = Role::query()->create(['name' => $name, 'guard_name' => User::GUARD]);
            $role->syncPermissions($permissions);

            return $role;
        });
    }

    /**
     * @param  list<string>  $permissions
     */
    public function update(User $actor, int $roleId, string $name, array $permissions, string $permissionsField = 'permissions'): Role
    {
        return DB::transaction(function () use ($actor, $roleId, $name, $permissions, $permissionsField): Role {
            [$lockedActor, $lockedRoles] = $this->lockRoleMutationContext($actor, $roleId);
            $role = $lockedRoles->firstWhere('id', $roleId);
            abort_unless($role instanceof Role && $this->assignment->hasEffectivePermission($lockedActor, 'roles.update')
                && $this->assignment->canManageRole($lockedActor, $role), 403);
            $this->assertGrantablePermissions($lockedActor, $permissions, $permissionsField);

            $role->update(['name' => $name]);
            $role->syncPermissions($permissions);

            return $role;
        });
    }

    /** Deletes the role inside the shared locks; false when it is still assigned to a user. */
    public function deleteUnused(User $actor, int $roleId): bool
    {
        return DB::transaction(function () use ($actor, $roleId): bool {
            [$lockedActor, $lockedRoles] = $this->lockRoleMutationContext($actor, $roleId);
            $lockedRole = $lockedRoles->firstWhere('id', $roleId);
            abort_unless($lockedRole instanceof Role && $this->assignment->hasEffectivePermission($lockedActor, 'roles.delete')
                && $this->assignment->canManageRole($lockedActor, $lockedRole), 403);

            if (DB::table(config('permission.table_names.model_has_roles'))
                ->where('role_id', $lockedRole->getKey())
                ->lockForUpdate()
                ->first(['role_id']) !== null) {
                return false;
            }

            $lockedRole->delete();

            return true;
        });
    }

    /**
     * @return array{User, Collection<int, Role>}
     */
    private function lockRoleMutationContext(User $actor, ?int $targetRoleId): array
    {
        $lockedActor = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
        $assignedRoleIds = DB::table(config('permission.table_names.model_has_roles'))
            ->where('model_type', $lockedActor->getMorphClass())
            ->where(config('permission.column_names.model_morph_key'), $lockedActor->getKey())
            ->orderBy('role_id')
            ->lockForUpdate()
            ->pluck('role_id');
        $roleIds = clone $assignedRoleIds;
        if ($targetRoleId !== null) {
            $roleIds->push($targetRoleId);
        }
        $lockedRoles = Role::query()
            ->where('guard_name', User::GUARD)
            ->whereKey($roleIds->unique()->sort()->values()->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Locking reads see committed grants even under repeatable-read isolation.
        foreach ($lockedRoles as $role) {
            $role->setRelation('permissions', $role->permissions()->lockForUpdate()->get());
        }
        $lockedActor->setRelation('roles', $lockedRoles
            ->filter(fn (Role $role): bool => $assignedRoleIds->contains($role->getKey()))
            ->values());
        $lockedActor->setRelation('permissions', $lockedActor->permissions()->lockForUpdate()->get());

        return [$lockedActor, $lockedRoles];
    }

    /** @param list<string> $permissions */
    private function assertGrantablePermissions(User $actor, array $permissions, string $field): void
    {
        foreach ($permissions as $permission) {
            if (! $this->assignment->hasEffectivePermission($actor, $permission)) {
                throw ValidationException::withMessages([
                    $field => __('admin.customers.role_not_assignable'),
                ]);
            }
        }
    }
}
