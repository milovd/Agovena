<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use App\Models\ReferralAttribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReferralAttribution
 */
final class AdminReferralResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ReferralAttribution $attribution */
        $attribution = $this->resource;

        return [
            'id' => $attribution->id,
            'order_id' => $attribution->order_id,
            'referral_code_id' => $attribution->referral_code_id,
            'code' => $attribution->code_snapshot,
            'referrer_customer_id' => $attribution->referrer_customer_id,
            'referred_customer_id' => $attribution->referred_customer_id,
            'status' => $attribution->status,
            'reward_amount' => $attribution->reward_amount,
            'reward_percentage' => $attribution->reward_percentage,
            'reward_currency' => $attribution->reward_currency,
            'fraud_review_required' => $attribution->fraud_review_required,
            'purchased_at' => $this->iso($attribution->getAttribute('purchased_at')),
            'credited_at' => $this->iso($attribution->getAttribute('credited_at')),
            'created_at' => $this->iso($attribution->getAttribute('created_at')),
        ];
    }
}
