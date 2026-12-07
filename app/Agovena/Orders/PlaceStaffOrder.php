<?php

declare(strict_types=1);

namespace App\Agovena\Orders;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Cart\CartService;
use App\Agovena\Cart\InMemoryCartRepository;
use App\Agovena\Checkout\PlaceOrder;
use App\Agovena\Customer\AddressData;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Places an order on behalf of a customer. The lines go into a throwaway cart and
 * PlaceOrder does the rest (pricing, options, discounts, tax, shipping, payment and
 * the OrderCreated side effects), so a staff order is indistinguishable from a
 * storefront checkout apart from the audit entry naming the staff member.
 */
final class PlaceStaffOrder
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{product_id: int, quantity: int, options: array<string, mixed>}>  $items
     * @param  array{
     *     billing: AddressData|null,
     *     shipping: AddressData|null,
     *     shipping_same_as_billing: bool,
     *     shipping_method_id: int|null,
     *     payment_method: string|null,
     *     discount_code: string|null,
     *     apply_credit: bool,
     *     idempotency_key: string|null
     * }  $checkout
     * @return array{order: Order, created: bool}
     */
    public function handle(User $staff, Customer $customer, array $items, array $checkout): array
    {
        abort_unless($staff->can('orders.create'), 403);

        $key = $checkout['idempotency_key'];
        $existed = filled($key) && Order::query()->where('idempotency_key', $key)->exists();

        $cart = app()->make(CartService::class, ['cart' => new InMemoryCartRepository]);
        foreach ($items as $index => $item) {
            try {
                $cart->add($item['product_id'], $item['quantity'], $item['options']);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages([
                    'items.'.$index => collect($exception->errors())->flatten()->all(),
                ]);
            }
        }

        $order = app()->make(PlaceOrder::class, ['cart' => $cart])->handle([
            'customer_name' => (string) $customer->name,
            'customer_email' => (string) $customer->email,
            'customer_id' => (int) $customer->id,
            'idempotency_key' => $key,
            'payment_method' => $checkout['payment_method'],
            'billing' => $checkout['billing'],
            'shipping' => $checkout['shipping'],
            'shipping_same_as_billing' => $checkout['shipping_same_as_billing'],
            'shipping_method_id' => $checkout['shipping_method_id'],
            'discount_code' => $checkout['discount_code'],
            'apply_credit' => $checkout['apply_credit'],
        ]);

        if (! $existed) {
            $this->audit->log('order.created_by_staff', $order, [
                'order_number' => $order->number,
                'customer_id' => $customer->id,
                'staff_id' => $staff->id,
                'source' => 'api',
            ]);
        }

        return ['order' => $order, 'created' => ! $existed];
    }
}
