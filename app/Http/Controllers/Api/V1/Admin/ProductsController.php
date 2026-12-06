<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Catalog\CreateProduct;
use App\Agovena\Catalog\DeleteProduct;
use App\Agovena\Catalog\SetProductStatus;
use App\Agovena\Catalog\SyncProductCurrencyPrices;
use App\Agovena\Catalog\UpdateProduct;
use App\Enums\ProductStatus;
use App\Http\Requests\Api\V1\Admin\ProductRequest;
use App\Http\Requests\Api\V1\Admin\ProductStatusRequest;
use App\Http\Resources\Api\V1\Admin\AdminProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ProductsController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ProductStatus::class)],
            'category_id' => ['nullable', 'integer'],
            'sku' => ['nullable', 'string', 'max:64'],
        ]);

        $query = Product::query()->with(['category', 'images', 'capabilities', 'currencyPrices']);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['category_id'] ?? null)) {
            $query->where('category_id', (int) $filters['category_id']);
        }
        if (filled($filters['sku'] ?? null)) {
            $query->where('sku', $filters['sku']);
        }

        return AdminProductResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'slug', 'sku'],
            ['id', 'name', 'slug', 'sku', 'status', 'price_amount', 'created_at', 'updated_at'],
        ));
    }

    public function show(Product $product): AdminProductResource
    {
        return new AdminProductResource($product);
    }

    public function store(
        ProductRequest $request,
        CreateProduct $create,
        SyncProductCurrencyPrices $syncPrices,
        AuditLogger $audit,
    ): JsonResponse {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data, $create, $syncPrices): Product {
            $product = $create->handle($this->productPayload($data));
            if (array_key_exists('currency_prices', $data)) {
                $syncPrices->handle($product, $this->currencyPrices($data['currency_prices']));
            }

            return $product;
        });

        $audit->log('product.created', $product, ['source' => 'api', 'name' => $product->name]);

        return (new AdminProductResource($product->refresh()))->response()->setStatusCode(201);
    }

    public function update(
        ProductRequest $request,
        Product $product,
        UpdateProduct $update,
        SyncProductCurrencyPrices $syncPrices,
        AuditLogger $audit,
    ): AdminProductResource {
        $data = $request->validated();
        $before = $product->only(['name', 'slug', 'sku', 'status', 'price_amount', 'currency', 'category_id']);

        $product = DB::transaction(function () use ($product, $data, $update, $syncPrices): Product {
            $payload = $this->productPayload(array_merge($this->currentPayload($product), $data));
            $updated = $update->handle($product, $payload);
            if (array_key_exists('currency_prices', $data)) {
                $syncPrices->handle($updated, $this->currencyPrices($data['currency_prices']));
            }

            return $updated;
        });

        $audit->logChange(
            'product.updated',
            $product,
            $before,
            $product->only(['name', 'slug', 'sku', 'status', 'price_amount', 'currency', 'category_id']),
            ['source' => 'api'],
        );

        return new AdminProductResource($product->refresh());
    }

    public function updateStatus(ProductStatusRequest $request, Product $product, SetProductStatus $setStatus): AdminProductResource
    {
        $setStatus->handle($product, (string) $request->validated('status'));

        return new AdminProductResource($product->refresh());
    }

    public function destroy(Product $product, DeleteProduct $delete, AuditLogger $audit): JsonResponse
    {
        $snapshot = ['id' => $product->id, 'name' => $product->name, 'slug' => $product->slug];
        $delete->handle($product);
        $audit->log('product.deleted', null, array_merge($snapshot, ['source' => 'api']));

        return response()->json(['ok' => true]);
    }

    /**
     * Normalise validated request data into the payload shape of CreateProduct / UpdateProduct.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     name: string,
     *     subtitle: string|null,
     *     slug: string|null,
     *     sku: string|null,
     *     description: string|null,
     *     translations?: array<string, array<string, string>>|null,
     *     specifications: list<array{label: string, value: string}>|null,
     *     show_details: bool,
     *     show_specifications: bool,
     *     show_delivery_card?: bool|null,
     *     delivery_title: string|null,
     *     delivery_text: string|null,
     *     show_returns_card?: bool|null,
     *     returns_title: string|null,
     *     returns_text: string|null,
     *     status: string,
     *     price_amount: int,
     *     currency: string,
     *     image_path?: string|null,
     *     category_id: int|null
     * }
     */
    private function productPayload(array $data): array
    {
        $payload = [
            'name' => (string) $data['name'],
            'subtitle' => $this->nullableString($data, 'subtitle'),
            'slug' => $this->nullableString($data, 'slug'),
            'sku' => $this->nullableString($data, 'sku'),
            'description' => $this->nullableString($data, 'description'),
            'specifications' => $this->specifications($data['specifications'] ?? null),
            'show_details' => (bool) ($data['show_details'] ?? true),
            'show_specifications' => (bool) ($data['show_specifications'] ?? true),
            'delivery_title' => $this->nullableString($data, 'delivery_title'),
            'delivery_text' => $this->nullableString($data, 'delivery_text'),
            'returns_title' => $this->nullableString($data, 'returns_title'),
            'returns_text' => $this->nullableString($data, 'returns_text'),
            'status' => (string) $data['status'],
            'price_amount' => (int) $data['price_amount'],
            'currency' => (string) $data['currency'],
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
        ];

        if (array_key_exists('translations', $data)) {
            $payload['translations'] = $this->translations($data['translations']);
        }
        if (array_key_exists('show_delivery_card', $data)) {
            $payload['show_delivery_card'] = $data['show_delivery_card'] === null ? null : (bool) $data['show_delivery_card'];
        }
        if (array_key_exists('show_returns_card', $data)) {
            $payload['show_returns_card'] = $data['show_returns_card'] === null ? null : (bool) $data['show_returns_card'];
        }
        if (array_key_exists('image_path', $data)) {
            $payload['image_path'] = $this->nullableString($data, 'image_path');
        }

        return $payload;
    }

    /** @param  array<string, mixed>  $data */
    private function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return $value === null ? null : (string) $value;
    }

    /** @return list<array{label: string, value: string}>|null */
    private function specifications(mixed $rows): ?array
    {
        if (! is_array($rows)) {
            return null;
        }

        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $out[] = [
                'label' => (string) ($row['label'] ?? ''),
                'value' => (string) ($row['value'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return array<string, array<string, string>>|null */
    private function translations(mixed $translations): ?array
    {
        if (! is_array($translations)) {
            return null;
        }

        $out = [];
        foreach ($translations as $locale => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            $out[(string) $locale] = [];
            foreach ($fields as $field => $value) {
                $out[(string) $locale][(string) $field] = (string) ($value ?? '');
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function currentPayload(Product $product): array
    {
        return [
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'description' => $product->description,
            'specifications' => $product->specifications,
            'translations' => $product->translations,
            'show_details' => $product->show_details,
            'show_specifications' => $product->show_specifications,
            'delivery_title' => $product->delivery_title,
            'delivery_text' => $product->delivery_text,
            'returns_title' => $product->returns_title,
            'returns_text' => $product->returns_text,
            'status' => $product->status->value,
            'price_amount' => $product->price_amount,
            'currency' => $product->currency,
            'category_id' => $product->category_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $prices
     * @return array<string, int>
     */
    private function currencyPrices(array $prices): array
    {
        $out = [];
        foreach ($prices as $code => $amount) {
            $out[strtoupper((string) $code)] = (int) $amount;
        }

        return $out;
    }
}
