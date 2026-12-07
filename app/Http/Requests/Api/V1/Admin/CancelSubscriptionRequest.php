<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class CancelSubscriptionRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'at_period_end' => ['sometimes', 'boolean'],
        ];
    }
}
