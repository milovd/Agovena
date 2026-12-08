<?php

declare(strict_types=1);

namespace App\Providers\Agovena;

use App\Agovena\Cart\CartRepository;
use App\Agovena\Cart\SessionCartRepository;
use App\Agovena\Cart\TokenCartRepository;
use App\Agovena\Checkout\CartRequirementComposer;
use App\Agovena\Checkout\Contributors\CoreCheckoutContributor;
use App\Agovena\Checkout\Contributors\CustomPropertyRequirementContributor;
use App\Agovena\Checkout\Contributors\ProductConfigurationContributor;
use App\Agovena\Checkout\Contributors\ShippableRequirementContributor;
use Illuminate\Contracts\Foundation\Application;

/**
 * Binds the cart repository and the checkout requirement composer.
 */
final class CheckoutBindings
{
    public function __construct(private readonly Application $app) {}

    public function register(): void
    {
        $this->app->bind(CartRepository::class, function ($app) {
            $request = $app->make('request');
            if ($request->is('api') || $request->is('api/*')) {
                return $app->make(TokenCartRepository::class);
            }

            return $app->make(SessionCartRepository::class);
        });
        $this->app->singleton(CartRequirementComposer::class, function ($app): CartRequirementComposer {
            return new CartRequirementComposer([
                $app->make(CoreCheckoutContributor::class),
                $app->make(ShippableRequirementContributor::class),
                $app->make(ProductConfigurationContributor::class),
                $app->make(CustomPropertyRequirementContributor::class),
            ]);
        });
    }
}
