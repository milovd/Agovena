<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use App\Models\ReferralCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReferralCode
 */
final class AdminReferralCodeResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ReferralCode $code */
        $code = $this->resource;

        return [
            'id' => $code->id,
            'customer_id' => $code->customer_id,
            'code' => $code->code,
            'is_active' => $code->is_active,
            'uses_count' => $code->uses_count,
            'max_uses' => $code->max_uses,
            'expires_at' => $this->iso($code->getAttribute('expires_at')),
            'reward_amount' => $code->reward_amount,
            'reward_percentage' => $code->reward_percentage,
            'reward_currency' => $code->reward_currency,
            'window_days' => $code->window_days,
            'created_at' => $this->iso($code->getAttribute('created_at')),
        ];
    }
}
