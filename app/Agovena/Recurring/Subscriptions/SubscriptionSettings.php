<?php

declare(strict_types=1);

namespace App\Agovena\Recurring\Subscriptions;

use App\Agovena\Recurring\Models\Subscription;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Order;

/**
 * Reads the subscription renewal settings and the renewal mode of an order or subscription.
 *
 * @internal Used by SubscriptionService only.
 */
final class SubscriptionSettings
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    public function renewalModeFromOrder(Order $order): string
    {
        $properties = $order->custom_properties_snapshot;
        $mode = null;

        if (is_array($properties)) {
            $mode = $properties['_agovena_renewal_mode'] ?? null;
            if ($mode === null) {
                foreach ($properties as $property) {
                    if (is_array($property) && ($property['key'] ?? null) === '_agovena_renewal_mode') {
                        $mode = $property['value'] ?? null;
                        break;
                    }
                }
            }
        }

        return in_array((string) $mode, ['manual', 'automatic'], true) ? (string) $mode : 'automatic';
    }

    public function isManualRenewal(Subscription $subscription): bool
    {
        return (string) ($subscription->renewal_mode ?? 'automatic') === 'manual';
    }

    public function invoiceLeadDays(): int
    {
        return max(0, min(31, (int) $this->settings->get('store', 'subscription_invoice_lead_days', 7)));
    }

    public function consolidationWindowDays(): int
    {
        return max(1, min(31, (int) $this->settings->get('store', 'subscription_consolidation_window_days', 31)));
    }

    public function autoChargeEnabled(): bool
    {
        return (bool) $this->settings->get('store', 'subscription_auto_charge', true);
    }

    public function retryMax(): int
    {
        return max(1, (int) $this->settings->get('store', 'subscription_retry_max', 3));
    }

    public function retryHours(): int
    {
        return max(1, (int) $this->settings->get('store', 'subscription_retry_hours', 24));
    }

    public function retryExhaustedAction(): string
    {
        $action = (string) $this->settings->get('store', 'subscription_retry_exhausted', 'manual');

        return in_array($action, ['manual', 'cancel_at_period_end'], true)
            ? $action
            : 'manual';
    }
}
