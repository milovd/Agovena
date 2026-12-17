<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Payment;
use App\Models\PaymentAttempt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A payment provider reported a failed payment attempt. Cancelled and expired attempts do not count.
 */
final class PaymentFailed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Payment $payment,
        public PaymentAttempt $attempt,
    ) {}
}
