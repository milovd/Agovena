<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class StoreOrderRequest extends AdminApiRequest
{
    public const MAX_ITEMS = 100;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.options' => ['sometimes', 'array'],
            'shipping_same_as_billing' => ['sometimes', 'boolean'],
            'shipping_method_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'discount_code' => ['nullable', 'string', 'max:40'],
            'apply_credit' => ['sometimes', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], self::addressRules('billing', true), self::addressRules('shipping'));
    }

    /** @return array<string, list<string>> */
    public static function addressRules(string $prefix, bool $required = false): array
    {
        return [
            $prefix => [$required ? 'required' : 'nullable', 'array'],
            $prefix.'.name' => ['required_with:'.$prefix, 'string', 'max:255'],
            $prefix.'.line1' => ['required_with:'.$prefix, 'string', 'max:255'],
            $prefix.'.city' => ['required_with:'.$prefix, 'string', 'max:120'],
            $prefix.'.postal_code' => ['required_with:'.$prefix, 'string', 'max:20'],
            $prefix.'.country' => ['required_with:'.$prefix, 'string', 'size:2'],
            $prefix.'.company' => ['nullable', 'string', 'max:255'],
            $prefix.'.line2' => ['nullable', 'string', 'max:255'],
            $prefix.'.region' => ['nullable', 'string', 'max:120'],
            $prefix.'.phone' => ['nullable', 'string', 'max:40'],
        ];
    }
}
