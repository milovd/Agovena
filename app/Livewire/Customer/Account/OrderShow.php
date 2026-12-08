<?php

declare(strict_types=1);

namespace App\Livewire\Customer\Account;

use App\Agovena\Fulfillment\FulfillmentShipmentView;
use App\Agovena\Fulfillment\OrderFulfillmentPresenter;
use App\Agovena\Orders\CancelUnpaidOrder;
use App\Agovena\Orders\UnpaidOrderCancelSource;
use App\Agovena\Theme\ThemeManager;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class OrderShow extends Component
{
    use PaysUnpaidOrders;

    public Order $order;

    public function mount(Order $order): void
    {
        $customer = authenticated_customer();

        abort_unless(
            (int) $order->customer_id === (int) $customer->id,
            404,
        );

        $this->order = $order->load(['items', 'payment', 'invoices', 'creditNotes', 'refunds']);
    }

    public function cancelUnpaid(CancelUnpaidOrder $cancel): void
    {
        $customer = authenticated_customer();
        abort_unless((int) $this->order->customer_id === (int) $customer->id, 404);

        $this->order = $cancel->handle($this->order, UnpaidOrderCancelSource::Customer)
            ->load(['items', 'payment', 'invoices', 'creditNotes', 'refunds']);
        session()->flash('status', __('customer.account.order_cancelled'));
    }

    protected function unpaidOrder(): ?Order
    {
        return $this->order->isRetryablePayment() ? $this->order : null;
    }

    protected function afterPaymentAttempt(Order $order): void
    {
        $this->order = $order->load(['items', 'payment', 'invoices', 'creditNotes', 'refunds']);
    }

    /**
     * The shipping address only matters when something is delivered: a shippable item, a chosen
     * shipping method or an existing shipment. Digital and service orders copy the billing
     * address into the shipping columns, which would otherwise show up as a second address.
     * Orders whose items are unknown (no lines, or a product that no longer exists) keep it.
     *
     * @param  list<FulfillmentShipmentView>  $shipments
     */
    private function hasShippableContent(array $shipments): bool
    {
        if ($shipments !== []
            || filled($this->order->shipping_method_label)
            || filled($this->order->shipping_carrier_id)
            || (int) $this->order->shipping_amount > 0
        ) {
            return true;
        }

        $this->order->loadMissing('items.product.capabilities');
        if ($this->order->items->isEmpty()) {
            return true;
        }

        return $this->order->items->contains(
            static fn ($item): bool => $item->product === null || $item->product->hasCapability('shippable'),
        );
    }

    public function render(ThemeManager $themes, OrderFulfillmentPresenter $fulfillment): View
    {
        $theme = $themes->active();
        $shipments = $fulfillment->forOrder($this->order);

        return view($theme->view('account.orders.show'), [
            'theme' => $theme,
            'order' => $this->order,
            'shipments' => $shipments,
            'showShipping' => $this->hasShippableContent($shipments),
            'accountSection' => 'orders',
            'paymentOptions' => $this->paymentGatewayOptions(),
        ])->layout($theme->view('layouts.storefront'), [
            'title' => __('customer.account.order_title', ['number' => $this->order->number]),
            'theme' => $theme,
        ]);
    }
}
