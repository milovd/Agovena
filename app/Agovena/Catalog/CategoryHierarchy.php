<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Models\Category;
use Illuminate\Validation\ValidationException;

/**
 * The parent rules for categories, shared by Admin, the API and the importers: no category
 * under itself or one of its own subcategories, and no tree deeper than Category::MAX_DEPTH.
 *
 * Works on one in-memory map of all parent links (categories are few), so it also copes with
 * older data that is deeper than the limit or, after a manual database edit, cyclic.
 */
final class CategoryHierarchy
{
    /** @var array<int, int|null>|null */
    private ?array $parents = null;

    /**
     * Throws a validation error under $field when $category may not move under $parentId. A
     * new category is passed as null or as an unsaved model.
     *
     * @throws ValidationException
     */
    public function assertParentAllowed(?Category $category, ?int $parentId, string $field = 'parent_id'): void
    {
        $message = $this->parentError($category, $parentId);
        if ($message !== null) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
    }

    /** The reason $category may not move under $parentId, or null when it may. */
    public function parentError(?Category $category, ?int $parentId): ?string
    {
        if ($parentId === null) {
            return null;
        }

        $this->parents = null;
        $parents = $this->parents();
        $id = $category?->exists ? (int) $category->id : null;
        if ($id !== null && ($parentId === $id || in_array($parentId, $this->descendantIds($id), true))) {
            return __('admin.categories.validation.cycle');
        }
        if (! array_key_exists($parentId, $parents)) {
            return null;
        }

        $height = $id === null ? 1 : $this->height($id);
        if ($this->depth($parentId) + $height > Category::MAX_DEPTH) {
            return __('admin.categories.validation.one_level');
        }

        return null;
    }

    /**
     * Categories $category may move under, with a label that shows their path of names.
     *
     * @return list<array{id: int, label: string}>
     */
    public function parentOptions(?Category $category): array
    {
        $categories = Category::query()->orderBy('name')->get(['id', 'parent_id', 'name']);
        $this->parents = null;
        $id = $category?->exists ? (int) $category->id : null;
        $height = $id === null ? 1 : $this->height($id);
        $excluded = $id === null ? [] : [$id, ...$this->descendantIds($id)];
        $names = $categories->pluck('name', 'id')->all();

        $options = [];
        foreach ($categories as $candidate) {
            $candidateId = (int) $candidate->id;
            if (in_array($candidateId, $excluded, true) || $this->depth($candidateId) + $height > Category::MAX_DEPTH) {
                continue;
            }
            $labels = array_map(static fn (int $node): string => (string) ($names[$node] ?? ''), $this->chain($candidateId));
            $options[] = ['id' => $candidateId, 'label' => implode(' / ', $labels)];
        }
        usort($options, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * The parent an imported category gets: $parentId, or its nearest ancestor that still leaves
     * room for one more level.
     */
    public function nearestAllowedParent(int $parentId): int
    {
        $this->parents = null;
        $chain = $this->chain($parentId);

        return $chain[min(count($chain), Category::MAX_DEPTH - 1) - 1] ?? $parentId;
    }

    /** Levels from the root down to $id, the root being level 1. */
    public function depth(int $id): int
    {
        return count($this->chain($id));
    }

    /**
     * Ids from the root down to $id.
     *
     * @return list<int>
     */
    private function chain(int $id): array
    {
        $parents = $this->parents();
        $chain = [];
        for ($node = $id; $node !== null && array_key_exists($node, $parents) && ! in_array($node, $chain, true); $node = $parents[$node]) {
            array_unshift($chain, $node);
        }

        return $chain;
    }

    /** Levels of the subtree that starts at $id, $id itself included. */
    private function height(int $id): int
    {
        $height = 1;
        $level = [$id];
        $seen = [$id => true];
        while (true) {
            $next = [];
            foreach ($this->parents() as $child => $parent) {
                if ($parent !== null && in_array($parent, $level, true) && ! isset($seen[$child])) {
                    $next[] = $child;
                    $seen[$child] = true;
                }
            }
            if ($next === []) {
                return $height;
            }
            $height++;
            $level = $next;
        }
    }

    /** @return list<int> */
    private function descendantIds(int $id): array
    {
        $found = [];
        $level = [$id];
        while ($level !== []) {
            $next = [];
            foreach ($this->parents() as $child => $parent) {
                if ($parent !== null && in_array($parent, $level, true) && $child !== $id && ! in_array($child, $found, true)) {
                    $next[] = $child;
                    $found[] = $child;
                }
            }
            $level = $next;
        }

        return $found;
    }

    /** @return array<int, int|null> */
    private function parents(): array
    {
        return $this->parents ??= Category::query()
            ->toBase()
            ->get(['id', 'parent_id'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => $row->parent_id === null ? null : (int) $row->parent_id])
            ->all();
    }
}
