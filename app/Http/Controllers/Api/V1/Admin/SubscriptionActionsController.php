<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Recurring\CreateManualRenewal;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionService;
use App\Http\Requests\Api\V1\Admin\CancelSubscriptionRequest;
use App\Http\Resources\Api\V1\Admin\AdminOrderResource;
use App\Http\Resources\Api\V1\Admin\AdminSubscriptionResource;
use Illuminate\Http\JsonResponse;

/**
 * The subscription actions on the Admin subscription screen. Admin has no pause or
 * plan switch for a running subscription, so neither does the API.
 */
final class SubscriptionActionsController
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
    ) {}

    /** Default: cancel at the end of the paid period (only possible while active). */
    public function cancel(CancelSubscriptionRequest $request, Subscription $subscription): AdminSubscriptionResource
    {
        $atPeriodEnd = $request->boolean('at_period_end', true);
        $subscription = $this->subscriptions->cancel($subscription, $atPeriodEnd);

        return $this->respond('subscription.cancelled', $subscription, ['at_period_end' => $atPeriodEnd]);
    }

    /** Undo a scheduled cancellation. */
    public function resume(Subscription $subscription): AdminSubscriptionResource
    {
        return $this->respond('subscription.resumed', $this->subscriptions->resume($subscription));
    }

    public function markPastDue(Subscription $subscription): AdminSubscriptionResource
    {
        return $this->respond('subscription.marked_past_due', $this->subscriptions->markPastDue($subscription));
    }

    public function renew(Subscription $subscription, CreateManualRenewal $renewal): JsonResponse
    {
        $result = $renewal->handle($subscription);
        $order = $result['order'];
        $this->audit->log('subscription.renewal_created', $subscription, [
            'source' => 'api',
            'order_id' => $order->id,
            'charge_outcome' => $result['charge']->outcome->value,
        ]);

        return (new AdminOrderResource($order->refresh()->load(['items', 'payment.refunds', 'invoices', 'creditNotes'])))
            ->additional(['meta' => [
                'subscription_id' => $subscription->id,
                'charge_outcome' => $result['charge']->outcome->value,
            ]])
            ->response()
            ->setStatusCode(201);
    }

    /** @param  array<string, mixed>  $properties */
    private function respond(string $action, Subscription $subscription, array $properties = []): AdminSubscriptionResource
    {
        $this->audit->log($action, $subscription, ['source' => 'api', 'status' => $subscription->status->value, ...$properties]);

        return new AdminSubscriptionResource($subscription);
    }
}
