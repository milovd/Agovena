<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

/**
 * Which checkout steps the visitor finished. Plain lists of step values, so the storefront
 * checkout component keeps them in its public `completedSteps` property.
 */
final class CheckoutProgress
{
    /**
     * @param  list<string>  $completed
     * @return list<string>
     */
    public static function markCompleted(array $completed, CheckoutStep $step): array
    {
        if (! in_array($step->value, $completed, true)) {
            $completed[] = $step->value;
        }

        return $completed;
    }

    /**
     * Drops the given step and every step after it that depends on it. A change of delivery
     * details reopens delivery, fulfilment, configuration and payment.
     *
     * @param  list<string>  $completed
     * @return list<string>
     */
    public static function invalidateFrom(array $completed, CheckoutStep $from): array
    {
        $drop = match ($from) {
            CheckoutStep::Delivery, CheckoutStep::Fulfillment, CheckoutStep::Configuration => [
                CheckoutStep::Delivery->value,
                CheckoutStep::Fulfillment->value,
                CheckoutStep::Configuration->value,
                CheckoutStep::Payment->value,
            ],
            default => [$from->value, CheckoutStep::Payment->value],
        };

        return array_values(array_filter(
            $completed,
            static fn (string $step): bool => ! in_array($step, $drop, true),
        ));
    }

    /**
     * @param  list<string>  $completed
     */
    public static function firstOpenStep(CheckoutFlow $flow, CartRequirements $requirements, array $completed): CheckoutStep
    {
        foreach ($flow->stepsFor($requirements) as $step) {
            if (! in_array($step->value, $completed, true)) {
                return $step;
            }
        }

        return CheckoutStep::Details;
    }
}
