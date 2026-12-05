<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

final class Index extends Component
{
    use AuthorizesRequests;
    use RequiresRecentPassword;
    use WithPagination;

    private const MAX_SELECTION = 500;

    public string $search = '';

    /** @var array<int, mixed> */
    public array $selectedRoleIds = [];

    /** @var array{deleted: int, kept: int, skipped: int}|null */
    #[Locked]
    public ?array $bulkDeleteResult = null;

    public function updatedSearch(): void
    {
        $this->selectedRoleIds = [];
        $this->resetPage();
    }

    public function updatedPaginators(): void
    {
        $this->selectedRoleIds = [];
    }

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    /** @var list<string> */
    public array $selectedPermissions = [];

    public function mount(SyncRegisteredPermissions $sync): void
    {
        $this->authorize('roles.view');
        $sync();
    }

    public function create(): void
    {
        $this->authorize('roles.create');
        // The header button toggles the new role form.
        $opening = ! ($this->showForm && $this->editingId === null);
        $this->resetForm();
        $this->showForm = $opening;
    }

    public function edit(int $roleId, AdminRoleAssignmentPolicy $assignment): void
    {
        $this->authorize('roles.update');
        $role = Role::query()->where('guard_name', User::GUARD)->findOrFail($roleId);
        $actor = auth()->user();
        abort_unless($actor instanceof User && $assignment->canManageRole($actor, $role), 403);
        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->selectedPermissions = $role->permissions->pluck('name')->values()->all();
        $this->showForm = true;
        $this->resetValidation();
    }

