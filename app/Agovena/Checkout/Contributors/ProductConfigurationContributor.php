<?php

declare(strict_types=1);

namespace App\Agovena\Checkout\Contributors;

use App\Agovena\Cart\CartLine;
use App\Agovena\Cart\CartService;
use App\Agovena\Catalog\Options\ProductOptionValidator;
use App\Agovena\Checkout\CartRequirement;
use App\Agovena\Checkout\CartRequirementContributor;
use App\Models\Product;

final class ProductConfigurationContributor implements CartRequirementContributor
{
    public function __construct(
        private readonly ProductOptionValidator $options,
    ) {}

    public function contribute(CartService $cart): array
    {
        $lines = $cart->lines();
        $products = Product::query()
            ->with('activePurchaseOptions')
            ->whereKey(array_values(array_unique(array_map(static fn (CartLine $line): int => $line->productId, $lines))))
            ->get()
            ->keyBy('id');

        foreach ($lines as $line) {
            $product = $products->get($line->productId);
            if ($product === null) {
                continue;
            }
            if ($this->options->hasRequiredUnfilled($product, $line->selections)) {
                return [CartRequirement::ProductConfiguration];
            }
        }

        return [];
    }
}
