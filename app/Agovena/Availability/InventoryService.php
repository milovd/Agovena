<?php

declare(strict_types=1);

namespace App\Agovena\Availability;

use App\Agovena\Availability\Models\InventoryReservation;
use App\Agovena\Availability\Models\InventoryStock;
use App\Events\ProductStockChanged;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public function __construct(private readonly CapacityProviderRegistry $providers) {}

    public function quantityFor(Product $product): int
    {
        $stock = InventoryStock::query()->where('product_id', $product->id)->first();
        if (! $stock instanceof InventoryStock) {
            return 0;
        }

        return $stock->quantity;
    }

    public function ensureStockRow(Product $product): InventoryStock
    {
        return InventoryStock::query()->firstOrCreate(
            ['product_id' => $product->id],
            [
                'quantity' => 0,
                'availability_mode' => AvailabilityMode::Finite,
                'track_stock' => true,
                'allow_oversell' => false,
            ],
        );
    }

    public function setQuantity(Product $product, int $quantity, bool $trackStock = true, bool $allowOversell = false): InventoryStock
    {
        $stock = $this->ensureStockRow($product);
        $stock->track_stock = $trackStock;
        $stock->allow_oversell = $allowOversell;

        return $this->writeQuantity($product, $stock, $quantity);
    }

    /**
     * Change only the quantity and keep the product's stock policy (track_stock, allow_oversell).
     */
    public function setQuantityKeepingPolicy(Product $product, int $quantity): InventoryStock
    {
        return $this->writeQuantity($product, $this->ensureStockRow($product), $quantity);
    }

    private function writeQuantity(Product $product, InventoryStock $stock, int $quantity): InventoryStock
    {
        $previousQuantity = $stock->quantity;
        $stock->quantity = max(0, $quantity);
        $stock->save();

        if ($previousQuantity !== $stock->quantity) {
            ProductStockChanged::dispatch($product, $previousQuantity, $stock->quantity);
        }

        return $stock;
    }

    public function setAvailabilityMode(Product $product, AvailabilityMode $mode, ?string $providerKey = null): InventoryStock
    {
        $stock = $this->ensureStockRow($product);
        $stock->availability_mode = $mode;
        $stock->provider_key = $providerKey;
        $stock->track_stock = $mode === AvailabilityMode::Finite;
        $stock->save();

        return $stock;
    }

    public function assertAvailable(Product $product, int $quantity): void
    {
        if (! $product->hasCapability('inventory')) {
            return;
        }

        $stock = InventoryStock::query()->where('product_id', $product->id)->first();
        if ($stock === null) {
            throw ValidationException::withMessages([
                'product' => __('inventory::errors.not_configured'),
            ]);
        }

        $available = match ($stock->availability_mode) {
            AvailabilityMode::Unlimited => true,
            AvailabilityMode::Finite => $stock->isAvailable($quantity),
            AvailabilityMode::ProviderCapacity => $stock->provider_key !== null
                && ($provider = $this->providers->get($stock->provider_key)) !== null
                && $provider->canFulfil($product, $quantity),
        };

        if (! $available) {
            throw ValidationException::withMessages([
                'product' => __('inventory::errors.insufficient_stock'),
            ]);
        }
    }

    public function reserve(Product $product, int $orderId, int $orderItemId, int $quantity): InventoryReservation
    {
        if (! $product->hasCapability('inventory') || $quantity < 1) {
            throw ValidationException::withMessages([
                'product' => __('inventory::errors.not_configured'),
            ]);
        }

        return DB::transaction(function () use ($product, $orderId, $orderItemId, $quantity): InventoryReservation {
            $existing = InventoryReservation::query()->where('order_item_id', $orderItemId)->lockForUpdate()->first();
            if ($existing instanceof InventoryReservation) {
                return $existing;
            }

            $stock = InventoryStock::query()->where('product_id', $product->id)->lockForUpdate()->first();
            if ($stock === null || ! $stock->isAvailable($quantity)) {
                throw ValidationException::withMessages([
                    'product' => __('inventory::errors.insufficient_stock'),
                ]);
            }

            $previousQuantity = $stock->quantity;
            $stock->quantity -= $quantity;
            $stock->save();
            ProductStockChanged::dispatch($product, $previousQuantity, $stock->quantity);

            return InventoryReservation::query()->create([
                'order_id' => $orderId,
                'order_item_id' => $orderItemId,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'status' => 'reserved',
                'reserved_at' => now(),
            ]);
        });
    }

    /**
     * Puts the reserved stock of one order line back and drops its reservation, so the line can be
     * changed or removed and, if needed, reserved again. Used when staff edit an unpaid order.
     */
    public function releaseForItem(int $orderItemId): void
    {
        DB::transaction(function () use ($orderItemId): void {
            $reservation = InventoryReservation::query()
                ->where('order_item_id', $orderItemId)
                ->lockForUpdate()
                ->first();
            if ($reservation === null) {
                return;
            }

            if ($reservation->getAttribute('status') === 'reserved') {
                $stock = InventoryStock::query()->where('product_id', $reservation->product_id)->lockForUpdate()->first();
                if ($stock !== null && $stock->track_stock) {
                    $previousQuantity = $stock->quantity;
                    $stock->quantity += $reservation->quantity;
                    $stock->save();
                    ProductStockChanged::dispatch($stock->product, $previousQuantity, $stock->quantity);
                }
            }

            $reservation->delete();
        });
    }

    public function releaseForOrder(Order $order): int
    {
        return DB::transaction(function () use ($order): int {
            $released = 0;
            $reservations = InventoryReservation::query()
                ->where('order_id', $order->id)
                ->where('status', 'reserved')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $stock = InventoryStock::query()->where('product_id', $reservation->product_id)->lockForUpdate()->first();
                if ($stock !== null && $stock->track_stock) {
                    $previousQuantity = $stock->quantity;
                    $stock->quantity += $reservation->quantity;
                    $stock->save();
                    ProductStockChanged::dispatch($stock->product, $previousQuantity, $stock->quantity);
                }

                $reservation->forceFill([
                    'status' => 'released',
                    'released_at' => now(),
                ])->save();
                $released++;
            }

            return $released;
        });
    }

    public function decrement(Product $product, int $quantity): void
    {
        if (! $product->hasCapability('inventory') || $quantity < 1) {
            return;
        }

        DB::transaction(function () use ($product, $quantity): void {
            /** @var InventoryStock|null $stock */
            $stock = InventoryStock::query()->where('product_id', $product->id)->lockForUpdate()->first();
            if ($stock === null || ! $stock->track_stock) {
                return;
            }

            if (! $stock->allow_oversell && $stock->quantity < $quantity) {
                throw ValidationException::withMessages([
                    'product' => __('inventory::errors.insufficient_stock'),
                ]);
            }

            $previousQuantity = $stock->quantity;
            $stock->quantity = max(0, $stock->quantity - $quantity);
            $stock->save();
            if ($previousQuantity !== $stock->quantity) {
                ProductStockChanged::dispatch($product, $previousQuantity, $stock->quantity);
            }
        });
    }

    public function increment(Product $product, int $quantity): void
    {
        if (! $product->hasCapability('inventory') || $quantity < 1) {
            return;
        }

        DB::transaction(function () use ($product, $quantity): void {
            /** @var InventoryStock|null $stock */
            $stock = InventoryStock::query()->where('product_id', $product->id)->lockForUpdate()->first();
            if ($stock === null || ! $stock->track_stock) {
                return;
            }

            $previousQuantity = $stock->quantity;
            $stock->quantity += $quantity;
            $stock->save();
            ProductStockChanged::dispatch($stock->product, $previousQuantity, $stock->quantity);
        });
    }
}
