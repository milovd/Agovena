<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Agovena\Recurring\Enums\SubscriptionInterval;
use App\Agovena\Recurring\Enums\SubscriptionStatus;
use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Recurring\SubscriptionResources;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Subscriptions keep their status and current period. Agovena only schedules renewals when
 * the merchant chose to take renewals over at import: then the next renewal is the end of the
 * period the source already billed. Otherwise next_billing_at stays empty and Agovena never
 * invoices or charges the subscription by itself.
 */
final class SubscriptionWriter implements RecordWriter
{
    public function __construct(private readonly SubscriptionResources $resources) {}

    public function entity(): string
    {
        return 'subscription';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $number = RecordValues::string($data, 'number', 'Subscription number', 64);
        if (Subscription::query()->where('number', $number)->exists()) {
            throw new ImportConflict('subscription_number', 'A subscription with this number already exists.');
        }
        $customer = $context->references->customer($data['customer'] ?? null);
        $product = $context->references->product($data['product'] ?? null);
        $order = $context->references->optionalOrder($data['order'] ?? null);
        $status = SubscriptionStatus::tryFrom((string) ($data['status'] ?? ''))
            ?? throw new InvalidArgumentException('Subscription status is invalid.');
        $interval = SubscriptionInterval::tryFrom((string) ($data['interval'] ?? ''))
            ?? throw new InvalidArgumentException('Subscription interval is invalid.');
        $periodEnd = RecordValues::date($data, 'current_period_end', 'Subscription period end');

        $nextBillingAt = null;
        if ($context->option('take_over_renewals', false) === true
            && in_array($status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            $nextBillingAt = RecordValues::date($data, 'next_billing_at', 'Next renewal') ?? $periodEnd;
        }

        $subscription = Subscription::query()->create([
            'number' => $number,
            'customer_id' => $customer->id,
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'product_id' => $product->id,
            'order_id' => $order?->id,
            'order_item_id' => null,
            'status' => $status,
            'interval' => $interval,
            'interval_count' => RecordValues::int($data, 'interval_count', 'Subscription interval count', 1, 1000),
            'price_amount' => RecordValues::int($data, 'price', 'Subscription price'),
            'currency' => RecordValues::currency($data, 'currency', 'Subscription currency'),
            'quantity' => RecordValues::optionalInt($data, 'quantity', 'Subscription quantity', 1) ?? 1,
            'payment_gateway' => null,
            'renewal_mode' => 'manual',
            'current_period_start' => RecordValues::date($data, 'current_period_start', 'Subscription period start'),
            'current_period_end' => $periodEnd,
            'next_billing_at' => $nextBillingAt,
            'cancel_at_period_end' => false,
            'cancelled_at' => RecordValues::date($data, 'cancelled_at', 'Subscription cancellation date'),
            'ended_at' => RecordValues::date($data, 'ended_at', 'Subscription end date'),
        ]);
        $createdAt = RecordValues::date($data, 'created_at', 'Subscription creation date');
        if ($createdAt !== null) {
            $subscription->forceFill(['created_at' => $createdAt])->saveQuietly();
        }

        return new WrittenRecord(Subscription::class, (int) $subscription->id);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $subscription = Subscription::query()->find($modelId);
        if ($subscription === null) {
            return;
        }
        if (! RecordValues::unchangedSince($subscription, $importedAt)
            || $subscription->renewals()->exists()
            // A resource a Module still delivers under it (a service the rollback did not remove).
            || $this->resources->forSubscription((int) $subscription->id)->isNotEmpty()) {
            RecordValues::refuse('Subscription '.$subscription->number);
        }
        $subscription->delete();
    }
}
