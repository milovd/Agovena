<?php

declare(strict_types=1);

namespace App\Agovena\Checkout;

use App\Agovena\Money\Money;

/**
 * What the checkout summary shows. Every amount is null while the cart has no priced subtotal.
 */
final readonly class CheckoutTotals
{
    public function __construct(
        public ?Money $discountTotal,
        public ?Money $taxTotal,
        public ?Money $creditTotal,
        public ?Money $orderTotal,
        public ?Money $amountDue,
        public bool $pricesIncludeTax,
    ) {}
}
