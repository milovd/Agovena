<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Media\PublicMedia;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
final class AdminCategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Category $category */
        $category = $this->resource;

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'path' => $category->canonicalPath(),
            'description' => $category->description,
            'parent_id' => $category->parent_id,
            'is_active' => $category->is_active,
            'image' => PublicMedia::url($category->image_path),
            'products_count' => (int) ($category->products_count ?? $category->products()->count()),
            'created_at' => $category->created_at?->toIso8601String(),
            'updated_at' => $category->updated_at?->toIso8601String(),
        ];
    }
}
