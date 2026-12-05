<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Customers;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Admin\AdminRoleAssignmentPolicy;
use App\Agovena\Customer\DeleteSelectedCustomers;
use App\Agovena\Permissions\SyncRegisteredPermissions;
use App\Agovena\Privacy\AnonymizeCustomer;
use App\Enums\OrderStatus;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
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

    public string $search = '';

    public string $status = '';

    public bool $showUserForm = false;

    public string $userName = '';

    public string $userEmail = '';

    public string $userPassword = '';

    public string $userRole = 'owner';

    /** @var array<int, mixed> */
    public array $selectedCustomerIds = [];

    /** @var array{deleted: int, kept: int, skipped: int, failed: int}|null */
    #[Locked]
    public ?array $bulkDeleteResult = null;

    public function mount(): void
    {
        $this->authorize('customers.view');
    }

    public function updatedSearch(): void
    {
        $this->selectedCustomerIds = [];
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->selectedCustomerIds = [];
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = '';
        $this->selectedCustomerIds = [];
        $this->resetPage();
    }

    public function updatedPaginators(): void
    {
        $this->selectedCustomerIds = [];
    }

    public function selectCurrentPage(): void
    {
        $this->authorize('customers.manage');
        $visibleIds = $this->visibleCustomers()->getCollection()->pluck('id')->all();
        $selectedIds = array_map(static fn (mixed $id): string => is_int($id) || is_string($id) ? (string) $id : '', $this->selectedCustomerIds);
        $allSelected = $visibleIds !== [] && collect($visibleIds)->every(static fn (int $id): bool => in_array((string) $id, $selectedIds, true));
        $this->selectedCustomerIds = $allSelected ? [] : $visibleIds;
    }

    public function bulkDeleteCustomers(DeleteSelectedCustomers $deleteSelected): void
    {
        $this->authorize('customers.manage');
        [$requested, $ids] = $this->selectionOnCurrentPage();

        // The selection stays while the password modal is open, so the confirmed retry
        // anonymizes exactly what the merchant selected.
        if (! $this->requireRecentPassword('bulkDeleteCustomers')) {
            return;
        }

        $result = $deleteSelected->handle($ids, $this->actor());
        $result['skipped'] += count($requested) - count($ids);
        $this->selectedCustomerIds = [];
        $this->bulkDeleteResult = $result;
        if ($result['deleted'] > 0) {
            $this->resetPage();
        }
    }

    public function createUser(AdminRoleAssignmentPolicy $rolePolicy): void
    {
        $this->authorize('users.create');
        $this->resetUserForm();
        $firstRole = $rolePolicy->grantableRoles($this->actor())->first();
        $this->userRole = $firstRole instanceof Role ? $firstRole->name : '';
        $this->showUserForm = true;
    }

    public function saveUser(AdminRoleAssignmentPolicy $rolePolicy, SyncRegisteredPermissions $sync): void
    {
        $this->authorize('users.create');

        if (! $this->requireRecentPassword('saveUser')) {
            return;
        }

        $sync();
        $roleNames = $rolePolicy->grantableRoles($this->actor())->pluck('name')->all();

        $data = $this->validate([
            'userName' => ['required', 'string', 'max:255'],
            'userEmail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'userPassword' => ['required', 'string', Password::defaults()],
            'userRole' => ['required', 'string', Rule::in($roleNames)],
        ]);

        $role = Role::query()
            ->where('guard_name', User::GUARD)
            ->where('name', $data['userRole'])
            ->with('permissions')
            ->firstOrFail();
        $rolePolicy->assertCanGrantRole($this->actor(), $role, 'userRole');

        $user = User::query()->create([
            'name' => $data['userName'],
            'email' => $data['userEmail'],
            'password' => $data['userPassword'],
            'email_verified_at' => now(),
        ]);
        $user->syncRoles([$data['userRole']]);

        session()->flash('status', __('admin.customers.user_created'));
        $this->resetUserForm();
        $this->resetPage();
    }

    public function cancelUser(): void
    {
        $this->resetUserForm();
    }

    public function deleteCustomer(int $customerId, AnonymizeCustomer $anonymize): void
    {
        $this->authorize('customers.manage');

        if (! $this->requireRecentPassword('delete', ['customerId' => $customerId])) {
            return;
        }

        $customer = Customer::query()->findOrFail($customerId);
        if ($customer->anonymized_at !== null) {
            return;
        }

        $anonymize->handle($customer);
        session()->flash('status', __('admin.customers.deleted'));
        $this->resetPage();
    }

    public function render(AdminRegistrar $admin, AdminRoleAssignmentPolicy $rolePolicy)
    {
        $this->authorize('customers.view');

        return view('livewire.admin.customers.index', [
            'customers' => $this->visibleCustomers(),
            'roles' => $rolePolicy->grantableRoles($this->actor()),
        ])->layout('layouts.admin', [
            'title' => __('admin.customers.title'),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    private function visibleCustomers(): LengthAwarePaginator
    {
        return Customer::query()
            ->with(['user.roles', 'creditAccount'])
            ->withCount('orders')
            ->withSum([
                'orders as paid_orders_total' => fn ($query) => $query->where('status', OrderStatus::Paid),
            ], 'total_amount')
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $query->where(function ($nested) use ($term): void {
                    $nested->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($this->status === 'anonymized', fn ($query) => $query->whereNotNull('anonymized_at'))
            ->when($this->status === 'deletion', fn ($query) => $query->whereNotNull('deletion_requested_at')->whereNull('anonymized_at'))
            ->when($this->status === 'active', fn ($query) => $query->whereNull('anonymized_at')->whereNull('deletion_requested_at'))
            ->latest('id')
            ->paginate(20);
    }

    /**
     * The requested ids (deduplicated strings) and the ones really on the current, filtered
     * page; anything else in the browser state is ignored and counted as skipped.
     *
     * @return array{0: list<string>, 1: list<int>}
     */
    private function selectionOnCurrentPage(): array
    {
        // Check the raw count before deduplicating hostile Livewire state.
        if (count($this->selectedCustomerIds) > DeleteSelectedCustomers::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedCustomerIds' => __('admin.customers.bulk_limit')]);
        }
        $requested = array_values(array_unique(array_map(
            static fn (mixed $id): string => is_int($id) || is_string($id) ? (string) $id : '',
            $this->selectedCustomerIds,
        )));
        if ($requested === [] || $requested === ['']) {
            throw ValidationException::withMessages(['selectedCustomerIds' => __('admin.customers.bulk_empty')]);
        }
        $visibleIds = $this->visibleCustomers()->getCollection()->pluck('id')->all();
        $ids = array_values(array_filter($visibleIds, static fn (int $id): bool => in_array((string) $id, $requested, true)));

        return [$requested, $ids];
    }

    private function resetUserForm(): void
    {
        $this->showUserForm = false;
        $this->userName = '';
        $this->userEmail = '';
        $this->userPassword = '';
        $this->userRole = 'owner';
        $this->resetValidation();
    }

    private function actor(): User
    {
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        return $actor;
    }
}
