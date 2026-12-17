<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Admin\StaffAccountGuard;
use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Customer\UpdateCustomerProfile;
use App\Events\CustomerRegistered;
use App\Http\Requests\Api\V1\Admin\StoreCustomerRequest;
use App\Http\Requests\Api\V1\Admin\UpdateCustomerRequest;
use App\Http\Resources\Api\V1\Admin\AdminCustomerResource;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomersController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'anonymized'])],
            'email' => ['nullable', 'string', 'max:255'],
        ]);

        $query = Customer::query()->with('user')->withCount('orders');
        if (($filters['status'] ?? null) === 'anonymized') {
            $query->whereHas('user', static fn ($q) => $q->whereNotNull('anonymized_at'));
        } elseif (($filters['status'] ?? null) === 'active') {
            $query->whereHas('user', static fn ($q) => $q->whereNull('anonymized_at'));
        }
        if (filled($filters['email'] ?? null)) {
            $query->where('email', mb_strtolower((string) $filters['email']));
        }

        return AdminCustomerResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'email'],
            ['id', 'name', 'email', 'created_at', 'updated_at'],
        ));
    }

    public function show(Customer $customer): AdminCustomerResource
    {
        return new AdminCustomerResource($customer->load('user')->loadCount('orders'));
    }

    public function store(StoreCustomerRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        $customer = DB::transaction(static function () use ($data): Customer {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower((string) $data['email']),
                'password' => filled($data['password'] ?? null) ? $data['password'] : Str::password(32),
            ]);
            if (($data['email_verified'] ?? true) !== false) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user->ensureCustomer();
        });

        $audit->log('customer.created', $customer, ['source' => 'api', 'email' => $customer->email]);
        CustomerRegistered::dispatch($customer, 'api');

        return (new AdminCustomerResource($customer->load('user')->loadCount('orders')))->response()->setStatusCode(201);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, UpdateCustomerProfile $update, AuditLogger $audit, StaffAccountGuard $accounts): AdminCustomerResource
    {
        if ($customer->anonymized_at !== null) {
            throw ValidationException::withMessages([
                'customer' => [__('api.customers.anonymized')],
            ]);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $accounts->assertCanManage($actor, $customer);

        $data = $request->validated();
        $before = ['name' => $customer->name, 'email' => $customer->email];
        $customer = $update->handle($customer, [
            'name' => (string) ($data['name'] ?? $customer->name),
            'email' => (string) ($data['email'] ?? $customer->email),
        ]);
        $audit->logChange('customer.profile_updated', $customer, $before, ['name' => $customer->name, 'email' => $customer->email], ['source' => 'api']);

        return new AdminCustomerResource($customer->load('user')->loadCount('orders'));
    }
}
