<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Checkout\AddressAutocomplete\ResolvedAddress;
use App\Agovena\Customer\AddressData;
use App\Models\CustomerAddress;

/**
 * Maps addresses onto the billing_* and shipping_* fields of the storefront checkout and back.
 * The arrays are keyed by the checkout component's public property names, in the order they
 * are assigned; a field that must stay as it is (an empty line 2 from autocomplete) is left out.
 */
final class CheckoutAddressFields
{
    /**
     * @return array<string, string>
     */
    public static function billingFromAddress(CustomerAddress $address): array
    {
        return self::billingFromData(AddressData::fromArray([
            'name' => $address->name,
            'company' => $address->company,
            'line1' => $address->line1,
            'line2' => $address->line2,
            'city' => $address->city,
            'region' => $address->region,
            'postal_code' => $address->postal_code,
            'country' => $address->country,
            'phone' => $address->phone,
        ]));
    }

    /**
     * @return array<string, string>
     */
    public static function billingFromData(AddressData $address): array
    {
        return [
            'billing_name' => $address->name,
            'billing_company' => (string) ($address->company ?? ''),
            'billing_line1' => $address->line1,
            'billing_line2' => (string) ($address->line2 ?? ''),
            'billing_city' => $address->city,
            'billing_region' => (string) ($address->region ?? ''),
            'billing_postal_code' => $address->postalCode,
            'billing_country' => CheckoutCountries::canonical($address->country),
            'billing_phone' => (string) ($address->phone ?? ''),
        ];
    }

    /**
     * A saved address as a separate delivery address.
     *
     * @return array<string, string|bool>
     */
    public static function shippingFromAddress(CustomerAddress $address): array
    {
        return [
            'shipping_same_as_billing' => false,
            'shipping_name' => $address->name,
            'shipping_company' => (string) ($address->company ?? ''),
            'shipping_line1' => $address->line1,
            'shipping_line2' => (string) ($address->line2 ?? ''),
            'shipping_city' => $address->city,
            'shipping_region' => (string) ($address->region ?? ''),
            'shipping_postal_code' => $address->postal_code,
            'shipping_country' => CheckoutCountries::canonical($address->country),
            'shipping_phone' => (string) ($address->phone ?? ''),
        ];
    }

    /**
     * An autocompleted address; name, company and phone stay as typed.
     *
     * @return array<string, string>
     */
    public static function billingFromResolved(ResolvedAddress $address): array
    {
        $fields = ['billing_line1' => $address->line1];
        if ($address->line2 !== null && $address->line2 !== '') {
            $fields['billing_line2'] = $address->line2;
        }

        return $fields + [
            'billing_city' => $address->city,
            'billing_region' => (string) ($address->region ?? ''),
            'billing_postal_code' => $address->postalCode,
            'billing_country' => CheckoutCountries::canonical($address->country),
        ];
    }

    /**
     * An autocompleted address as a separate delivery address.
     *
     * @return array<string, string|bool>
     */
    public static function shippingFromResolved(ResolvedAddress $address): array
    {
        $fields = ['shipping_same_as_billing' => false, 'shipping_line1' => $address->line1];
        if ($address->line2 !== null && $address->line2 !== '') {
            $fields['shipping_line2'] = $address->line2;
        }

        return $fields + [
            'shipping_city' => $address->city,
            'shipping_region' => (string) ($address->region ?? ''),
            'shipping_postal_code' => $address->postalCode,
            'shipping_country' => CheckoutCountries::canonical($address->country),
        ];
    }

    /**
     * Where the order ships: the billing address, or the delivery address with every empty
     * field taken from the billing address.
     *
     * @param  array<string, mixed>  $fields  the checkout's billing_* and shipping_* values
     */
    public static function destination(array $fields): ShippingDestination
    {
        $billing = static fn (string $key): string => (string) ($fields['billing_'.$key] ?? '');
        $shipping = static fn (string $key): string => (string) ($fields['shipping_'.$key] ?? '');

        if ((bool) ($fields['shipping_same_as_billing'] ?? true)) {
            return new ShippingDestination(
                country: strtoupper($billing('country')),
                postalCode: $billing('postal_code'),
                city: $billing('city'),
                line1: $billing('line1'),
            );
        }

        return new ShippingDestination(
            country: strtoupper($shipping('country') !== '' ? $shipping('country') : $billing('country')),
            postalCode: $shipping('postal_code') !== '' ? $shipping('postal_code') : $billing('postal_code'),
            city: $shipping('city') !== '' ? $shipping('city') : $billing('city'),
            line1: $shipping('line1') !== '' ? $shipping('line1') : $billing('line1'),
        );
    }

    /**
     * Billing address from validated checkout input.
     *
     * @param  array<string, mixed>  $data
     */
    public static function billingData(array $data): AddressData
    {
        return AddressData::fromArray([
            'name' => $data['billing_name'],
            'company' => $data['billing_company'] ?? null,
            'line1' => $data['billing_line1'],
            'line2' => $data['billing_line2'] ?? null,
            'city' => $data['billing_city'],
            'region' => $data['billing_region'] ?? null,
            'postal_code' => $data['billing_postal_code'],
            'country' => $data['billing_country'],
            'phone' => $data['billing_phone'] ?? null,
        ]);
    }

    /**
     * Separate delivery address from validated checkout input.
     *
     * @param  array<string, mixed>  $data
     */
    public static function shippingData(array $data): AddressData
    {
        return AddressData::fromArray([
            'name' => $data['shipping_name'],
            'company' => $data['shipping_company'] ?? null,
            'line1' => $data['shipping_line1'],
            'line2' => $data['shipping_line2'] ?? null,
            'city' => $data['shipping_city'],
            'region' => $data['shipping_region'] ?? null,
            'postal_code' => $data['shipping_postal_code'],
            'country' => $data['shipping_country'],
            'phone' => $data['shipping_phone'] ?? null,
        ]);
    }
}
