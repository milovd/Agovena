<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class RecordRefundRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000'],
            'credit_note_id' => ['nullable', 'integer'],
        ];
    }
}
