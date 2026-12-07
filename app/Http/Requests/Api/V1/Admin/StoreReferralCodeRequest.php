<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\Referrals\SaveReferralCode;

final class StoreReferralCodeRequest extends AdminApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => SaveReferralCode::normaliseCode($this->input('code'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return app(SaveReferralCode::class)->rules();
    }
}