    public function save(AdminRegistrar $admin, SyncRegisteredPermissions $sync, AdminRoleAssignmentPolicy $assignment): void
    {
        if ($this->editingId === null) {
            $this->authorize('roles.create');
        } else {
            $this->authorize('roles.update');
            $role = Role::query()->where('guard_name', User::GUARD)->findOrFail($this->editingId);
            $actor = auth()->user();
            abort_unless($actor instanceof User && $assignment->canManageRole($actor, $role), 403);
        }

        if (! $this->requireRecentPassword('save')) {
            return;
        }

        $sync();

        $permissionNames = array_keys($admin->permissions());

        $data = $this->validate([
            'name' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_\-]+$/',
                Rule::unique('roles', 'name')
                    ->where(fn ($query) => $query->where('guard_name', User::GUARD))
                    ->ignore($this->editingId),
            ],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string', Rule::in($permissionNames)],
        ]);

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        DB::transaction(function () use ($actor, $assignment, $data): void {
            [$lockedActor, $lockedRoles] = $this->lockRoleMutationContext($actor, $this->editingId);

            if ($this->editingId === null) {
                abort_unless($assignment->hasEffectivePermission($lockedActor, 'roles.create'), 403);
                $this->assertGrantablePermissions($lockedActor, $data['selectedPermissions'] ?? [], $assignment);
                $role = Role::query()->create([
                    'name' => $data['name'],
                    'guard_name' => User::GUARD,
                ]);
            } else {
                $role = $lockedRoles->firstWhere('id', $this->editingId);
                abort_unless($role instanceof Role && $assignment->hasEffectivePermission($lockedActor, 'roles.update')
                    && $assignment->canManageRole($lockedActor, $role), 403);
                $this->assertGrantablePermissions($lockedActor, $data['selectedPermissions'] ?? [], $assignment);
                $role->update(['name' => $data['name']]);
            }

            $role->syncPermissions($data['selectedPermissions'] ?? []);
        });
        session()->flash('status', $this->editingId === null ? __('admin.roles.created') : __('admin.roles.updated'));

        $this->resetForm();
        $this->resetPage();
    }

    public function deleteRole(int $roleId, AdminRoleAssignmentPolicy $assignment): void
    {
        $this->authorize('roles.delete');
        $role = Role::query()->where('guard_name', User::GUARD)->findOrFail($roleId);
        $actor = auth()->user();
        abort_unless($actor instanceof User && ($role->name === 'owner'
            ? $actor->hasRole('owner', User::GUARD)
            : $assignment->canManageRole($actor, $role)), 403);

        if (! $this->requireRecentPassword('delete', ['roleId' => $roleId])) {
            return;
        }
        if ($role->name === 'owner') {
            session()->flash('error', __('admin.roles.cannot_delete_owner'));

            return;
        }

        $deleted = $this->deleteUnusedRole($actor, $assignment, $roleId);
        if (! $deleted) {
            session()->flash('error', __('admin.roles.in_use'));

            return;
        }

        session()->flash('status', __('admin.roles.deleted'));
        $this->resetPage();
    }

    /**
     * Bulk counterpart of deleteRole(): only unused, manageable, non-owner roles on the current
     * page are deleted; the owner role and roles still assigned to users are kept and reported.
     */
    public function bulkDeleteRoles(AdminRoleAssignmentPolicy $assignment): void
    {
        $this->authorize('roles.delete');
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        if (count($this->selectedRoleIds) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedRoleIds' => __('admin.roles.bulk_limit')]);
        }
        $requested = array_values(array_unique(array_filter(array_map(
            static fn (mixed $id): string => is_int($id) || is_string($id) ? (string) $id : '',
            $this->selectedRoleIds,
        ))));
        if ($requested === []) {
            throw ValidationException::withMessages(['selectedRoleIds' => __('admin.roles.bulk_empty')]);
        }

        // The selection stays while the password modal is open, so the retry deletes the same roles.
        if (! $this->requireRecentPassword('bulkDeleteRoles')) {
            return;
        }

        $visible = $this->visibleRoles()->getCollection()->keyBy('id');
        $result = ['deleted' => 0, 'kept' => 0, 'skipped' => 0];
        foreach ($requested as $id) {
            $role = $visible->get((int) $id);
            if ($role instanceof Role && $role->name === 'owner') {
                $result['kept']++;

                continue;
            }
            if (! $role instanceof Role || ! $assignment->canManageRole($actor, $role)) {
                $result['skipped']++;

                continue;
            }
            if (! $this->deleteUnusedRole($actor, $assignment, (int) $role->id)) {
                $result['kept']++;

                continue;
            }
            $result['deleted']++;
        }

        $this->selectedRoleIds = [];
        $this->bulkDeleteResult = $result;
        if ($result['deleted'] > 0) {
            $this->resetPage();
        }
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function render(AdminRegistrar $admin, AdminRoleAssignmentPolicy $assignment)
    {
        $this->authorize('roles.view');
        $actor = auth()->user();
        $formRole = $this->editingId === null
            ? null
            : Role::query()->where('guard_name', User::GUARD)->with('permissions')->find($this->editingId);
        $canShowForm = $this->showForm && $actor instanceof User
            && ($this->editingId === null
                ? $actor->can('roles.create')
                : ($actor->can('roles.update') && $formRole !== null && $assignment->canManageRole($actor, $formRole)));
        $roles = $this->visibleRoles();
        $manageableRoleIds = $actor instanceof User
            ? $roles->getCollection()
                ->filter(fn (Role $role): bool => $assignment->canManageRole($actor, $role))
                ->pluck('id')
                ->all()
            : [];

        return view('livewire.admin.roles.index', [
            'roles' => $roles,
            'manageableRoleIds' => $manageableRoleIds,
            'allPermissions' => $actor instanceof User
                ? array_filter(
                    $admin->permissions(),
                    fn ($label, $ability): bool => $actor->hasRole('owner', User::GUARD) || $actor->can($ability),
                    ARRAY_FILTER_USE_BOTH,
                )
                : [],
            'canShowForm' => $canShowForm,
        ])->layout('layouts.admin', [
            'title' => __('admin.roles.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Role>
     */
    private function visibleRoles(): LengthAwarePaginator
    {
        return Role::query()
            ->where('guard_name', User::GUARD)
            ->when(trim($this->search) !== '', fn ($query) => $query->where('name', 'like', '%'.trim($this->search).'%'))
            ->withCount('users')
            ->with('permissions')
            ->orderByRaw("CASE WHEN name = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(20);
    }

    /** Deletes the role inside the shared locks; false when it is still assigned to a user. */
    private function deleteUnusedRole(User $actor, AdminRoleAssignmentPolicy $assignment, int $roleId): bool
    {
        return DB::transaction(function () use ($actor, $assignment, $roleId): bool {
            [$lockedActor, $lockedRoles] = $this->lockRoleMutationContext($actor, $roleId);
            $lockedRole = $lockedRoles->firstWhere('id', $roleId);
            abort_unless($lockedRole instanceof Role && $assignment->hasEffectivePermission($lockedActor, 'roles.delete')
                && $assignment->canManageRole($lockedActor, $lockedRole), 403);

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
    private function assertGrantablePermissions(User $actor, array $permissions, AdminRoleAssignmentPolicy $assignment): void
    {
        foreach ($permissions as $permission) {
            if (! $assignment->hasEffectivePermission($actor, $permission)) {
                throw ValidationException::withMessages([
                    'selectedPermissions' => __('admin.customers.role_not_assignable'),
                ]);
            }
        }
    }

    private function resetForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->name = '';
        $this->selectedPermissions = [];
        $this->resetValidation();
    }
}
