<?php

declare(strict_types=1);

namespace App\Agovena\Imports;

use App\Models\Customer;
use App\Models\ImportRow;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Resolves the records a candidate refers to that an earlier run of the same source imported,
 * such as its customer, order or product. Core's own entities and Module import targets use it,
 * so every entity follows the same mapping rules: a reference is looked up by its source
 * identifier within the same source, and a missing or deleted reference fails the row.
 *
 * Every failure is an InvalidArgumentException with a message that is safe to store on the
 * import row.
 */
final class ImportReferences
{
    /** The source a candidate comes from: the namespace of its external id ("csv" in "csv:42"). */
    public function source(ImportCandidate $candidate): string
    {
        return Str::before($candidate->externalId, ':');
    }

    /**
     * The import row key for a reference: the source identifier in the current source's
     * namespace. A reference that names another source is refused.
     */
    public function key(string $value, string $source): string
    {
        if (! str_contains($value, ':')) {
            return $source.':'.$value;
        }

        if (Str::before($value, ':') !== $source) {
            throw new InvalidArgumentException('Imported dependency source does not match the current import.');
        }

        return $value;
    }

    /**
     * The latest successful import of this key as this model type, within the same source. A
     * row linked to a record Agovena already had (an import from another platform can map a
     * source customer or product to an existing one) resolves like an imported one.
     */
    public function importedRow(string $externalId, string $modelType, string $source): ImportRow
    {
        $row = ImportRow::query()
            ->where('external_id', $externalId)
            ->whereIn('status', ['imported', 'linked'])
            ->where('imported_model_type', $modelType)
            ->whereHas('run', fn ($query) => $query->where('source', $source))
            ->latest('id')
            ->first();
        if ($row === null) {
            throw new InvalidArgumentException('Imported dependency mapping is unavailable.');
        }

        return $row;
    }

    /**
     * The id of the model imported for a reference of the candidate's source.
     *
     * @param  class-string  $modelType
     */
    public function importedModelId(ImportCandidate $candidate, string $value, string $modelType): int
    {
        $source = $this->source($candidate);

        return (int) $this->importedRow($this->key($value, $source), $modelType, $source)->imported_model_id;
    }

    /** The imported customer named by the candidate's customer_external_id. */
    public function customer(ImportCandidate $candidate): Customer
    {
        $externalId = trim((string) ($candidate->payload['customer_external_id'] ?? ''));
        if ($externalId === '') {
            throw new InvalidArgumentException('Imported customer mapping is required.');
        }
        $customer = User::query()->find($this->importedModelId($candidate, $externalId, User::class))?->customer;
        if ($customer === null) {
            throw new InvalidArgumentException('Imported customer mapping is unavailable.');
        }

        return $customer;
    }

    /** The imported order named by the candidate's order_external_id. */
    public function order(ImportCandidate $candidate): Order
    {
        $externalId = trim((string) ($candidate->payload['order_external_id'] ?? ''));
        if ($externalId === '') {
            throw new InvalidArgumentException('Imported order mapping is required.');
        }
        $order = Order::query()->find($this->importedModelId($candidate, $externalId, Order::class));
        if ($order === null) {
            throw new InvalidArgumentException('Imported order mapping is unavailable.');
        }

        return $order;
    }

    /** Like order(), or null when the candidate names no order. */
    public function optionalOrder(ImportCandidate $candidate): ?Order
    {
        $externalId = trim((string) ($candidate->payload['order_external_id'] ?? ''));
        if ($externalId === '') {
            return null;
        }

        return $this->order($candidate);
    }

    /** The imported product named by the candidate's product_external_id. */
    public function product(ImportCandidate $candidate): Product
    {
        $externalId = trim((string) ($candidate->payload['product_external_id'] ?? ''));
        if ($externalId === '') {
            throw new InvalidArgumentException('Imported product mapping is required.');
        }
        $product = Product::query()->find($this->importedModelId($candidate, $externalId, Product::class));
        if ($product === null) {
            throw new InvalidArgumentException('Imported product mapping is unavailable.');
        }

        return $product;
    }

    /** Like product(), or null when the candidate names no product. */
    public function optionalProduct(ImportCandidate $candidate): ?Product
    {
        $externalId = trim((string) ($candidate->payload['product_external_id'] ?? ''));
        if ($externalId === '') {
            return null;
        }

        return $this->product($candidate);
    }

    /**
     * A JSON object or list from a source column, or null when the column is empty.
     *
     * @return array<int|string, mixed>|null
     */
    public function jsonObject(mixed $value, string $label): ?array
    {
        $json = trim((string) ($value ?? ''));
        if ($json === '') {
            return null;
        }
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new InvalidArgumentException($label.' contains invalid JSON.');
        }
        if (! is_array($decoded)) {
            throw new InvalidArgumentException($label.' must be a JSON object or list.');
        }

        return $decoded;
    }
}
