<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Admin\ManageRoles;
use App\Agovena\Admin\PermissionGroups;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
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
        $this->editingId = (int) $role->id;
        $this->name = $role->name;
        /** @var list<string> $permissionNames */
        $permissionNames = $role->permissions->pluck('name')->values()->all();
        $this->selectedPermissions = $permissionNames;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function save(SyncRegisteredPermissions $sync, AdminRoleAssignmentPolicy $assignment, ManageRoles $roles): void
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

        $data = $this->validate($roles->rules($this->editingId, 'name', 'selectedPermissions'));

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $permissions = array_values($data['selectedPermissions'] ?? []);
        if ($this->editingId === null) {
            $roles->create($actor, $data['name'], $permissions, 'selectedPermissions');
        } else {
            $roles->update($actor, $this->editingId, $data['name'], $permissions, 'selectedPermissions');
        }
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

        $deleted = $this->deleteUnusedRole($actor, $roleId);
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
            if (! $this->deleteUnusedRole($actor, (int) $role->id)) {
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

    public function render(AdminRegistrar $admin, AdminRoleAssignmentPolicy $assignment, PermissionGroups $groups): View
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
            'permissionGroups' => $groups->group($actor instanceof User
                ? array_filter(
                    $admin->permissions(),
                    fn ($label, $ability): bool => $actor->hasRole('owner', User::GUARD) || $actor->can($ability),
                    ARRAY_FILTER_USE_BOTH,
                )
                : []),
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

    private function deleteUnusedRole(User $actor, int $roleId): bool
    {
        return app(ManageRoles::class)->deleteUnused($actor, $roleId);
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
