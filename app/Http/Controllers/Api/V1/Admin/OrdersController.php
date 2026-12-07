<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Customer\AddressData;
use App\Agovena\Orders\CancelUnpaidOrder;
use App\Agovena\Orders\ChangeOrderCustomer;
use App\Agovena\Orders\DeleteOrder;
use App\Agovena\Orders\Lines\OrderLineDraft;
use App\Agovena\Orders\PlaceStaffOrder;
use App\Agovena\Orders\SaveOrderChanges;
use App\Agovena\Orders\UnpaidOrderCancelSource;
use App\Agovena\Payments\RecordManualPayment;
use App\Agovena\Payments\RecordRefund;
use App\Enums\OrderStatus;
use App\Http\Requests\Api\V1\Admin\ChangeOrderCustomerRequest;
use App\Http\Requests\Api\V1\Admin\RecordOrderPaymentRequest;
use App\Http\Requests\Api\V1\Admin\RecordRefundRequest;
use App\Http\Requests\Api\V1\Admin\StoreOrderRequest;
use App\Http\Requests\Api\V1\Admin\UpdateOrderRequest;
use App\Http\Resources\Api\V1\Admin\AdminOrderResource;
use App\Http\Resources\Api\V1\Admin\AdminRefundResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OrdersController
{
    private const RELATIONS = ['items', 'payment.refunds', 'invoices', 'creditNotes'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'customer_id' => ['nullable', 'integer'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
        ]);

        $query = Order::query()->with(self::RELATIONS);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
        if (filled($filters['created_from'] ?? null)) {
            $query->where('created_at', '>=', $filters['created_from']);
        }
        if (filled($filters['created_to'] ?? null)) {
            $query->where('created_at', '<=', $filters['created_to']);
        }

        return AdminOrderResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'customer_name', 'customer_email'],
            ['id', 'number', 'status', 'total_amount', 'created_at', 'updated_at'],
        ));
    }

    public function show(Order $order): AdminOrderResource
    {
        return new AdminOrderResource($order->load(self::RELATIONS));
    }

    public function store(StoreOrderRequest $request, PlaceStaffOrder $place): JsonResponse
    {
        $customer = Customer::query()->findOrFail((int) $request->validated('customer_id'));

        $items = [];
        foreach (array_values((array) $request->validated('items')) as $item) {
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'options' => is_array($item['options'] ?? null) ? $item['options'] : [],
            ];
        }

        $billing = $request->validated('billing');
        $shipping = $request->validated('shipping');
        $result = $place->handle($this->staff($request), $customer, $items, [
            'billing' => is_array($billing) ? AddressData::fromArray($billing) : null,
            'shipping' => is_array($shipping) ? AddressData::fromArray($shipping) : null,
            'shipping_same_as_billing' => (bool) $request->validated('shipping_same_as_billing', true),
            'shipping_method_id' => $request->filled('shipping_method_id') ? (int) $request->validated('shipping_method_id') : null,
            'payment_method' => $this->nullableString($request->validated('payment_method')),
            'discount_code' => $this->nullableString($request->validated('discount_code')),
            'apply_credit' => (bool) $request->validated('apply_credit', false),
            'idempotency_key' => $this->nullableString($request->validated('idempotency_key')),
        ]);

        return (new AdminOrderResource($result['order']->load(self::RELATIONS)))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    public function update(UpdateOrderRequest $request, Order $order, SaveOrderChanges $save): AdminOrderResource
    {
        $data = $request->validated();
        $lines = null;
        if (isset($data['lines']) && is_array($data['lines'])) {
            $lines = array_map(static fn (array $line): OrderLineDraft => new OrderLineDraft(
                isset($line['id']) ? (int) $line['id'] : null,
                (int) $line['product_id'],
                (int) $line['quantity'],
                (int) $line['unit_amount'],
            ), array_values($data['lines']));
        }

        $save->handle($order, $this->staff($request), null, $this->orderAttributes($order, $data), $lines);

        return new AdminOrderResource($order->refresh()->load(self::RELATIONS));
    }

    public function changeCustomer(ChangeOrderCustomerRequest $request, Order $order, ChangeOrderCustomer $change): AdminOrderResource
    {
        $customer = Customer::query()->findOrFail((int) $request->validated('customer_id'));
        $order = $change->handle($order, $customer, $this->staff($request));

        return new AdminOrderResource($order->load(self::RELATIONS));
    }

    public function recordPayment(RecordOrderPaymentRequest $request, Order $order, RecordManualPayment $action): AdminOrderResource
    {
        $action->handle($order, $this->staff($request), $request->validated('reference'));

        return new AdminOrderResource($order->refresh()->load(self::RELATIONS));
    }

    public function refund(RecordRefundRequest $request, Order $order, RecordRefund $action): JsonResponse
    {
        $payment = $order->payment;
        if ($payment === null) {
            throw ValidationException::withMessages(['payment' => __('api.admin.no_payment')]);
        }

        $refund = $action->handle(
            $payment,
            $this->staff($request),
            (int) $request->validated('amount'),
            (string) $request->validated('reason'),
            $request->filled('credit_note_id') ? (int) $request->validated('credit_note_id') : null,
        );

        return (new AdminRefundResource($refund))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, Order $order, CancelUnpaidOrder $cancel): AdminOrderResource
    {
        $order = $cancel->handle($order, UnpaidOrderCancelSource::Staff, $this->staff($request));

        return new AdminOrderResource($order->load(self::RELATIONS));
    }

    public function destroy(Request $request, Order $order, DeleteOrder $delete): JsonResponse
    {
        $delete->handle($order, $this->staff($request));

        return response()->json(['ok' => true]);
    }

    /**
     * Same attribute mapping as the Admin order editor. Only the submitted keys are
     * changed; with shipping_same_as_billing the shipping address follows the billing
     * address as it will be after this request.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function orderAttributes(Order $order, array $data): array
    {
        $attributes = [];
        foreach (['customer_name', 'customer_email'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = trim((string) $data[$key]);
            }
        }
        if (array_key_exists('due_at', $data)) {
            $attributes['due_at'] = $data['due_at'];
        }

        foreach (['billing', 'shipping'] as $type) {
            $address = $data[$type] ?? null;
            if (! is_array($address)) {
                continue;
            }
            foreach (UpdateOrderRequest::ADDRESS_FIELDS as $field) {
                if (! array_key_exists($field, $address)) {
                    continue;
                }
                $value = trim((string) ($address[$field] ?? ''));
                $value = $value === '' ? null : $value;
                $attributes[$type.'_'.$field] = $field === 'country' && $value !== null ? strtoupper($value) : $value;
            }
        }

        if (array_key_exists('shipping_same_as_billing', $data)) {
            $same = (bool) $data['shipping_same_as_billing'];
            $attributes['shipping_same_as_billing'] = $same;
            if ($same) {
                foreach (UpdateOrderRequest::ADDRESS_FIELDS as $field) {
                    if (! array_key_exists('billing_'.$field, $attributes)) {
                        $attributes['billing_'.$field] = $order->{'billing_'.$field};
                    }
                }
            }
        }

        return $attributes;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
