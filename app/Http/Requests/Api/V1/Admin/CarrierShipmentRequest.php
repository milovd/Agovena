<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class CarrierShipmentRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'carrier_id' => ['required', 'string', 'max:64'],
        ];
    }
}
