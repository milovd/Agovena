<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Agovena\Audit\AuditLogger;
use App\Models\Category;
use Illuminate\Validation\ValidationException;

/**
 * Changes a category name in one language. The store language edits the base name; another
 * language stores a translation, and an empty text removes it so the base name shows again.
 */
final class RenameCategory
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Category $category, string $locale, string $name, string $baseLocale, string $source = 'admin'): Category
    {
        $name = trim($name);
        if ($locale === $baseLocale && $name === '') {
            throw ValidationException::withMessages(['name' => __('validation.required', ['attribute' => 'name'])]);
        }
        if (mb_strlen($name) > Category::NAME_MAX_LENGTH) {
            throw ValidationException::withMessages(['name' => __('validation.max.string', ['attribute' => 'name', 'max' => Category::NAME_MAX_LENGTH])]);
        }

        $before = $category->only(['name', 'translations']);
        if ($locale === $baseLocale) {
            $category->name = $name;
        } else {
            $translations = is_array($category->translations) ? $category->translations : [];
            $translations[$locale] = ['name' => $name];
            $category->translations = Category::normalizeTranslations($translations);
        }
        if (! $category->isDirty()) {
            return $category;
        }
        $category->save();
        $this->audit->logChange('category.updated', $category, $before, $category->only(['name', 'translations']), ['source' => $source]);

        return $category;
    }
}
