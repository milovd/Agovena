<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Physical\Enums\ReturnRequestStatus;
use App\Agovena\Physical\Enums\ShipmentStatus;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\Models\Shipment;
use App\Http\Resources\Api\V1\Admin\AdminReturnResource;
use App\Http\Resources\Api\V1\Admin\AdminShipmentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Read access to the physical goods capability: return requests and shipments.
 * Fulfilment actions (approving returns, buying labels) stay in Admin.
 */
final class FulfilmentController
{
    public function returns(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ReturnRequestStatus::class)],
            'order_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
        ]);

        $query = ReturnRequest::query()->with('items');
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        foreach (['order_id', 'customer_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, (int) $filters[$column]);
            }
        }

        return AdminReturnResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['customer_email', 'reason'],
            ['id', 'status', 'requested_at', 'created_at'],
        ));
    }

    public function showReturn(ReturnRequest $returnRequest): AdminReturnResource
    {
        return new AdminReturnResource($returnRequest->load('items'));
    }

    public function shipments(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ShipmentStatus::class)],
            'order_id' => ['nullable', 'integer'],
        ]);

        $query = Shipment::query()->with('items');
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['order_id'] ?? null)) {
            $query->where('order_id', (int) $filters['order_id']);
        }

        return AdminShipmentResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['tracking_number', 'carrier_name', 'external_ref'],
            ['id', 'status', 'shipped_at', 'delivered_at', 'created_at'],
        ));
    }

    public function showShipment(Shipment $shipment): AdminShipmentResource
    {
        return new AdminShipmentResource($shipment->load('items'));
    }
}
