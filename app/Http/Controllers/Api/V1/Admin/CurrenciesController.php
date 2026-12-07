<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Money\CurrencyCatalog;
use App\Agovena\Settings\SettingsRepository;
use App\Http\Resources\Api\V1\Admin\AdminCurrencyResource;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Store currencies with the same rules as the Admin currency screen: an ISO
 * code, display affixes, precision and an exchange rate against the base
 * currency (always 1 for the base currency itself).
 */
final class CurrenciesController
{
    private const FIELDS = ['code', 'name', 'prefix', 'suffix', 'precision', 'exchange_rate', 'is_active'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['is_active' => ['nullable', 'boolean']]);
        $query = Currency::query();
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        return AdminCurrencyResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['code', 'name'],
            ['id', 'code', 'name', 'is_active', 'created_at'],
            'code',
        ));
    }

    public function show(Currency $currency): AdminCurrencyResource
    {
        return new AdminCurrencyResource($currency);
    }

    public function store(Request $request, CurrencyCatalog $catalog, SettingsRepository $settings, AuditLogger $audit): JsonResponse
    {
        $data = $this->validated($request->only(self::FIELDS), null, $settings);
        $currency = Currency::query()->create($data);
        $catalog->forget($currency->code);
        $audit->log('currency.created', $currency, ['code' => $currency->code, 'source' => 'api']);

        return (new AdminCurrencyResource($currency))->response()->setStatusCode(201);
    }

    public function update(Request $request, Currency $currency, CurrencyCatalog $catalog, SettingsRepository $settings, AuditLogger $audit): AdminCurrencyResource
    {
        $before = $currency->only(self::FIELDS);
        $input = array_merge([
            'code' => $currency->code,
            'name' => $currency->name,
            'prefix' => $currency->prefix,
            'suffix' => $currency->suffix,
            'precision' => $currency->normalizedPrecision(),
            'exchange_rate' => (string) $currency->exchange_rate,
            'is_active' => $currency->is_active,
        ], $request->only(self::FIELDS));
        $data = $this->validated($input, (int) $currency->id, $settings);

        $previousCode = $currency->code;
        $currency->update($data);
        $catalog->forget($previousCode);
        $catalog->forget($currency->code);
        $audit->logChange('currency.updated', $currency, $before, $currency->only(self::FIELDS), ['source' => 'api']);

        return new AdminCurrencyResource($currency->refresh());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validated(array $input, ?int $ignoreId, SettingsRepository $settings): array
    {
        $input['code'] = strtoupper(trim((string) ($input['code'] ?? '')));
        $base = strtoupper((string) $settings->get('general', 'base_currency', 'EUR'));
        if ($input['code'] === $base) {
            $input['exchange_rate'] = '1.00000000';
        }

        $data = validator($input, [
            'code' => ['required', 'string', 'size:3', 'alpha', Rule::unique('currencies', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:16'],
            'suffix' => ['nullable', 'string', 'max:16'],
            'precision' => ['required', 'integer', 'min:0', 'max:6'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['boolean'],
        ])->validate();

        $data['prefix'] = $data['prefix'] ?? '';
        $data['suffix'] = $data['suffix'] ?? '';
        $data['exchange_rate'] = bcadd((string) $data['exchange_rate'], '0', 8);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }
}
