<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

/**
 * Carrier and tracking details. The tracking URL is checked again by
 * ShipmentService (http or https only, no credentials).
 */
final class ShipmentTrackingRequest extends AdminApiRequest
{
    public const FIELDS = ['carrier_name', 'tracking_number', 'tracking_url'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'carrier_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ];
    }

    public function value(string $field): ?string
    {
        $value = trim((string) $this->validated($field, ''));

        return $value === '' ? null : $value;
    }
}
