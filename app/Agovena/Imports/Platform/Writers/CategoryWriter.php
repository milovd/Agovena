<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Catalog\CategoryHierarchy;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Models\Category;
use App\Models\Product;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Categories arrive inactive: the merchant reviews the imported catalog before it is shown.
 * A source tree deeper than Category::MAX_DEPTH is folded: such a category goes under its
 * nearest ancestor that leaves room, with a warning in the report.
 */
final class CategoryWriter implements RecordWriter
{
    public function entity(): string
    {
        return 'category';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $name = RecordValues::string($record->data, 'name', 'Category name');
        $parentId = null;
        $warnings = [];
        if ($context->references->filled($record->data['parent'] ?? null)) {
            [, $parentId] = $context->references->require('category', $record->data['parent']);
            $allowed = app(CategoryHierarchy::class)->nearestAllowedParent((int) $parentId);
            if ($allowed !== (int) $parentId) {
                $parentId = $allowed;
                $warnings[] = 'category_too_deep';
            }
        }

        $category = Category::query()->create([
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => self::uniqueSlug('categories', $name),
            'description' => RecordValues::optionalString($record->data, 'description', 65535),
            'is_active' => false,
        ]);

        return new WrittenRecord(Category::class, (int) $category->id, warnings: $warnings);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $category = Category::query()->find($modelId);
        if ($category === null) {
            return;
        }
        if (! RecordValues::unchangedSince($category, $importedAt)
            || Product::query()->where('category_id', $category->id)->exists()
            || Category::query()->where('parent_id', $category->id)->exists()) {
            RecordValues::refuse('Category '.$category->name);
        }
        $category->delete();
    }

    /** A slug unique in $table, derived from $name, with a numeric suffix when taken. */
    public static function uniqueSlug(string $table, string $name): string
    {
        $base = Str::limit(Str::slug($name), 180, '');
        if ($base === '') {
            throw new InvalidArgumentException('The name cannot produce a safe slug.');
        }
        $slug = $base;
        $suffix = 2;
        while (DB::table($table)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
