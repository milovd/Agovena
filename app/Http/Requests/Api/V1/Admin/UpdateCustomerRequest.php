<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class UpdateCustomerRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255'],
        ];
    }
}
