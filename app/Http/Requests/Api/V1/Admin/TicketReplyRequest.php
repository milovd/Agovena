<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class TicketReplyRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:20000'],
            'is_internal' => ['sometimes', 'boolean'],
        ];
    }
}
