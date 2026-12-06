<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Content\MenuLinkTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $menu_id
 * @property int|null $parent_id
 * @property string $label Label in the store language.
 * @property array<string, array{label: string}>|null $translations Label per extra store language.
 * @property string $type
 * @property string|null $url
 * @property int|null $page_id
 * @property int|null $category_id
 * @property int $sort
 */
class MenuItem extends Model
{
    protected $fillable = [
        'menu_id',
        'parent_id',
        'label',
        'translations',
        'type',
        'url',
        'page_id',
        'category_id',
        'sort',
    ];

    /** Longest label the editor accepts, in the store language and in translations alike. */
    public const LABEL_MAX_LENGTH = 120;

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'translations' => 'array',
        ];
    }

    /** Label in the given (or current) language, else the label in the store language. */
    public function translatedLabel(?string $locale = null): string
    {
        $translated = $this->translation($locale ?? app()->getLocale());

        return $translated ?? (string) $this->label;
    }

    /** The stored translation for a language, or null when the item falls back to its base label. */
    public function translation(string $locale): ?string
    {
        $value = is_array($this->translations) ? ($this->translations[$locale]['label'] ?? null) : null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Cleans translations for storage: known store languages, only the label, no empty text.
     *
     * @return array<string, array{label: string}>|null
     */
    public static function normalizeTranslations(mixed $translations): ?array
    {
        $locales = array_keys((array) config('agovena.locales', []));
        $out = [];
        foreach (is_array($translations) ? $translations : [] as $locale => $fields) {
            if (! is_string($locale) || ! in_array($locale, $locales, true) || ! is_array($fields)) {
                continue;
            }
            $value = $fields['label'] ?? null;
            $text = is_string($value) ? mb_substr(trim($value), 0, self::LABEL_MAX_LENGTH) : '';
            if ($text !== '') {
                $out[$locale] = ['label' => $text];
            }
        }

        return $out === [] ? null : $out;
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'parent_id');
    }

    /** @return HasMany<MenuItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')->orderBy('sort');
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function resolvedUrl(): ?string
    {
        return match ($this->type) {
            'url' => MenuLinkTarget::isAllowed((string) $this->url) ? $this->url : null,
            'page' => $this->page?->isPublished()
                ? route('storefront.page', $this->page->slug)
                : null,
            'category' => $this->category?->is_active
                ? route('storefront.category', $this->category->slug)
                : null,
            default => null,
        };
    }
}
