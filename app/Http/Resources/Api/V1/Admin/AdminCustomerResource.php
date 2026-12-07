<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
final class AdminCustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Customer $customer */
        $customer = $this->resource;
        $customer->loadMissing('user');

        return [
            'id' => $customer->id,
            'user_id' => $customer->user_id,
            'name' => $customer->name,
            'email' => $customer->email,
            'email_verified_at' => $customer->user?->email_verified_at?->toIso8601String(),
            'two_factor_enabled' => $customer->user?->hasTwoFactorEnabled() ?? false,
            'anonymized_at' => $customer->anonymized_at?->toIso8601String(),
            'deletion_requested_at' => $customer->deletion_requested_at?->toIso8601String(),
            'orders_count' => (int) ($customer->orders_count ?? $customer->orders()->count()),
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ];
    }
}
