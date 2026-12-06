<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Http\Requests\Api\V1\Admin\DiscountCodeRequest;
use App\Http\Resources\Api\V1\Admin\DiscountCodeResource;
use App\Models\DiscountCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class DiscountsController
{
    private const FIELDS = ['code', 'type', 'value', 'currency', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_customer', 'min_subtotal_amount', 'is_active'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'type' => ['nullable', 'in:fixed,percent'],
        ]);

        $query = DiscountCode::query()->withCount('redemptions');
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }
        if (filled($filters['type'] ?? null)) {
            $query->where('type', $filters['type']);
        }

        return DiscountCodeResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['code'],
            ['id', 'code', 'type', 'value', 'starts_at', 'ends_at', 'is_active', 'created_at'],
        ));
    }

    public function show(DiscountCode $discount): DiscountCodeResource
    {
        return new DiscountCodeResource($discount->loadCount('redemptions'));
    }

    public function store(DiscountCodeRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->normalize($request->validated());
        $data['min_subtotal_amount'] ??= 0;
        $data['is_active'] ??= true;

        $discount = DiscountCode::query()->create($data);
        $audit->log('discount.created', $discount, ['source' => 'api', 'code' => $discount->code]);

        return (new DiscountCodeResource($discount->loadCount('redemptions')))->response()->setStatusCode(201);
    }

    public function update(DiscountCodeRequest $request, DiscountCode $discount, AuditLogger $audit): DiscountCodeResource
    {
        $before = $discount->only(self::FIELDS);
        $discount->fill($this->normalize($request->validated(), $discount))->save();
        $audit->logChange('discount.updated', $discount, $before, $discount->only(self::FIELDS), ['source' => 'api']);

        return new DiscountCodeResource($discount->refresh()->loadCount('redemptions'));
    }

    public function destroy(DiscountCode $discount, AuditLogger $audit): JsonResponse
    {
        if ($discount->redemptions()->exists()) {
            throw ValidationException::withMessages([
                'discount' => [__('admin.discounts.delete_used')],
            ]);
        }

        $snapshot = ['id' => $discount->id, 'code' => $discount->code];
        $discount->delete();
        $audit->log('discount.deleted', null, array_merge($snapshot, ['source' => 'api']));

        return response()->json(['ok' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, ?DiscountCode $existing = null): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        $type = (string) ($data['type'] ?? ($existing === null ? 'fixed' : $existing->type));
        if ($type === 'percent') {
            $data['currency'] = null;
        } elseif (array_key_exists('currency', $data) || $existing === null) {
            $data['currency'] = filled($data['currency'] ?? null) ? strtoupper((string) $data['currency']) : null;
        }
        foreach (['starts_at', 'ends_at'] as $date) {
            if (array_key_exists($date, $data)) {
                $data[$date] = filled($data[$date]) ? $data[$date] : null;
            }
        }

        return $data;
    }
}
