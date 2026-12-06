<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\Api\V1\CreditNoteResource;
use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CreditNote
 */
final class AdminCreditNoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CreditNote $creditNote */
        $creditNote = $this->resource;
        $base = (new CreditNoteResource($creditNote))->toArray($request);

        return array_merge($base, [
            'order_id' => $creditNote->order_id,
            'pdf_url' => route('v1.admin.credit-notes.pdf', $creditNote),
            'created_at' => $creditNote->created_at?->toIso8601String(),
        ]);
    }
}
