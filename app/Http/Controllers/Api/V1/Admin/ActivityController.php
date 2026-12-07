<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogQuery;
use App\Http\Resources\Api\V1\Admin\AdminAuditLogResource;
use App\Http\Resources\Api\V1\Admin\AdminPlanChangeResource;
use App\Http\Resources\Api\V1\Admin\AdminReferralCodeResource;
use App\Http\Resources\Api\V1\Admin\AdminReferralResource;
use App\Models\AuditLog;
use App\Models\ProductPlanChange;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Read-only lists for plan changes, the audit log and referrals, with the same
 * filters and redaction as the Admin screens.
 */
final class ActivityController
{
    public function planChanges(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from_product_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = ProductPlanChange::query();
        if (filled($filters['from_product_id'] ?? null)) {
            $query->where('from_product_id', (int) $filters['from_product_id']);
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        return AdminPlanChangeResource::collection(AdminListQuery::paginate($request, $query, [], ['id', 'sort', 'created_at'], 'sort'));
    }

    public function auditLogs(Request $request, AuditLogQuery $auditQuery): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'category' => ['nullable', 'string', 'max:60'],
            'severity' => ['nullable', 'string', 'max:20'],
            'outcome' => ['nullable', 'string', 'max:20'],
            'actor_type' => ['nullable', 'string', 'max:60'],
            'actor_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:120'],
            'subject_type' => ['nullable', 'string', 'max:191'],
            'subject_id' => ['nullable', 'integer'],
            'request_id' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $filters = array_map(
            static fn (mixed $value): string => (string) $value,
            array_filter($filters, static fn (mixed $value): bool => $value !== null),
        );

        return AdminAuditLogResource::collection(AdminListQuery::paginate($request, $auditQuery->build($filters)->reorder(), [], ['id', 'created_at']));
    }

    public function auditLog(AuditLog $auditLog): AdminAuditLogResource
    {
        return new AdminAuditLogResource($auditLog);
    }

    public function referrals(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['pending', 'review', 'posted', 'no_reward', 'void'])],
            'referrer_customer_id' => ['nullable', 'integer'],
        ]);

        $query = ReferralAttribution::query();
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['referrer_customer_id'] ?? null)) {
            $query->where('referrer_customer_id', (int) $filters['referrer_customer_id']);
        }

        return AdminReferralResource::collection(AdminListQuery::paginate($request, $query, ['code_snapshot'], ['id', 'status', 'created_at']));
    }

    public function referralCodes(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = ReferralCode::query();
        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        return AdminReferralCodeResource::collection(AdminListQuery::paginate($request, $query, ['code'], ['id', 'code', 'uses_count', 'created_at']));
    }
}
