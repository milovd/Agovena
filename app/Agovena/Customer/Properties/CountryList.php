<?php

declare(strict_types=1);

namespace App\Agovena\Customer\Properties;

use App\Agovena\Checkout\CheckoutCountries;

/**
 * Countries offered by the `country` customer property type (registration, profile and staff
 * forms). It shares one source with checkout so every form lists the same countries.
 */
final class CountryList
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return CheckoutCountries::options();
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return CheckoutCountries::codes();
    }
}
