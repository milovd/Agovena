<?php

declare(strict_types=1);

namespace App\Agovena\Catalog;

use App\Agovena\Catalog\Capabilities\ProductCapabilityRegistry;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

final class ListStorefrontCategories
{
    public function __construct(
        private readonly ProductCapabilityRegistry $capabilities,
    ) {}

    /**
     * @return Collection<int, Category>
     */
    public function handle(bool $onlyWithProducts = false, bool $rootsOnly = true): Collection
    {
        // The counts follow the same visibility rule as the product pages and listings.
        $visible = fn ($q) => $this->capabilities->constrainToAvailable($q->active());

        $query = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => $visible])
            ->orderBy('name');

        if ($rootsOnly) {
            $query
                ->whereNull('parent_id')
                ->with([
                    'children' => fn ($q) => $q
                        ->where('is_active', true)
                        ->withCount(['products' => $visible])
                        ->orderBy('name'),
                ]);
        }

        $categories = $query->get();

        if ($onlyWithProducts) {
            return $categories
                ->filter(function (Category $category): bool {
                    $own = (int) ($category->products_count ?? 0);
                    $child = $category->relationLoaded('children')
                        ? (int) $category->children->sum('products_count')
                        : 0;

                    return ($own + $child) > 0;
                })
                ->values();
        }

        return $categories;
    }
}
