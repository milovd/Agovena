<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Media\PublicMedia;
use App\Models\Product;
use App\Support\MoneyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
final class AdminProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;
        $product->loadMissing(['category', 'images', 'capabilities', 'currencyPrices']);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'status' => $product->status->value,
            'description' => $product->description,
            'translations' => $product->translations ?? [],
            'specifications' => $product->specifications ?? [],
            'show_details' => $product->show_details,
            'show_specifications' => $product->show_specifications,
            'show_delivery_card' => $product->show_delivery_card,
            'delivery_title' => $product->delivery_title,
            'delivery_text' => $product->delivery_text,
            'show_returns_card' => $product->show_returns_card,
            'returns_title' => $product->returns_title,
            'returns_text' => $product->returns_text,
            'price' => [
                'amount' => $product->price_amount,
                'currency' => $product->currency,
                'formatted' => MoneyFormatter::format($product->price_amount, $product->currency),
            ],
            'currency_prices' => $product->currencyPrices->map(static fn ($price): array => [
                'currency' => $price->currency,
                'amount' => $price->price_amount,
            ])->values()->all(),
            'category' => $product->category === null ? null : [
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => $product->category->slug,
                'path' => $product->category->canonicalPath(),
            ],
            'images' => $product->images
                ->map(static fn ($image): ?string => PublicMedia::url($image->path))
                ->filter()
                ->values()
                ->all(),
            'gallery' => $product->images
                ->map(static fn ($image): array => [
                    'id' => $image->id,
                    'url' => PublicMedia::url($image->path),
                    'sort' => $image->sort,
                    'is_primary' => $image->path === $product->image_path,
                ])
                ->values()
                ->all(),
            'capabilities' => $product->capabilities->pluck('capability')->values()->all(),
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
