<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use App\Models\CustomerCreditEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerCreditEntry
 */
final class AdminCreditEntryResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CustomerCreditEntry $entry */
        $entry = $this->resource;

        return [
            'id' => $entry->id,
            'customer_id' => $entry->customer_id,
            'entry_type' => $entry->entry_type,
            'amount' => (int) $entry->amount,
            'balance_after' => (int) $entry->balance_after,
            'reason' => $entry->reason,
            'staff_user_id' => $entry->staff_user_id,
            'created_at' => $this->iso($entry->getAttribute('created_at')),
        ];
    }
}
