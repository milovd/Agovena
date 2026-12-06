<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\DiscountCode;
use Illuminate\Validation\Rule;

final class DiscountCodeRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $discount = $this->route('discount');
        $discountId = $discount instanceof DiscountCode ? $discount->id : null;
        $required = $discountId === null ? 'required' : 'sometimes';
        $type = (string) $this->input('type', $discount instanceof DiscountCode ? $discount->type : 'fixed');

        return [
            'code' => [$required, 'string', 'max:255', Rule::unique('discount_codes', 'code')->ignore($discountId)],
            'type' => [$required, Rule::in(['fixed', 'percent'])],
            'value' => [$required, 'integer', 'min:0', $type === 'percent' ? 'max:100' : 'max:4294967295'],
            'currency' => [$type === 'fixed' ? 'required_with:type' : 'nullable', 'nullable', 'string', 'size:3', 'alpha'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1'],
            'min_subtotal_amount' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if (is_string($this->input('code'))) {
            $merge['code'] = strtoupper(trim((string) $this->input('code')));
        }
        if (is_string($this->input('currency'))) {
            $merge['currency'] = strtoupper(trim((string) $this->input('currency')));
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }
}
