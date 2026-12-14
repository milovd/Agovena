<?php

declare(strict_types=1);

namespace App\Agovena\Admin;

use App\Agovena\Money\CurrencyConverter;
use Illuminate\Support\Collection;
use Throwable;

/** Sums amounts held per currency in the display currency, the way every Admin overview does. */
final class DisplayCurrencyTotals
{
    /**
     * @param  Collection<string, int>  $totalsByCurrency  minor units per currency code
     */
    public static function sum(Collection $totalsByCurrency, string $displayCurrency): int
    {
        $sum = 0;

        try {
            $converter = app(CurrencyConverter::class);
        } catch (Throwable) {
            return (int) $totalsByCurrency->get($displayCurrency, $totalsByCurrency->first() ?? 0);
        }

        foreach ($totalsByCurrency as $currency => $amount) {
            try {
                $sum += $converter->convert((int) $amount, (string) $currency, $displayCurrency);
            } catch (Throwable) {
                if (strtoupper((string) $currency) === strtoupper($displayCurrency)) {
                    $sum += (int) $amount;
                }
            }
        }

        return $sum;
    }
}
