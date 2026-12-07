<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Agovena\PlanChanges\SavePlanChange;

final class PlanChangeRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return app(SavePlanChange::class)->rules();
    }
}
