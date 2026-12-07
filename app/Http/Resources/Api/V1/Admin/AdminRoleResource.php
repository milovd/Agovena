<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
final class AdminRoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;
        $role->loadMissing('permissions');

        return [
            'id' => $role->id,
            'name' => $role->name,
            'is_owner' => $role->name === 'owner',
            'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            'users_count' => (int) $role->getAttribute('users_count'),
            'created_at' => $role->created_at?->toIso8601String(),
        ];
    }
}
