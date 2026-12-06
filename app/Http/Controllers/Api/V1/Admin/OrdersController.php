<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Orders\CancelUnpaidOrder;
use App\Agovena\Orders\DeleteOrder;
use App\Agovena\Orders\UnpaidOrderCancelSource;
use App\Agovena\Payments\RecordManualPayment;
use App\Enums\OrderStatus;
use App\Http\Requests\Api\V1\Admin\RecordOrderPaymentRequest;
use App\Http\Resources\Api\V1\Admin\AdminOrderResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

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

    public function recordPayment(RecordOrderPaymentRequest $request, Order $order, RecordManualPayment $action): AdminOrderResource
    {
        $action->handle($order, $this->staff($request), $request->validated('reference'));

        return new AdminOrderResource($order->refresh()->load(self::RELATIONS));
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

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
