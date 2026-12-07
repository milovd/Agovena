<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\PlanChanges\SavePlanChange;
use App\Http\Requests\Api\V1\Admin\PlanChangeRequest;
use App\Http\Resources\Api\V1\Admin\AdminPlanChangeResource;
use App\Models\ProductPlanChange;
use Illuminate\Http\JsonResponse;

/**
 * Configured plan change paths, saved like the Admin form: one row per product
 * pair, so posting an existing pair updates it (200) instead of creating (201).
 */
final class PlanChangesController
{
    public function store(PlanChangeRequest $request, SavePlanChange $save, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $change = $save->handle([
            'from_product_id' => (int) $data['from_product_id'],
            'to_product_id' => (int) $data['to_product_id'],
            'change_type' => (string) $data['change_type'],
            'timing' => (string) $data['timing'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);
        $audit->log($change->wasRecentlyCreated ? 'plan_change.created' : 'plan_change.updated', $change, [
            'source' => 'api',
            'from_product_id' => $change->from_product_id,
            'to_product_id' => $change->to_product_id,
        ]);

        return (new AdminPlanChangeResource($change->refresh()))
            ->response()
            ->setStatusCode($change->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(ProductPlanChange $planChange, AuditLogger $audit): JsonResponse
    {
        $snapshot = $planChange->only(['id', 'from_product_id', 'to_product_id', 'change_type', 'timing']);
        $planChange->delete();
        $audit->log('plan_change.deleted', null, [...$snapshot, 'source' => 'api']);

        return response()->json(['ok' => true]);
    }
}
