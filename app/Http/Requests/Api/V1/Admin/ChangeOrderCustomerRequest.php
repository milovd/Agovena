<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class ChangeOrderCustomerRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
        ];
    }
}
