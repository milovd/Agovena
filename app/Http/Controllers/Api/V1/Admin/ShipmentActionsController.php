<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Physical\Models\Shipment;
use App\Agovena\Physical\ShipmentService;
use App\Http\Requests\Api\V1\Admin\CarrierShipmentRequest;
use App\Http\Requests\Api\V1\Admin\ShipmentTrackingRequest;
use App\Http\Resources\Api\V1\Admin\AdminShipmentResource;

/**
 * Shipment fulfilment actions from the Admin order fulfilment panel
 * (ShipmentService). Label files are never exposed; responses only say has_label.
 */
final class ShipmentActionsController
{
    public function __construct(
        private readonly ShipmentService $shipments,
        private readonly AuditLogger $audit,
    ) {}

    public function process(Shipment $shipment): AdminShipmentResource
    {
        return $this->respond('shipment.processing', $this->shipments->markProcessing($shipment));
    }

    public function ship(ShipmentTrackingRequest $request, Shipment $shipment): AdminShipmentResource
    {
        $shipment = $this->shipments->markShipped(
            $shipment,
            $request->value('carrier_name'),
            $request->value('tracking_number'),
            $request->value('tracking_url'),
        );

        return $this->respond('shipment.shipped', $shipment);
    }

    public function deliver(Shipment $shipment): AdminShipmentResource
    {
        return $this->respond('shipment.delivered', $this->shipments->markDelivered($shipment));
    }

    public function cancel(Shipment $shipment): AdminShipmentResource
    {
        return $this->respond('shipment.cancelled', $this->shipments->cancel($shipment));
    }

    /** Only the submitted fields change; the others keep their current value. */
    public function tracking(ShipmentTrackingRequest $request, Shipment $shipment): AdminShipmentResource
    {
        $current = [
            'carrier_name' => $shipment->carrier_name,
            'tracking_number' => $shipment->tracking_number,
            'tracking_url' => $shipment->tracking_url,
        ];
        foreach (ShipmentTrackingRequest::FIELDS as $field) {
            if ($request->has($field)) {
                $current[$field] = $request->value($field);
            }
        }

        $shipment = $this->shipments->updateTracking($shipment, $current['carrier_name'], $current['tracking_number'], $current['tracking_url']);

        return $this->respond('shipment.tracking_updated', $shipment);
    }

    public function carrierShipment(CarrierShipmentRequest $request, Shipment $shipment): AdminShipmentResource
    {
        $shipment = $this->shipments->dispatchCarrier($shipment, (string) $request->validated('carrier_id'));

        return $this->respond('shipment.carrier_dispatched', $shipment);
    }

    public function syncTracking(Shipment $shipment): AdminShipmentResource
    {
        return $this->respond('shipment.tracking_synced', $this->shipments->syncTracking($shipment));
    }

    private function respond(string $action, Shipment $shipment): AdminShipmentResource
    {
        $this->audit->log($action, $shipment, ['source' => 'api', 'status' => $shipment->status->value]);

        return new AdminShipmentResource($shipment->load('items'));
    }
}
