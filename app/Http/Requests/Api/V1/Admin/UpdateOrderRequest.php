<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

/**
 * Mirrors the inline order editor in Admin (OrderDetailsForm and the line editor).
 */
final class UpdateOrderRequest extends AdminApiRequest
{
    public const ADDRESS_FIELDS = ['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'customer_name' => ['sometimes', 'required', 'string', 'max:255'],
            'customer_email' => ['sometimes', 'required', 'email', 'max:255'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'shipping_same_as_billing' => ['sometimes', 'boolean'],
            'lines' => ['sometimes', 'array', 'min:1', 'max:'.StoreOrderRequest::MAX_ITEMS],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'lines.*.unit_amount' => ['required', 'integer', 'min:0'],
        ];
        foreach (['billing', 'shipping'] as $type) {
            $rules[$type] = ['sometimes', 'array'];
            $rules[$type.'.name'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.company'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.line1'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.line2'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.city'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.region'] = ['nullable', 'string', 'max:255'];
            $rules[$type.'.postal_code'] = ['nullable', 'string', 'max:32'];
            $rules[$type.'.country'] = ['nullable', 'string', 'size:2'];
            $rules[$type.'.phone'] = ['nullable', 'string', 'max:64'];
        }

        return $rules;
    }
}
