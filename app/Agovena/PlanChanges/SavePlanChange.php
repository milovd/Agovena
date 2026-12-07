<?php

declare(strict_types=1);

namespace App\Agovena\PlanChanges;

use App\Models\ProductPlanChange;
use Illuminate\Validation\Rule;

/**
 * Upgrade, downgrade and switch paths between products. One row per product pair:
 * saving an existing pair updates it.
 */
final class SavePlanChange
{
    public const CHANGE_TYPES = ['upgrade', 'downgrade', 'switch'];

    public const TIMINGS = ['immediate', 'next_period'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_product_id' => ['required', 'integer', 'different:to_product_id', Rule::exists('products', 'id')],
            'to_product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'change_type' => ['required', Rule::in(self::CHANGE_TYPES)],
            'timing' => ['required', Rule::in(self::TIMINGS)],
            'is_active' => ['boolean'],
            'sort' => ['integer', 'min:0'],
        ];
    }

    /**
     * @param  array{from_product_id: int, to_product_id: int, change_type: string, timing: string, is_active?: bool, sort?: int}  $data
     */
    public function handle(array $data): ProductPlanChange
    {
        return ProductPlanChange::query()->updateOrCreate([
            'from_product_id' => $data['from_product_id'],
            'to_product_id' => $data['to_product_id'],
        ], $data);
    }
}
