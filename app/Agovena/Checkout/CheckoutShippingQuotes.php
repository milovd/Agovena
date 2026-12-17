<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Cart\CartService;
use App\Agovena\Money\Money;

/**
 * Shipping quotes for the checkout and which one is selected.
 */
final class CheckoutShippingQuotes
{
    public function __construct(private readonly ShippingQuoteResolver $resolver) {}

    /**
     * Quotes for the cart's shippable lines. Without a destination country the quotes are for
     * NL; carrier quotes only get the full destination once it is complete.
     *
     * @return list<ShippingQuote>
     */
    public function quotes(CartService $cart, ShippingDestination $destination, Money $subtotal): array
    {
        $country = $destination->country !== '' ? $destination->country : 'NL';

        return $this->resolver->quotes(
            $cart->shippableLines(),
            $country,
            $subtotal->currency,
            $destination->isComplete() ? $destination : null,
        );
    }

    /**
     * The quote with the chosen key; else the method quote for a shipping method id (forms that
     * only send the id); else the first quote. Null only when there are no quotes.
     *
     * @param  list<ShippingQuote>  $quotes
     */
    public static function select(array $quotes, string $quoteKey, ?int $methodId): ?ShippingQuote
    {
        foreach ($quotes as $quote) {
            if ($quote->key() === $quoteKey) {
                return $quote;
            }
        }

        if ($methodId !== null) {
            foreach ($quotes as $quote) {
                if (! $quote->isCarrierQuote() && $quote->methodId === $methodId) {
                    return $quote;
                }
            }
        }

        return $quotes[0] ?? null;
    }
}
