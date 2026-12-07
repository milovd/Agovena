<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\Invoices\IssueDebitNote;

final class IssueDebitNoteRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:'.IssueDebitNote::MAX_LINES],
            'lines.*.label' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.IssueDebitNote::MAX_QUANTITY],
            'lines.*.unit_amount' => ['required', 'integer', 'min:1', 'max:'.IssueDebitNote::MAX_UNIT_AMOUNT],
        ];
    }
}
