<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Http\Resources\Api\V1\Admin\AdminTaxRateResource;
use App\Models\TaxRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Merchant tax rates with the same rules as the Admin tax screen. A disabled
 * rate is a zero rate that switches tax off for one country.
 */
final class TaxRatesController
{
    private const FIELDS = ['name', 'rate_bps', 'country', 'region', 'is_active', 'is_disabled', 'applies_to_shipping'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['country' => ['nullable', 'string', 'size:2']]);
        $query = TaxRate::query();
        if (filled($filters['country'] ?? null)) {
            $query->where('country', strtoupper((string) $filters['country']));
        }

        return AdminTaxRateResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['name', 'country'],
            ['id', 'name', 'country', 'rate_bps', 'created_at'],
            'country',
        ));
    }

    public function show(TaxRate $taxRate): AdminTaxRateResource
    {
        return new AdminTaxRateResource($taxRate);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $rate = TaxRate::query()->create($this->validated($request->only(self::FIELDS), null));
        $audit->log('tax_rate.created', $rate, ['name' => $rate->name, 'country' => $rate->country, 'source' => 'api']);

        return (new AdminTaxRateResource($rate))->response()->setStatusCode(201);
    }

    public function update(Request $request, TaxRate $taxRate, AuditLogger $audit): AdminTaxRateResource
    {
        $before = $taxRate->only(self::FIELDS);
        $input = array_merge($before, $request->only(self::FIELDS));
        $taxRate->update($this->validated($input, (int) $taxRate->id));
        $audit->logChange('tax_rate.updated', $taxRate, $before, $taxRate->only(self::FIELDS), ['source' => 'api']);

        return new AdminTaxRateResource($taxRate->refresh());
    }

    public function destroy(TaxRate $taxRate, AuditLogger $audit): JsonResponse
    {
        $snapshot = $taxRate->only(['id', 'name', 'country', 'rate_bps']);
        $taxRate->delete();
        $audit->log('tax_rate.deleted', null, array_merge($snapshot, ['source' => 'api']));

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validated(array $input, ?int $ignoreId): array
    {
        $input['country'] = strtoupper(trim((string) ($input['country'] ?? '')));
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'rate_bps' => ['required', 'integer', 'min:0', 'max:100000'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'region' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'is_disabled' => ['boolean'],
            'applies_to_shipping' => ['boolean'],
        ];
        if ($input['country'] !== '') {
            $rules['country'][] = Rule::unique('tax_rates', 'country')->ignore($ignoreId);
        }

        $data = validator($input, $rules)->validate();
        $data['country'] = ($data['country'] ?? '') !== '' ? $data['country'] : null;
        $data['region'] = ($data['region'] ?? '') !== '' ? $data['region'] : null;
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['is_disabled'] = (bool) ($data['is_disabled'] ?? false);
        $data['applies_to_shipping'] = (bool) ($data['applies_to_shipping'] ?? false);
        if ($data['is_disabled']) {
            $data['rate_bps'] = 0;
            if ($data['country'] === null) {
                throw ValidationException::withMessages(['country' => __('admin.taxes.disable_requires_country')]);
            }
        }

        return $data;
    }
}
