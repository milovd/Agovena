<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreCustomerRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', Password::defaults()],
            'email_verified' => ['sometimes', 'boolean'],
        ];
    }
}
