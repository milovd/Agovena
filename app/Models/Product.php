<?php

declare(strict_types=1);

namespace App\Models;

use App\Agovena\Money\Money;
use App\Enums\ProductStatus;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Generic sellable product. Capabilities are attached via product_capabilities (composable).
 * Variants/SKUs remain separate from configurable purchase options.
 *
 * @property int $id
 * @property string $name
 * @property string|null $subtitle
 * @property string $slug
 * @property string|null $sku
 * @property string|null $description
 * @property array<string, array<string, string>>|null $translations Name, subtitle and description per extra language.
 * @property array<int, array{label: string, value: string}>|null $specifications
 * @property bool $show_details
 * @property bool $show_specifications
 * @property bool|null $show_delivery_card
 * @property string|null $delivery_title
 * @property string|null $delivery_text
 * @property bool|null $show_returns_card
 * @property string|null $returns_title
 * @property string|null $returns_text
 * @property ProductStatus $status
 * @property int $price_amount
 * @property string $currency
 * @property string|null $image_path
 * @property int|null $category_id
 * @property-read Collection<int, ProductCapability> $capabilities
 * @property-read Collection<int, ProductCurrencyPrice> $currencyPrices
 */
#[Fillable([
    'name',
    'subtitle',
    'slug',
    'sku',
    'description',
    'translations',
    'specifications',
    'show_details',
    'show_specifications',
    'show_delivery_card',
    'delivery_title',
    'delivery_text',
    'show_returns_card',
    'returns_title',
    'returns_text',
    'status',
    'price_amount',
    'currency',
    'image_path',
    'category_id',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'price_amount' => 'integer',
            'specifications' => 'array',
            'translations' => 'array',
            'show_details' => 'boolean',
            'show_specifications' => 'boolean',
            'show_delivery_card' => 'boolean',
            'show_returns_card' => 'boolean',
        ];
    }

    /** Fields a merchant can translate per store language. */
    public const TRANSLATABLE = ['name', 'subtitle', 'description'];

    /** Name in the visitor language, else the store language. */
    public function localizedName(?string $locale = null): string
    {
        return (string) $this->localized('name', $locale);
    }

    public function localizedSubtitle(?string $locale = null): ?string
    {
        return $this->localized('subtitle', $locale);
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        return $this->localized('description', $locale);
    }

    /** A translated field, falling back to the value in the store language when not translated. */
    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $translated = is_array($this->translations) ? ($this->translations[$locale][$field] ?? null) : null;
        if (in_array($field, self::TRANSLATABLE, true) && is_string($translated) && trim($translated) !== '') {
            return $translated;
        }
        $value = $this->getAttribute($field);

        return $value === null ? null : (string) $value;
    }

    /**
     * Cleans translations for storage: known store languages, translatable fields, no empty text.
     *
     * @return array<string, array<string, string>>|null
     */
    public static function normalizeTranslations(mixed $translations): ?array
    {
        $locales = array_keys((array) config('agovena.locales', []));
        $limits = ['name' => 255, 'subtitle' => 255, 'description' => 20000];
        $out = [];
        foreach (is_array($translations) ? $translations : [] as $locale => $fields) {
            if (! is_string($locale) || ! in_array($locale, $locales, true) || ! is_array($fields)) {
                continue;
            }
            foreach ($limits as $field => $limit) {
                $value = $fields[$field] ?? null;
                $text = is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
                if ($text !== '') {
                    $out[$locale][$field] = $text;
                }
            }
        }

        return $out === [] ? null : $out;
    }

    public function money(): Money
    {
        return Money::of($this->price_amount, $this->currency);
    }

    public function isPurchasable(): bool
    {
        return $this->status->isPurchasable();
    }

    public function isReferencedByOrders(): bool
    {
        return $this->orderItems()->exists();
    }

    /** @param Builder<Product> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort');
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<ProductCapability, $this> */
    public function capabilities(): HasMany
    {
        return $this->hasMany(ProductCapability::class);
    }

    /** @return HasMany<ProductOption, $this> */
    public function purchaseOptions(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Active purchase options with only their active choices, in display order: the set a cart
     * line is validated and priced against. Eager load it where many products are priced at once.
     *
     * @return HasMany<ProductOption, $this>
     */
    public function activePurchaseOptions(): HasMany
    {
        return $this->hasMany(ProductOption::class)
            ->where('is_active', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->with(['choices' => function ($query): void {
                $query->where('is_active', true)->orderBy('sort')->orderBy('id');
            }]);
    }

    /** @return HasMany<ProductCurrencyPrice, $this> */
    public function currencyPrices(): HasMany
    {
        return $this->hasMany(ProductCurrencyPrice::class);
    }

    /**
     * True when a capability's stored config cannot be read (for example after an APP_KEY
     * change). The storefront hides such a product; Admin flags it.
     */
    public function hasUnreadableCapabilityConfig(): bool
    {
        $this->loadMissing('capabilities');

        return $this->capabilities->contains(
            static fn (ProductCapability $row): bool => $row->hasCorruptConfig(),
        );
    }

    public function hasCapability(string $capability): bool
    {
        if ($this->relationLoaded('capabilities')) {
            return $this->capabilities->contains(
                static fn (ProductCapability $row): bool => $row->capability === $capability,
            );
        }

        return $this->capabilities()->where('capability', $capability)->exists();
    }

    public function capability(string $capability): ?ProductCapability
    {
        if ($this->relationLoaded('capabilities')) {
            return $this->capabilities->first(
                static fn (ProductCapability $row): bool => $row->capability === $capability,
            );
        }

        return $this->capabilities()->where('capability', $capability)->first();
    }

    /**
     * Spec groups for storefront Details tab (overview + merchant specifications).
     *
     * @return list<array{title: string, rows: list<array{label: string, value: string}>}>
     */
    public function specificationGroups(): array
    {
        $sku = filled($this->sku)
            ? (string) $this->sku
            : strtoupper(str_replace('-', ' ', $this->slug));

        $overview = array_values(array_filter([
            $this->category
                ? ['label' => (string) __('storefront.product.spec_category'), 'value' => $this->category->name]
                : null,
            ['label' => (string) __('storefront.product.spec_sku'), 'value' => $sku],
            ['label' => (string) __('storefront.product.spec_currency'), 'value' => strtoupper($this->currency)],
            [
                'label' => (string) __('storefront.product.spec_availability'),
                'value' => (string) ($this->status->value === 'active'
                    ? __('storefront.product.spec_available')
                    : __('storefront.product.spec_unavailable')),
            ],
        ]));

        $groups = [
            [
                'title' => (string) __('storefront.product.spec_overview'),
                'rows' => $overview,
            ],
        ];

        /** @var list<array{label?: mixed, value?: mixed}> $specs */
        $specs = is_array($this->specifications) ? $this->specifications : [];
        $rows = [];
        foreach ($specs as $row) {
            $label = isset($row['label']) ? trim((string) $row['label']) : '';
            $value = isset($row['value']) ? trim((string) $row['value']) : '';
            if ($label === '' || $value === '') {
                continue;
            }
            $rows[] = ['label' => $label, 'value' => $value];
        }

        if ($rows !== []) {
            $groups[] = [
                'title' => (string) __('storefront.product.spec_specifications'),
                'rows' => $rows,
            ];
        }

        return $groups;
    }
}
