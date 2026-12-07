<?php

declare(strict_types=1);

namespace App\Agovena\Cart;

use App\Agovena\Catalog\Options\CartLineKey;

/**
 * A request-scoped cart that is never persisted. Staff order creation fills it with
 * the requested lines so PlaceOrder prices, validates and places them exactly like a
 * storefront checkout, without touching any customer's session or token cart.
 */
final class InMemoryCartRepository implements CartRepository
{
    /** @var array<string, CartLine> */
    private array $lines = [];

    public function lines(): array
    {
        return array_values($this->lines);
    }

    public function add(int $productId, int $quantity = 1, array $selections = []): void
    {
        if ($quantity < 1) {
            return;
        }

        $normalized = CartLineKey::normalize($selections);
        $line = new CartLine($productId, $quantity, $normalized);
        $existing = $this->lines[$line->lineKey] ?? null;
        $this->lines[$line->lineKey] = $existing === null
            ? $line
            : new CartLine($productId, $existing->quantity + $quantity, $normalized);
    }

    public function update(string $lineKey, int $quantity): void
    {
        $existing = $this->lines[$lineKey] ?? null;
        if ($existing === null) {
            return;
        }

        if ($quantity < 1) {
            unset($this->lines[$lineKey]);

            return;
        }

        $this->lines[$lineKey] = new CartLine($existing->productId, $quantity, $existing->selections);
    }

    public function remove(string $lineKey): void
    {
        unset($this->lines[$lineKey]);
    }

    public function clear(): void
    {
        $this->lines = [];
    }
}
