<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Discounts\DiscountApplicator;
use App\Agovena\Money\Money;
use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Tax\TaxCalculator;
use App\Agovena\Tax\TaxRateResolver;
use App\Models\Customer;

/**
 * Checkout summary totals: discount, tax, balance used and the amount still due. Display only;
 * PlaceOrder recalculates every amount on the server when the order is placed.
 */
final class CheckoutTotalsCalculator
{
    public function __construct(
        private readonly DiscountApplicator $discounts,
        private readonly TaxCalculator $taxes,
        private readonly TaxRateResolver $taxRates,
        private readonly SettingsRepository $settings,
        private readonly CustomerCreditLedger $credits,
    ) {}

    /**
     * Balance the customer can spend in the cart currency; 0 for guests and unpriced carts.
     */
    public function creditBalance(?Customer $customer, ?Money $subtotal): int
    {
        return $customer === null || $subtotal === null
            ? 0
            : $this->credits->available($customer, $subtotal->currency);
    }

    /**
     * @param  string  $appliedCoupon  the applied code, or '' for none
     * @param  string  $taxCountry  country whose tax rate applies ('' falls back to NL)
     */
    public function calculate(
        ?Money $subtotal,
        ?Money $shippingTotal,
        string $appliedCoupon,
        ?int $customerId,
        string $taxCountry,
        bool $applyCredit,
        int $creditBalance,
    ): CheckoutTotals {
        $discountTotal = null;
        $taxTotal = null;
        $creditTotal = null;
        $orderTotal = $subtotal;
        $pricesIncludeTax = (bool) $this->settings->get('store', 'prices_include_tax', false);
        if ($subtotal !== null) {
            $applied = $this->discounts->apply(
                $appliedCoupon !== '' ? $appliedCoupon : null,
                $subtotal,
                $customerId,
            );
            $discountTotal = $applied === null ? Money::of(0, $subtotal->currency) : $applied->amount;
            $subtotalAfterDiscount = $subtotal->subtract($discountTotal);
            $shipping = $shippingTotal ?? Money::of(0, $subtotal->currency);
            $tax = $this->taxes->calculate(
                $subtotalAfterDiscount,
                $shipping,
                $pricesIncludeTax,
                $this->taxRates->resolve($taxCountry !== '' ? $taxCountry : 'NL'),
            );
            $taxTotal = $tax->tax;
            $orderTotal = $subtotalAfterDiscount->add($shipping);
            if (! $pricesIncludeTax) {
                $orderTotal = $orderTotal->add($taxTotal);
            }
            if ($applyCredit && $creditBalance > 0) {
                $creditTotal = Money::of(min($creditBalance, $orderTotal->amount), $orderTotal->currency);
            }
        }

        $amountDue = $orderTotal;
        if ($amountDue !== null && $creditTotal !== null) {
            $amountDue = $amountDue->subtract($creditTotal);
        }

        return new CheckoutTotals($discountTotal, $taxTotal, $creditTotal, $orderTotal, $amountDue, $pricesIncludeTax);
    }

    /**
     * Rough amount due before an order exists, to pick the payment rules. Shipping is left
     * out; exact shipping is validated when the order is placed.
     */
    public function estimatedAmountDue(?Money $subtotal, ?Customer $customer, bool $applyCredit): int
    {
        if ($subtotal === null) {
            return 0;
        }

        $orderTotal = $subtotal->amount;
        if ($applyCredit && $customer !== null) {
            $credit = min(
                $this->credits->available($customer, $subtotal->currency),
                $orderTotal,
            );
            $orderTotal -= $credit;
        }

        return max(0, $orderTotal);
    }
}
