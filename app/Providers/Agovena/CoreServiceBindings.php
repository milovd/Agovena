<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Invoices\InvoiceDocumentView;
use App\Agovena\Money\CurrencyCatalog;
use App\Agovena\Notifications\MinishlinkPushTransport;
use App\Agovena\Notifications\PushTransport;
use App\Agovena\Settings\SettingsRepository;
use App\Agovena\Tax\AutomaticTaxRateProvider;
use App\Agovena\Tax\StaticCatalogTaxRateProvider;
use App\Agovena\Tax\VatnodeRemoteTaxRateProvider;
use App\Support\RequestMemo;
use Illuminate\Contracts\Foundation\Application;

/**
 * Binds invoices, settings, the request memo, push transport, currencies and the automatic tax rate provider.
 */
final class CoreServiceBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->singleton(InvoiceDocumentView::class);
        $this->app->singleton(SettingsRepository::class);
        $this->app->scoped(RequestMemo::class);
        $this->app->singleton(PushTransport::class, MinishlinkPushTransport::class);
        $this->app->singleton(CurrencyCatalog::class);
        $this->app->singleton(AutomaticTaxRateProvider::class, function ($app): AutomaticTaxRateProvider {
            $driver = (string) config('agovena.tax.automatic_provider', 'vatnode');

            return match ($driver) {
                'catalog' => $app->make(StaticCatalogTaxRateProvider::class),
                default => $app->make(VatnodeRemoteTaxRateProvider::class),
            };
        });
    }
}
