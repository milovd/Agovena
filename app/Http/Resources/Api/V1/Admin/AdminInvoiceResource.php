<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\Api\V1\InvoiceResource;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
final class AdminInvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Invoice $invoice */
        $invoice = $this->resource;
        $base = (new InvoiceResource($invoice))->toArray($request);

        return array_merge($base, [
            'merchant' => [
                'name' => $invoice->merchant_name,
                'address' => $invoice->merchant_address,
            ],
            'due_at' => $invoice->due_at?->toDateString(),
            'can_void' => $invoice->canVoid(),
            'can_issue_credit_note' => $invoice->canIssueCreditNote(),
            'pdf_url' => route('v1.admin.invoices.pdf', $invoice),
            'created_at' => $invoice->created_at?->toIso8601String(),
            'updated_at' => $invoice->updated_at?->toIso8601String(),
        ]);
    }
}
