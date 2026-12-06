<?php

declare(strict_types=1);

namespace App\Agovena\Api;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Shared list behaviour for the management API: validated pagination, a
 * whitelisted "sort" parameter ("-created_at" for descending) and a free-text
 * "q" search across the given columns.
 */
final class AdminListQuery
{
    public const MAX_PER_PAGE = 100;

    public const DEFAULT_PER_PAGE = 25;

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $searchColumns
     * @param  list<string>  $sortable
     * @return LengthAwarePaginator<int, TModel>
     */
    public static function paginate(
        Request $request,
        Builder $query,
        array $searchColumns,
        array $sortable,
        string $defaultSort = '-id',
    ): LengthAwarePaginator {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', 'max:60'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $term = trim((string) ($data['q'] ?? ''));
        if ($term !== '' && $searchColumns !== []) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(static function (Builder $nested) use ($searchColumns, $like): void {
                foreach ($searchColumns as $column) {
                    $nested->orWhere($column, 'like', $like);
                }
            });
        }

        $sort = (string) ($data['sort'] ?? $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        if (! in_array($column, $sortable, true)) {
            throw ValidationException::withMessages([
                'sort' => [__('validation.in', ['attribute' => 'sort'])],
            ]);
        }
        $query->orderBy($query->qualifyColumn($column), $direction);
        if ($column !== 'id') {
            $query->orderBy($query->qualifyColumn('id'), 'desc');
        }

        return $query
            ->paginate((int) ($data['per_page'] ?? self::DEFAULT_PER_PAGE))
            ->appends($request->query());
    }
}
