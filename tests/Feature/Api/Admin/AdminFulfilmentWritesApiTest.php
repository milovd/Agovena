<?php

declare(strict_types=1);

use App\Agovena\Catalog\Capabilities\ProductCapabilityManager;
use App\Agovena\Catalog\Contracts\ProductStock;
use App\Agovena\Physical\Enums\ReturnRequestStatus;
use App\Agovena\Physical\Enums\ShipmentStatus;
use App\Agovena\Physical\Models\ReturnRequest;
use App\Agovena\Physical\Models\ReturnRequestItem;
use App\Agovena\Physical\Models\Shipment;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ApiTokenRequests;
use Tests\Support\CreatesStaff;

uses(CreatesStaff::class, ApiTokenRequests::class);

/**
 * @return array{0: ReturnRequest, 1: Product, 2: int}
 */
function apiReturnRequest(ReturnRequestStatus $status = ReturnRequestStatus::Requested, int $quantity = 2): array
{
    $customer = Customer::factory()->create();
    $product = Product::factory()->active()->create(['price_amount' => 2000]);
    app(ProductCapabilityManager::class)->enable($product, 'physical');
    app(ProductCapabilityManager::class)->enable($product, 'inventory');
    $product = $product->fresh(['capabilities']);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'customer_email' => $customer->email]);
    $line = OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_amount' => 2000, 'line_total_amount' => 2000 * $quantity]);
    $request = ReturnRequest::query()->create([
        'order_id' => $order->id, 'customer_id' => $customer->id, 'customer_email' => $customer->email,
        'status' => $status, 'reason' => 'Damaged', 'requested_at' => now(),
    ]);
    $item = ReturnRequestItem::query()->create(['return_request_id' => $request->id, 'order_item_id' => $line->id, 'quantity' => $quantity]);

    return [$request, $product, (int) $item->id];
}

function apiShipment(ShipmentStatus $status = ShipmentStatus::Pending): Shipment
{
    $customer = Customer::factory()->create();
    $order = Order::factory()->create(['customer_id' => $customer->id, 'customer_email' => $customer->email, 'customer_name' => $customer->name]);

    return Shipment::query()->create(['order_id' => $order->id, 'status' => $status, 'shipping_amount' => 495, 'currency' => 'EUR', 'label_path' => 'labels/secret-label.pdf']);
}

