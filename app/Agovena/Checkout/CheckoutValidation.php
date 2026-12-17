<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Customer\Properties\CustomerPropertyService;
use App\Models\CustomerPropertyDefinition;
use Illuminate\Validation\Rule;

/**
 * Validation rules and field names of the storefront checkout, per step and for placing the
 * order. Rule keys are the public property names of the checkout component.
 */
final class CheckoutValidation
{
    public function __construct(private readonly CustomerPropertyService $properties) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'customer_name' => __('storefront.checkout.name'),
            'customer_email' => __('storefront.checkout.email'),
            'billing_name' => __('storefront.checkout.address_name'),
            'billing_company' => __('storefront.checkout.company'),
            'billing_line1' => __('storefront.checkout.line1'),
            'billing_line2' => __('storefront.checkout.line2'),
            'billing_city' => __('storefront.checkout.city'),
            'billing_region' => __('storefront.checkout.region'),
            'billing_postal_code' => __('storefront.checkout.postal_code'),
            'billing_country' => __('storefront.checkout.country'),
            'billing_phone' => __('storefront.checkout.phone'),
            'shipping_name' => __('storefront.checkout.address_name'),
            'shipping_company' => __('storefront.checkout.company'),
            'shipping_line1' => __('storefront.checkout.line1'),
            'shipping_line2' => __('storefront.checkout.line2'),
            'shipping_city' => __('storefront.checkout.city'),
            'shipping_region' => __('storefront.checkout.region'),
            'shipping_postal_code' => __('storefront.checkout.postal_code'),
            'shipping_country' => __('storefront.checkout.country'),
            'shipping_phone' => __('storefront.checkout.phone'),
            'shipping_quote_key' => __('storefront.checkout.shipping_method'),
            'payment_method' => __('storefront.checkout.payment'),
            'discount_code' => __('storefront.checkout.discount'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rulesForStep(CheckoutStep $step, bool $shippingSameAsBilling): array
    {
        return match ($step) {
            CheckoutStep::Details => [
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_email' => ['required', 'email', 'max:255'],
                ...AddressValidation::rules('billing'),
                ...$this->properties->livewireRules($this->properties->nonAddressDefinitionsFor('checkout')),
            ],
            CheckoutStep::Delivery, CheckoutStep::Fulfillment => [
                'shipping_same_as_billing' => ['boolean'],
                'shipping_quote_key' => ['required', 'string'],
                ...($shippingSameAsBilling ? [] : AddressValidation::rules('shipping')),
            ],
            CheckoutStep::Configuration => [],
            CheckoutStep::Payment => [
                'payment_method' => ['nullable', 'string'],
                'apply_credit' => ['boolean'],
            ],
            CheckoutStep::Review => [],
        };
    }

    /**
     * Everything placing the order validates, in this order: contact, payment, billing,
     * checkout properties, then the renewal mode and the delivery details when the cart needs them.
     *
     * @param  list<mixed>  $paymentRules
     * @param  iterable<int, CustomerPropertyDefinition>  $checkoutProperties  property definitions asked at checkout
     * @return array<string, mixed>
     */
    public function placeOrderRules(
        array $paymentRules,
        iterable $checkoutProperties,
        bool $requiresRenewalMode,
        bool $requiresShipping,
        bool $shippingSameAsBilling,
    ): array {
        $rules = [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'payment_method' => $paymentRules,
            ...AddressValidation::rules('billing'),
            'save_billing_address' => ['boolean'],
            'apply_credit' => ['boolean'],
            ...$this->properties->livewireRules($checkoutProperties),
        ];
        if ($requiresRenewalMode) {
            $rules['renewal_mode'] = ['required', Rule::in(['manual', 'automatic'])];
        }
        if ($requiresShipping) {
            $rules['shipping_same_as_billing'] = ['boolean'];
            $rules['shipping_quote_key'] = ['required', 'string'];
            if (! $shippingSameAsBilling) {
                $rules = [...$rules, ...AddressValidation::rules('shipping')];
            }
        }

        return $rules;
    }
}
