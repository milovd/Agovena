<?php

declare(strict_types=1);

namespace App\Agovena\Money;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Settings\SettingsRepository;
use App\Models\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes an active currency the store base currency: the setting points at it and
 * its exchange rate becomes exactly 1. Other rates are left for the merchant (or a
 * rate sync) to review, as in Admin.
 */
final class SetBaseCurrency
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CurrencyCatalog $catalog,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Currency $currency): Currency
    {
        if (! $currency->is_active) {
            throw ValidationException::withMessages(['currency' => __('api.admin.base_currency_inactive')]);
        }

        $previous = strtoupper((string) $this->settings->get('general', 'base_currency', 'EUR'));
        DB::transaction(function () use ($currency): void {
            $this->settings->set('general', 'base_currency', $currency->code);
            $currency->update(['exchange_rate' => '1.00000000']);
        });
        $this->catalog->forget($currency->code);
        $this->audit->log('currency.base_set', $currency, [], ['base_currency' => $previous], ['base_currency' => $currency->code]);

        return $currency;
    }
}
