<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class LinkInvoiceRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
        ];
    }
}
