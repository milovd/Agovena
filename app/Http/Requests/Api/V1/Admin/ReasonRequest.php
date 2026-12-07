<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class ReasonRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
