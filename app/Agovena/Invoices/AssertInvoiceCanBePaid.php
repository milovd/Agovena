<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

final class AssertInvoiceCanBePaid
{
    public function handle(Order $order): void
    {
        if ($order->status === OrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'order' => __('admin.orders.cannot_pay_cancelled'),
            ]);
        }

        if ($order->hasOnlyVoidInvoices()) {
            throw ValidationException::withMessages([
                'invoice' => __('admin.invoices.cannot_pay_void'),
            ]);
        }
    }
}
