<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Referrals\ReferralService;
use App\Agovena\Referrals\SaveReferralCode;
use App\Http\Requests\Api\V1\Admin\StoreReferralCodeRequest;
use App\Http\Requests\Api\V1\Admin\UpdateReferralCodeRequest;
use App\Http\Resources\Api\V1\Admin\AdminReferralCodeResource;
use App\Http\Resources\Api\V1\Admin\AdminReferralResource;
use App\Models\Customer;
use App\Models\ReferralAttribution;
use App\Models\ReferralCode;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Referral code management and the fraud review of attributions, as on the
 * Admin referrals screen.
 */
final class ReferralCodesController
{
    public function __construct(
        private readonly SaveReferralCode $codes,
        private readonly AuditLogger $audit,
    ) {}

    public function store(StoreReferralCodeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $code = $this->codes->create(
            Customer::query()->findOrFail((int) $data['customer_id']),
            (string) $data['code'],
            $this->nullableInt($data['max_uses'] ?? null),
            $this->nullableDate($data['expires_at'] ?? null),
            $this->nullableInt($data['reward_percentage'] ?? null),
            $this->nullableInt($data['window_days'] ?? null),
        );
        $this->audit->log('referral_code.created', $code, ['source' => 'api', 'code' => $code->code]);

        return (new AdminReferralCodeResource($code))->response()->setStatusCode(201);
    }

    public function update(UpdateReferralCodeRequest $request, ReferralCode $referralCode): AdminReferralCodeResource
    {
        $data = $request->validated();
        $before = $referralCode->only([...UpdateReferralCodeRequest::SETTINGS, 'is_active']);

        if (array_intersect(array_keys($data), UpdateReferralCodeRequest::SETTINGS) !== []) {
            $referralCode = $this->codes->update(
                $referralCode,
                array_key_exists('max_uses', $data) ? $this->nullableInt($data['max_uses']) : $referralCode->max_uses,
                array_key_exists('expires_at', $data) ? $this->nullableDate($data['expires_at']) : $referralCode->expires_at,
                array_key_exists('reward_percentage', $data) ? $this->nullableInt($data['reward_percentage']) : $referralCode->reward_percentage,
                array_key_exists('window_days', $data) ? $this->nullableInt($data['window_days']) : $referralCode->window_days,
            );
            $this->audit->logChange('referral_code.updated', $referralCode, $before, $referralCode->only([...UpdateReferralCodeRequest::SETTINGS, 'is_active']), ['source' => 'api']);
        }

        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== $referralCode->is_active) {
            $referralCode = $this->codes->setActive($referralCode, (bool) $data['is_active']);
            $this->audit->log($referralCode->is_active ? 'referral_code.activated' : 'referral_code.deactivated', $referralCode, ['source' => 'api']);
        }

        return new AdminReferralCodeResource($referralCode->refresh());
    }

    public function approve(ReferralAttribution $referral, ReferralService $referrals): AdminReferralResource
    {
        $this->assertInReview($referral);
        $referrals->approveReview($referral);
        $this->audit->log('referral.review_approved', $referral, ['source' => 'api']);

        return new AdminReferralResource($referral->refresh());
    }

    public function reject(ReferralAttribution $referral, ReferralService $referrals): AdminReferralResource
    {
        $this->assertInReview($referral);
        $referrals->rejectReview($referral);
        $this->audit->log('referral.review_rejected', $referral, ['source' => 'api']);

        return new AdminReferralResource($referral->refresh());
    }

    /** Admin only offers the review buttons for attributions held for review. */
    private function assertInReview(ReferralAttribution $referral): void
    {
        if ($referral->status !== 'review') {
            throw ValidationException::withMessages(['status' => [__('api.admin.referral_not_in_review')]]);
        }
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function nullableDate(mixed $value): ?Carbon
    {
        return is_string($value) && trim($value) !== '' ? Carbon::parse($value) : null;
    }
}
