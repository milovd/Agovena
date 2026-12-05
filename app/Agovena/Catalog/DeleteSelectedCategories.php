<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Bulk counterpart of DeleteCategory: each category goes through the same domain action, so a
 * category that still has products or subcategories is kept instead of orphaning them.
 */
final class DeleteSelectedCategories
{
    public const MAX_SELECTION = 500;

    public function __construct(private readonly DeleteCategory $deleteCategory) {}

    /**
     * @param  list<int>  $ids
     * @return array{deleted: int, in_use: int, skipped: int, failed: int}
     */
    public function handle(array $ids): array
    {
        if (count($ids) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedCategoryIds' => __('admin.categories.bulk_limit')]);
        }

        $result = ['deleted' => 0, 'in_use' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (array_unique($ids) as $id) {
            try {
                $outcome = DB::transaction(function () use ($id): string {
                    $category = Category::query()->lockForUpdate()->find($id);
                    if ($category === null || Gate::denies('categories.delete', $category)) {
                        return 'skipped';
                    }
                    try {
                        $this->deleteCategory->handle($category);
                    } catch (ValidationException) {
                        return 'in_use';
                    }

                    return 'deleted';
                });
                $result[$outcome]++;
            } catch (Throwable $exception) {
                report($exception);
                $result['failed']++;
            }
        }

        return $result;
    }
}
