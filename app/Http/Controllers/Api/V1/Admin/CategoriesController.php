<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Catalog\DeleteCategory;
use App\Http\Requests\Api\V1\Admin\CategoryRequest;
use App\Http\Resources\Api\V1\Admin\AdminCategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CategoriesController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $query = Category::query()->withCount('products');
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }
        if (array_key_exists('parent_id', $filters) && $filters['parent_id'] !== null) {
            $query->where('parent_id', (int) $filters['parent_id']);
        }

        return AdminCategoryResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'slug'],
            ['id', 'name', 'slug', 'is_active', 'created_at', 'updated_at'],
            'name',
        ));
    }

    public function show(Category $category): AdminCategoryResource
    {
        return new AdminCategoryResource($category->loadCount('products'));
    }

    public function store(CategoryRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $this->assertParentIsTopLevel($data['parent_id'] ?? null);

        $category = Category::query()->create([
            'name' => $data['name'],
            'slug' => filled($data['slug'] ?? null) ? Str::slug((string) $data['slug']) : Str::slug((string) $data['name']),
            'description' => $data['description'] ?? null,
            'parent_id' => $data['parent_id'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'image_path' => null,
        ]);
        $audit->log('category.created', $category, ['source' => 'api', 'name' => $category->name]);

        return (new AdminCategoryResource($category->loadCount('products')))->response()->setStatusCode(201);
    }

    public function update(CategoryRequest $request, Category $category, AuditLogger $audit): AdminCategoryResource
    {
        $data = $request->validated();
        if (array_key_exists('parent_id', $data)) {
            $this->assertParentIsTopLevel($data['parent_id']);
            if ($data['parent_id'] !== null && $category->children()->exists()) {
                throw ValidationException::withMessages([
                    'parent_id' => [__('admin.categories.validation.one_level')],
                ]);
            }
        }

        $before = $category->only(['name', 'slug', 'description', 'parent_id', 'is_active']);
        $payload = array_intersect_key($data, array_flip(['name', 'slug', 'description', 'parent_id', 'is_active']));
        if (array_key_exists('slug', $payload)) {
            $payload['slug'] = filled($payload['slug']) ? Str::slug((string) $payload['slug']) : Str::slug((string) ($payload['name'] ?? $category->name));
        }
        $category->fill($payload)->save();
        $audit->logChange('category.updated', $category, $before, $category->only(['name', 'slug', 'description', 'parent_id', 'is_active']), ['source' => 'api']);

        return new AdminCategoryResource($category->refresh()->loadCount('products'));
    }

    public function destroy(Category $category, DeleteCategory $delete, AuditLogger $audit): JsonResponse
    {
        $snapshot = ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug];
        $delete->handle($category);
        $audit->log('category.deleted', null, array_merge($snapshot, ['source' => 'api']));

        return response()->json(['ok' => true]);
    }

    private function assertParentIsTopLevel(mixed $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = Category::query()->find((int) $parentId);
        if ($parent?->parent_id !== null) {
            throw ValidationException::withMessages([
                'parent_id' => [__('admin.categories.validation.one_level')],
            ]);
        }
    }
}
