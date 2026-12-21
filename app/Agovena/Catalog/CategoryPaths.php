<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Models\Category;
use App\Models\CategoryRedirect;
use Illuminate\Support\Facades\DB;

/**
 * Storefront paths of categories: `/categories/parent/child`.
 *
 * Every category stores its full path (`categories.path`), a cache of the parent chain that
 * this class keeps current whenever a slug or a parent changes, for the category and all its
 * subcategories. A path a category used before stays in `category_redirects`, so old links,
 * search results and e-mails answer with a 301 to the current path. Slugs stay unique across
 * the whole store, so the last segment of a path identifies the category on its own.
 */
final class CategoryPaths
{
    /** Chain length the walks follow at most; guards against cyclic data. */
    private const MAX_WALK = 16;

    /** The path for a category from its slug and its parent's stored path. */
    public function compute(Category $category): string
    {
        $segments = [(string) $category->slug];
        $seen = $category->exists ? [(int) $category->id => true] : [];
        // Slugs are unique, so a parent path that holds this category's own slug runs through it.
        $ownSlugs = array_values(array_unique(array_filter([(string) $category->slug, (string) $category->getOriginal('slug')])));
        $parentId = $category->parent_id;

        while ($parentId !== null && ! isset($seen[$parentId]) && count($segments) < self::MAX_WALK) {
            $parent = Category::query()->find($parentId, ['id', 'parent_id', 'slug', 'path']);
            if ($parent === null) {
                break;
            }
            if (filled($parent->path) && array_intersect(explode('/', (string) $parent->path), $ownSlugs) === []) {
                array_unshift($segments, (string) $parent->path);
                break;
            }
            array_unshift($segments, (string) $parent->slug);
            $seen[(int) $parent->id] = true;
            $parentId = $parent->parent_id;
        }

        return implode('/', $segments);
    }

    /**
     * After a category's path changed: remember the old one (and the old slug, which v0.1.0
     * links used on their own), move every subcategory along and drop history entries that are
     * current paths again.
     */
    public function moved(Category $category, ?string $oldPath, ?string $oldSlug): void
    {
        DB::transaction(function () use ($category, $oldPath, $oldSlug): void {
            $id = (int) $category->id;
            $current = [(string) $category->path];
            $this->remember($oldPath, $id);
            if ($oldSlug !== null && $oldSlug !== $category->slug) {
                $this->remember($oldSlug, $id);
            }

            $parentPaths = [$id => (string) $category->path];
            $seen = [$id => true];
            while ($parentPaths !== []) {
                $children = Category::query()
                    ->whereIn('parent_id', array_keys($parentPaths))
                    ->get(['id', 'parent_id', 'slug', 'path']);
                $next = [];
                foreach ($children as $child) {
                    $childId = (int) $child->id;
                    if (isset($seen[$childId])) {
                        continue;
                    }
                    $seen[$childId] = true;
                    $path = $parentPaths[(int) $child->parent_id].'/'.$child->slug;
                    if ($child->path !== $path) {
                        $this->remember($child->path, $childId);
                        Category::query()->whereKey($childId)->toBase()->update(['path' => $path]);
                    }
                    $current[] = $path;
                    $next[$childId] = $path;
                }
                $parentPaths = $next;
            }

            $this->claim($current);
        });
    }

    /** A new category takes its path: an old path that pointed elsewhere no longer applies. */
    public function created(Category $category): void
    {
        $this->claim([(string) $category->path]);
    }

    /** What a requested storefront path (without `/categories/`) leads to. */
    public function resolve(string $requested): CategoryPathResolution
    {
        $requested = trim($requested, '/');
        $segments = explode('/', $requested);
        if ($requested === '' || in_array('', $segments, true)) {
            return CategoryPathResolution::missing();
        }

        // Slugs are lower case; an upper-case link still finds its category (SQLite compares case-sensitively).
        $last = (string) end($segments);
        $category = Category::query()
            ->whereIn('slug', array_values(array_unique([$last, mb_strtolower($last)])))
            ->get()
            ->sortByDesc(fn (Category $candidate): bool => $candidate->slug === $last)
            ->first();
        if ($category !== null && $category->is_active) {
            $canonical = $category->canonicalPath();
            if ($canonical === $requested) {
                return CategoryPathResolution::found($category);
            }
            // The flat URL every category had up to v0.1.0, or another letter case.
            if (count($segments) === 1 || mb_strtolower($requested) === $canonical) {
                return CategoryPathResolution::redirect($category);
            }
        }

        $categoryId = CategoryRedirect::query()->where('path_hash', CategoryRedirect::hash($requested))->value('category_id');
        if ($categoryId !== null) {
            $target = Category::query()->whereKey($categoryId)->where('is_active', true)->first();
            if ($target !== null && $target->canonicalPath() !== $requested) {
                return CategoryPathResolution::redirect($target);
            }
        }

        return CategoryPathResolution::missing();
    }

    private function remember(?string $path, int $categoryId): void
    {
        if ($path === null || trim($path) === '') {
            return;
        }

        $now = now();
        CategoryRedirect::query()->upsert(
            [['category_id' => $categoryId, 'path_hash' => CategoryRedirect::hash($path), 'path' => $path, 'created_at' => $now, 'updated_at' => $now]],
            ['path_hash'],
            ['category_id', 'path', 'updated_at'],
        );
    }

    /** @param  list<string>  $paths */
    private function claim(array $paths): void
    {
        foreach (array_chunk($paths, 500) as $chunk) {
            CategoryRedirect::query()->whereIn('path_hash', array_map(CategoryRedirect::hash(...), $chunk))->delete();
        }
    }
}