test('management api walks a return through approve, receive, restock and complete', function () {
    $staff = $this->createStaff([], ['returns.view', 'returns.manage']);
    $token = $staff->createToken('Returns', ['returns.manage'])->plainTextToken;
    [$request, $product, $itemId] = apiReturnRequest();
    app(ProductStock::class)->setQuantity($product, 3);
    $base = '/api/v1/admin/returns/'.$request->id;

    $this->asToken($token)->postJson($base.'/approve')->assertOk()->assertJsonPath('data.status', 'approved');
    $this->asToken($token)->postJson($base.'/restock', ['items' => [['id' => $itemId, 'quantity' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
    $this->asToken($token)->postJson($base.'/receive')->assertOk()->assertJsonPath('data.status', 'received');
    $this->asToken($token)->postJson($base.'/restock', ['items' => [['id' => $itemId, 'quantity' => 3]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('restock');
    $this->asToken($token)->postJson($base.'/restock', ['items' => [['id' => $itemId, 'quantity' => 2]]])
        ->assertOk()
        ->assertJsonPath('meta.restocked_units', 2)
        ->assertJsonPath('data.items.0.id', $itemId)
        ->assertJsonPath('data.items.0.restocked_quantity', 2);
    $this->asToken($token)->postJson($base.'/complete')->assertOk()->assertJsonPath('data.status', 'completed');
    $this->asToken($token)->postJson($base.'/approve')->assertUnprocessable()->assertJsonValidationErrors('status');

    $request->refresh();
    expect(app(ProductStock::class)->quantityFor($product->fresh(['capabilities'])))->toBe(5)
        ->and($request->approved_by)->toBe($staff->id)
        ->and($request->received_by)->toBe($staff->id)
        ->and($request->completed_by)->toBe($staff->id)
        ->and(AuditLog::query()->where('action', 'return_request.completed')->where('subject_id', $request->id)->exists())->toBeTrue();
});

test('management api rejects a return with a reason and saves staff notes', function () {
    $staff = $this->createStaff([], ['returns.manage']);
    $token = $staff->createToken('Returns', ['returns.manage'])->plainTextToken;
    [$request] = apiReturnRequest();
    $base = '/api/v1/admin/returns/'.$request->id;

    $this->asToken($token)->patchJson($base, ['staff_notes' => 'Customer called'])
        ->assertOk()
        ->assertJsonPath('data.staff_notes', 'Customer called');
    $this->asToken($token)->postJson($base.'/reject', [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->asToken($token)->postJson($base.'/reject', ['reason' => 'Outside the return window'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.staff_notes', 'Outside the return window');

    expect($request->fresh()->rejected_by)->toBe($staff->id);
});

test('management api moves a shipment through the Admin fulfilment states', function () {
    Mail::fake();
    $staff = $this->createStaff([], ['shipping.manage']);
    $token = $staff->createToken('Shipping', ['shipping.manage'])->plainTextToken;
    $shipment = apiShipment();
    $base = '/api/v1/admin/shipments/'.$shipment->id;

    $this->asToken($token)->postJson($base.'/process')->assertOk()->assertJsonPath('data.status', 'processing');
    $this->asToken($token)->patchJson($base.'/tracking', ['tracking_url' => 'javascript:alert(1)'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tracking_url');
    $this->asToken($token)->patchJson($base.'/tracking', ['carrier_name' => 'PostNL', 'tracking_number' => '3SABC1'])
        ->assertOk()
        ->assertJsonPath('data.carrier_name', 'PostNL')
        ->assertJsonPath('data.tracking_number', '3SABC1');
    $this->asToken($token)->postJson($base.'/ship', ['tracking_url' => 'https://jouw.postnl.nl/track/3SABC1'])
        ->assertOk()
        ->assertJsonPath('data.status', 'shipped')
        ->assertJsonPath('data.carrier_name', 'PostNL')
        ->assertJsonPath('data.tracking_url', 'https://jouw.postnl.nl/track/3SABC1')
        ->assertJsonPath('data.has_label', true)
        ->assertJsonMissingPath('data.label_path');
    $response = $this->asToken($token)->postJson($base.'/deliver')->assertOk()->assertJsonPath('data.status', 'delivered');
    expect($response->getContent())->not->toContain('secret-label');
    $this->asToken($token)->postJson($base.'/cancel')->assertUnprocessable()->assertJsonValidationErrors('status');

    expect(AuditLog::query()->where('action', 'shipment.delivered')->where('subject_id', $shipment->id)->exists())->toBeTrue();
});

test('management api cancels an open shipment and refuses unknown carriers', function () {
    $staff = $this->createStaff([], ['shipping.manage']);
    $token = $staff->createToken('Shipping', ['shipping.manage'])->plainTextToken;
    $shipment = apiShipment();
    $base = '/api/v1/admin/shipments/'.$shipment->id;

    $this->asToken($token)->postJson($base.'/carrier-shipment', [])->assertUnprocessable()->assertJsonValidationErrors('carrier_id');
    $this->asToken($token)->postJson($base.'/carrier-shipment', ['carrier_id' => 'nope'])->assertUnprocessable();
    $this->asToken($token)->postJson($base.'/sync-tracking')->assertOk()->assertJsonPath('data.status', 'pending');
    $this->asToken($token)->postJson($base.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->asToken($token)->postJson($base.'/ship')->assertUnprocessable()->assertJsonValidationErrors('status');
});
