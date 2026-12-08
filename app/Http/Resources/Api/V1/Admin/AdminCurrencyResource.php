<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Settings\SettingsRepository;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Currency
 */
final class AdminCurrencyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Currency $currency */
        $currency = $this->resource;
        $base = strtoupper((string) app(SettingsRepository::class)->get('general', 'base_currency', 'EUR'));
        /** @var numeric-string $rate the column is cast to decimal:8 */
        $rate = (string) ($currency->exchange_rate ?? '1');

        return [
            'id' => $currency->id,
            'code' => $currency->code,
            'name' => $currency->name,
            'prefix' => $currency->prefix,
            'suffix' => $currency->suffix,
            'precision' => $currency->normalizedPrecision(),
            'exchange_rate' => bcadd($rate, '0', 8),
            'is_active' => $currency->is_active,
            'is_base' => strtoupper($currency->code) === $base,
            'created_at' => $currency->created_at?->toIso8601String(),
            'updated_at' => $currency->updated_at?->toIso8601String(),
        ];
    }
}
