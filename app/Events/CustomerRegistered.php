<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Customer;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer account was created by the customer (storefront), through a social login (oauth)
 * or through the management API (api). Imports do not dispatch it.
 */
final class CustomerRegistered
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Customer $customer,
        public string $source,
    ) {}
}
