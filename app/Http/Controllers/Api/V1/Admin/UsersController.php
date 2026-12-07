<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Admin\CreateStaffUser;
use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Staff logins and their roles. Creating a user and changing roles go through
 * the same CreateStaffUser action and AdminRoleAssignmentPolicy as Admin, so the
 * owner, last-owner and own-roles rules apply unchanged.
 */
final class UsersController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'role' => ['nullable', 'string', 'max:64'],
        ]);

        $query = User::query()->with('roles');
        if (filled($filters['role'] ?? null)) {
            $query->whereHas('roles', fn ($roles) => $roles->where('guard_name', User::GUARD)->where('name', $filters['role']));
        } else {
            $query->whereHas('roles', fn ($roles) => $roles->where('guard_name', User::GUARD));
        }

        return AdminUserResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'email'],
            ['id', 'name', 'email', 'created_at'],
        ));
    }

    public function show(User $user): AdminUserResource
    {
        return new AdminUserResource($user->load('roles'));
    }

    public function store(Request $request, CreateStaffUser $create, SyncRegisteredPermissions $sync, AuditLogger $audit): JsonResponse
    {
        $actor = $this->staff($request);
        $sync();
        $data = $request->validate($create->rules($actor));
        $user = $create->handle($actor, (string) $data['name'], (string) $data['email'], (string) $data['password'], (string) $data['role']);
        $audit->log('user.created', $user, ['email' => $user->email, 'role' => $data['role'], 'source' => 'api']);

        return (new AdminUserResource($user->load('roles')))->response()->setStatusCode(201);
    }

    public function update(Request $request, User $user, AdminRoleAssignmentPolicy $roles, SyncRegisteredPermissions $sync, AuditLogger $audit): AdminUserResource
    {
        $actor = $this->staff($request);
        $sync();
        $roleNames = $roles->grantableRoles($actor, $user)->pluck('name')->all();
        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in($roleNames)],
        ]);

        $before = $user->getRoleNames()->values()->all();
        $updated = $roles->syncRoles($actor, $user, array_values($data['roles']), 'roles');
        $audit->log('user.roles_updated', $updated, ['source' => 'api'], ['roles' => $before], ['roles' => $updated->getRoleNames()->values()->all()]);

        return new AdminUserResource($updated->load('roles'));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
