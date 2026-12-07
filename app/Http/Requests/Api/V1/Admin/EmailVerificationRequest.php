<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class EmailVerificationRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'verified' => ['required', 'boolean'],
        ];
    }
}
