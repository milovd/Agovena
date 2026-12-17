<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Cart\CartService;
use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Money\Money;
use App\Agovena\Payments\AvailablePaymentMethods;
use App\Agovena\Payments\CheckoutPaymentSelection;
use App\Agovena\Payments\Contracts\ChargesRecurringPayments;
use App\Agovena\Payments\Contracts\ManagesProviderSubscriptions;
use App\Agovena\Payments\PaymentGatewayRegistry;
use App\Models\Customer;
use Illuminate\Validation\Rule;

/**
 * The payment side of the storefront checkout: which method a visitor starts with, which
 * methods a billing country allows, whether the choice can pay the order (and renew it), and
 * the label of the button that places it. `account_balance` is the customer's balance, not a
 * gateway.
 */
final class CheckoutPaymentChoice
{
    public const ACCOUNT_BALANCE = 'account_balance';

    public function __construct(
        private readonly AvailablePaymentMethods $methods,
        private readonly PaymentGatewayRegistry $gateways,
        private readonly CustomerCreditLedger $credits,
    ) {}

    /**
     * A customer with balance starts on the balance; everyone else on the first method the
     * billing country allows, or the balance when there is none.
     *
     * @return array{method: string, applyCredit: bool}
     */
    public function initial(?Customer $customer, string $billingCountry): array
    {
        if ($customer !== null && $this->credits->available($customer) > 0) {
            return ['method' => self::ACCOUNT_BALANCE, 'applyCredit' => true];
        }

        return ['method' => $this->methods->ids($billingCountry)[0] ?? self::ACCOUNT_BALANCE, 'applyCredit' => false];
    }

    /**
     * The chosen method when the billing country still allows it, otherwise the first allowed one.
     */
    public function forBillingCountry(string $current, string $billingCountry): string
    {
        if ($current === self::ACCOUNT_BALANCE) {
            return $current;
        }

        $allowed = $this->methods->ids($billingCountry);
        if (! in_array($current, $allowed, true)) {
            return $allowed[0] ?? '';
        }

        return $current;
    }

    /**
     * @return list<string>
     */
    public function allowed(string $billingCountry): array
    {
        return $this->methods->ids($billingCountry);
    }

    /**
     * @param  list<string>  $allowed
     * @return list<mixed>
     */
    public function rules(bool $usingBalance, int $amountDue, array $allowed): array
    {
        if ($usingBalance) {
            return ['required', 'string', Rule::in([self::ACCOUNT_BALANCE])];
        }

        if ($amountDue > 0) {
            return ['required', 'string', Rule::in($allowed)];
        }

        return ['nullable', 'string'];
    }

    /**
     * Why the payment choice cannot pay this order, or null when it can.
     *
     * @param  list<string>  $allowed
     */
    public function refusal(bool $usingBalance, int $amountDue, array $allowed): ?string
    {
        if ($amountDue > 0 && ! $usingBalance && $allowed === []) {
            return __('storefront.errors.payment_gateway_required');
        }

        if ($usingBalance && $amountDue > 0) {
            return __('storefront.errors.account_balance_insufficient');
        }

        return null;
    }

    /**
     * Provisioned subscriptions ask the customer how they renew.
     */
    public function requiresRenewalMode(CartService $cart): bool
    {
        foreach ($cart->products() as $product) {
            if ($product->hasCapability('provisionable') && $product->hasCapability('subscribable')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Automatic renewal needs a gateway that charges again or manages the subscription; the
     * account balance cannot renew on its own.
     */
    public function refusesAutomaticRenewal(string $renewalMode, bool $usingBalance, string $paymentMethod): bool
    {
        if ($renewalMode === 'automatic'
            && ! $usingBalance
            && ! ($this->gateways->get($paymentMethod) instanceof ChargesRecurringPayments)
            && ! ($this->gateways->get($paymentMethod) instanceof ManagesProviderSubscriptions)) {
            return true;
        }

        return $renewalMode === 'automatic' && $usingBalance;
    }

    public function primaryActionLabel(CheckoutStep $current, ?CheckoutStep $next, ?Money $amountDue, string $paymentMethod): string
    {
        if ($current === CheckoutStep::Payment || $next === null) {
            if ($amountDue !== null && $amountDue->amount < 1) {
                return __('storefront.checkout.place_order');
            }

            if ($paymentMethod === self::ACCOUNT_BALANCE) {
                return __('storefront.checkout.pay_with_account_balance');
            }

            $gatewayId = CheckoutPaymentSelection::parse($paymentMethod)->gatewayId;
            $gateway = $gatewayId !== ''
                ? $this->gateways->get($gatewayId)
                : null;
            if ($gateway !== null && $gateway->capabilities()->redirect) {
                return __('storefront.checkout.continue_to_provider', [
                    'provider' => __($gateway->label()),
                ]);
            }

            return __('storefront.checkout.place_order');
        }

        return __('storefront.checkout.continue_to', [
            'step' => __($next->labelKey()),
        ]);
    }
}
