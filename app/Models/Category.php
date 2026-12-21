<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Catalog\CategoryPaths;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, array{name: string}>|null $translations Name per extra store language.
 * @property string|null $path Full storefront path (`parent/child`), kept current by CategoryPaths.
 */
#[Fillable(['parent_id', 'name', 'translations', 'slug', 'description', 'image_path', 'is_active'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** Longest name the Admin accepts, in the store language and in translations alike. */
    public const NAME_MAX_LENGTH = 255;

    /**
     * Levels a category tree may have: a category and one level of subcategories, the depth the
     * Default Theme menu shows. Admin, the API and importers refuse or flatten deeper nesting.
     */
    public const MAX_DEPTH = 2;

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            if (! $category->exists || $category->isDirty(['slug', 'parent_id']) || blank($category->path)) {
                $category->path = app(CategoryPaths::class)->compute($category);
            }
        });

        static::created(function (Category $category): void {
            app(CategoryPaths::class)->created($category);
        });

        // Fired before the original values are synced, so getOriginal() still holds the old path.
        static::updated(function (Category $category): void {
            if ($category->wasChanged('path')) {
                $old = $category->getOriginal('path');
                $oldSlug = $category->getOriginal('slug');
                app(CategoryPaths::class)->moved($category, is_string($old) ? $old : null, is_string($oldSlug) ? $oldSlug : null);
            }
        });
    }

    /** The storefront path without `/categories/`, e.g. `clothing/shirts`. */
    public function canonicalPath(): string
    {
        return filled($this->path) ? (string) $this->path : app(CategoryPaths::class)->compute($this);
    }

    /** The category page URL, with the full parent path. */
    public function url(): string
    {
        return route('storefront.category', $this->canonicalPath());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'parent_id' => 'integer',
            'translations' => 'array',
        ];
    }

    /** Name in the visitor language, else the name in the store language. */
    public function localizedName(?string $locale = null): string
    {
        return $this->translation($locale ?? app()->getLocale()) ?? (string) $this->name;
    }

    /** The stored translation for a language, or null when the category uses its base name. */
    public function translation(string $locale): ?string
    {
        $value = is_array($this->translations) ? ($this->translations[$locale]['name'] ?? null) : null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Cleans translations for storage: known store languages, only the name, no empty text.
     *
     * @return array<string, array{name: string}>|null
     */
    public static function normalizeTranslations(mixed $translations): ?array
    {
        $locales = array_keys((array) config('agovena.locales', []));
        $out = [];
        foreach (is_array($translations) ? $translations : [] as $locale => $fields) {
            if (! is_string($locale) || ! in_array($locale, $locales, true) || ! is_array($fields)) {
                continue;
            }
            $value = $fields['name'] ?? null;
            $text = is_string($value) ? mb_substr(trim($value), 0, self::NAME_MAX_LENGTH) : '';
            if ($text !== '') {
                $out[$locale] = ['name' => $text];
            }
        }

        return $out === [] ? null : $out;
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('name');
    }

    /** @return HasMany<CategoryRedirect, $this> */
    public function redirects(): HasMany
    {
        return $this->hasMany(CategoryRedirect::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
