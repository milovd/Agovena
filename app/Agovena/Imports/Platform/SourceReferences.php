<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Resolves a source record's references (its customer, order, product) to the Agovena records
 * this import or an earlier import of the same source created or linked. Lookups are cached for
 * the run, which keeps a large import from querying the same customer thousands of times.
 */
final class SourceReferences
{
    /** @var array<string, array{0: string, 1: int}> */
    private array $known = [];

    public function __construct(private readonly string $source) {}

    public function remember(string $entity, string $id, string $modelType, int $modelId): void
    {
        $this->known[$entity.'|'.$id] = [$modelType, $modelId];
    }

    /** @return array{0: string, 1: int}|null */
    public function find(string $entity, mixed $id): ?array
    {
        $id = trim(is_scalar($id) ? (string) $id : '');
        if ($id === '') {
            return null;
        }

        $key = $entity.'|'.$id;
        if (isset($this->known[$key])) {
            return $this->known[$key];
        }

        $row = DB::table('import_rows')
            ->join('import_runs', 'import_runs.id', '=', 'import_rows.import_run_id')
            ->where('import_runs.source', $this->source)
            ->where('import_rows.entity', $entity)
            ->where('import_rows.external_id', $this->source.':'.$id)
            ->whereIn('import_rows.status', ['imported', 'linked'])
            ->orderByDesc('import_rows.id')
            ->first(['import_rows.imported_model_type', 'import_rows.imported_model_id']);
        if ($row === null || $row->imported_model_type === null || $row->imported_model_id === null) {
            return null;
        }

        return $this->known[$key] = [(string) $row->imported_model_type, (int) $row->imported_model_id];
    }

    /** @return array{0: string, 1: int} */
    public function require(string $entity, mixed $id): array
    {
        return $this->find($entity, $id)
            ?? throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $entity)).' reference was not imported.');
    }

    public function customer(mixed $id): Customer
    {
        [, $userId] = $this->require('customer', $id);
        $customer = User::query()->find($userId)?->customer;

        return $customer ?? throw new InvalidArgumentException('Customer reference was not imported.');
    }

    public function product(mixed $id): Product
    {
        [, $productId] = $this->require('product', $id);

        return Product::query()->find($productId)
            ?? throw new InvalidArgumentException('Product reference was not imported.');
    }

    public function optionalProduct(mixed $id): ?Product
    {
        return $this->filled($id) ? $this->product($id) : null;
    }

    public function order(mixed $id): Order
    {
        [, $orderId] = $this->require('order', $id);

        return Order::query()->find($orderId)
            ?? throw new InvalidArgumentException('Order reference was not imported.');
    }

    public function optionalOrder(mixed $id): ?Order
    {
        return $this->filled($id) ? $this->order($id) : null;
    }

    public function filled(mixed $id): bool
    {
        return is_scalar($id) && trim((string) $id) !== '';
    }
}
