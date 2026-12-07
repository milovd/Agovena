<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Recurring\Models\Subscription;
use App\Http\Resources\Api\V1\Admin\Concerns\FormatsTimestamps;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Subscription
 */
final class AdminSubscriptionResource extends JsonResource
{
    use FormatsTimestamps;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Subscription $subscription */
        $subscription = $this->resource;

        return [
            'id' => $subscription->id,
            'number' => $subscription->number,
            'status' => $subscription->status->value,
            'customer' => [
                'id' => $subscription->customer_id,
                'name' => $subscription->customer_name,
                'email' => $subscription->customer_email,
            ],
            'product_id' => $subscription->product_id,
            'order_id' => $subscription->order_id,
            'order_item_id' => $subscription->order_item_id,
            'interval' => $subscription->interval->value,
            'interval_count' => $subscription->interval_count,
            'price_amount' => $subscription->price_amount,
            'currency' => $subscription->currency,
            'quantity' => $subscription->quantity,
            'payment_gateway' => $subscription->payment_gateway,
            'renewal_mode' => $subscription->renewal_mode,
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'current_period_start' => $subscription->current_period_start?->toIso8601String(),
            'current_period_end' => $subscription->current_period_end?->toIso8601String(),
            'next_billing_at' => $subscription->next_billing_at?->toIso8601String(),
            'cancel_at_period_end' => $subscription->cancel_at_period_end,
            'cancelled_at' => $subscription->cancelled_at?->toIso8601String(),
            'ended_at' => $subscription->ended_at?->toIso8601String(),
            'created_at' => $this->iso($subscription->getAttribute('created_at')),
        ];
    }
}
