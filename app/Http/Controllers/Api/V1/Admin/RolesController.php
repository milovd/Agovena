<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Admin\ManageRoles;
use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Http\Resources\Api\V1\Admin\AdminRoleResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Staff roles through ManageRoles, the same locked checks as the Admin roles
 * screen: the owner role is fixed and a role can only carry permissions the
 * acting staff member holds.
 */
final class RolesController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->query();

        return AdminRoleResource::collection(AdminListQuery::paginate($request, $query, ['name'], ['id', 'name', 'created_at'], 'name'));
    }

    public function show(int $role): AdminRoleResource
    {
        return new AdminRoleResource($this->find($role));
    }

    public function store(Request $request, ManageRoles $roles, SyncRegisteredPermissions $sync, AuditLogger $audit): JsonResponse
    {
        $sync();
        $data = $request->validate($roles->rules(null));
        $role = $roles->create($this->staff($request), (string) $data['name'], array_values($data['permissions'] ?? []));
        $audit->log('role.created', $role, ['name' => $role->name, 'permissions' => $data['permissions'] ?? [], 'source' => 'api']);

        return (new AdminRoleResource($this->find((int) $role->id)))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $role, ManageRoles $roles, AdminRoleAssignmentPolicy $assignment, SyncRegisteredPermissions $sync, AuditLogger $audit): AdminRoleResource
    {
        $existing = $this->find($role);
        abort_unless($assignment->canManageRole($this->staff($request), $existing), 403);
        $sync();

        $before = ['name' => $existing->name, 'permissions' => $existing->permissions->pluck('name')->sort()->values()->all()];
        $data = validator(array_merge($before, $request->only(['name', 'permissions'])), $roles->rules((int) $existing->id))->validate();
        $roles->update($this->staff($request), (int) $existing->id, (string) $data['name'], array_values($data['permissions'] ?? []));
        $fresh = $this->find((int) $existing->id);
        $audit->log('role.updated', $fresh, ['source' => 'api'], $before, [
            'name' => $fresh->name,
            'permissions' => $fresh->permissions->pluck('name')->sort()->values()->all(),
        ]);

        return new AdminRoleResource($fresh);
    }

    public function destroy(Request $request, int $role, ManageRoles $roles, AdminRoleAssignmentPolicy $assignment, AuditLogger $audit): JsonResponse
    {
        $existing = $this->find($role);
        $actor = $this->staff($request);
        abort_unless($existing->name === 'owner'
            ? $actor->hasRole('owner', User::GUARD)
            : $assignment->canManageRole($actor, $existing), 403);

        if ($existing->name === 'owner') {
            throw ValidationException::withMessages(['role' => __('admin.roles.cannot_delete_owner')]);
        }
        if (! $roles->deleteUnused($actor, (int) $existing->id)) {
            throw ValidationException::withMessages(['role' => __('admin.roles.in_use')]);
        }
        $audit->log('role.deleted', null, ['role_id' => $existing->id, 'name' => $existing->name, 'source' => 'api']);

        return response()->json(['ok' => true]);
    }

    private function find(int $id): Role
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * Counted on the pivot table: Role::users() resolves its model from the default
     * guard, which is the token guard on API requests and has no user provider.
     *
     * @return Builder<Role>
     */
    private function query(): Builder
    {
        return Role::query()
            ->select('roles.*')
            ->addSelect(['users_count' => DB::table(config('permission.table_names.model_has_roles'))
                ->selectRaw('count(*)')
                ->whereColumn('role_id', 'roles.id')])
            ->where('guard_name', User::GUARD)
            ->with('permissions');
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
