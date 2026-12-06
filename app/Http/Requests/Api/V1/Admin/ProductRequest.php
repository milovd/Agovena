<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\ProductStatus;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Validation\Rule;

final class ProductRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : null;
        $creating = $productId === null;
        $required = $creating ? 'required' : 'sometimes';

        $currencyRule = Currency::query()->where('is_active', true)->exists()
            ? Rule::exists('currencies', 'code')->where('is_active', true)
            : 'size:3';

        return [
            'name' => [$required, 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($productId)],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($productId)],
            'description' => ['nullable', 'string', 'max:20000'],
            'translations' => ['sometimes', 'array'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.subtitle' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => ['nullable', 'string', 'max:20000'],
            'specifications' => ['sometimes', 'nullable', 'array', 'max:100'],
            'specifications.*.label' => ['required', 'string', 'max:120'],
            'specifications.*.value' => ['required', 'string', 'max:255'],
            'show_details' => ['sometimes', 'boolean'],
            'show_specifications' => ['sometimes', 'boolean'],
            'show_delivery_card' => ['sometimes', 'nullable', 'boolean'],
            'delivery_title' => ['nullable', 'string', 'max:120'],
            'delivery_text' => ['nullable', 'string', 'max:1000'],
            'show_returns_card' => ['sometimes', 'nullable', 'boolean'],
            'returns_title' => ['nullable', 'string', 'max:120'],
            'returns_text' => ['nullable', 'string', 'max:1000'],
            'status' => [$required, Rule::enum(ProductStatus::class)],
            'price_amount' => [$required, 'integer', 'min:0', 'max:4294967295'],
            'currency' => [$required, 'string', $currencyRule],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'currency_prices' => ['sometimes', 'array', 'max:50'],
            'currency_prices.*' => ['integer', 'min:0', 'max:4294967295'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim((string) $this->input('currency')))]);
        }
    }
}
