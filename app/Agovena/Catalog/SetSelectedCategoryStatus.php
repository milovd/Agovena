<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SetSelectedCategoryStatus
{
    public const MAX_SELECTION = 500;

    /**
     * @param  list<int>  $ids
     * @return array{updated: int, unchanged: int, skipped: int, failed: int}
     */
    public function handle(array $ids, bool $active): array
    {
        if (count($ids) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selectedCategoryIds' => __('admin.categories.bulk_limit')]);
        }

        $result = ['updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (array_unique($ids) as $id) {
            try {
                $outcome = DB::transaction(function () use ($id, $active): string {
                    $category = Category::query()->lockForUpdate()->find($id);
                    if ($category === null || Gate::denies('categories.update', $category)) {
                        return 'skipped';
                    }
                    if ($category->is_active === $active) {
                        return 'unchanged';
                    }
                    $category->update(['is_active' => $active]);

                    return 'updated';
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
