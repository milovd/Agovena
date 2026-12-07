<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Http\Resources\Api\V1\Admin\AdminSubscriptionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class SubscriptionsController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(SubscriptionStatus::class)],
            'customer_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer'],
        ]);

        $query = Subscription::query();
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        foreach (['customer_id', 'product_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, (int) $filters[$column]);
            }
        }

        return AdminSubscriptionResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'customer_name', 'customer_email'],
            ['id', 'number', 'status', 'next_billing_at', 'created_at'],
        ));
    }

    public function show(Subscription $subscription): AdminSubscriptionResource
    {
        return new AdminSubscriptionResource($subscription);
    }
}
