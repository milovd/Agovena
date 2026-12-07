<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class IssueCreditNoteRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'items' => ['sometimes', 'array', 'min:1', 'max:200'],
            'items.*.invoice_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
