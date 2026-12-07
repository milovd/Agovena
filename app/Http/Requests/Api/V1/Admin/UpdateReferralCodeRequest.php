<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\Referrals\SaveReferralCode;

/**
 * Partial update: only submitted keys change. The code and its customer are fixed.
 */
final class UpdateReferralCodeRequest extends AdminApiRequest
{
    public const SETTINGS = ['max_uses', 'expires_at', 'reward_percentage', 'window_days'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = array_map(
            static fn (array $rules): array => ['sometimes', ...$rules],
            app(SaveReferralCode::class)->settingsRules(),
        );
        $rules['is_active'] = ['sometimes', 'boolean'];

        return $rules;
    }
}
