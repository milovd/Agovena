<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

/**
 * The fields of the Admin invoice editor: contact, billing snapshot, merchant
 * snapshot and due date. Amounts, lines and numbers are immutable.
 */
final class UpdateInvoiceRequest extends AdminApiRequest
{
    public const BILLING_FIELDS = ['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_name' => ['sometimes', 'required', 'string', 'max:255'],
            'customer_email' => ['sometimes', 'required', 'email', 'max:255'],
            'billing' => ['sometimes', 'array'],
            'billing.name' => ['nullable', 'string', 'max:255'],
            'billing.company' => ['nullable', 'string', 'max:255'],
            'billing.line1' => ['nullable', 'string', 'max:255'],
            'billing.line2' => ['nullable', 'string', 'max:255'],
            'billing.city' => ['nullable', 'string', 'max:255'],
            'billing.region' => ['nullable', 'string', 'max:255'],
            'billing.postal_code' => ['nullable', 'string', 'max:32'],
            'billing.country' => ['nullable', 'string', 'size:2'],
            'billing.phone' => ['nullable', 'string', 'max:64'],
            'merchant_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'merchant_address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'due_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * Submitted keys mapped to UpdateInvoice attributes, trimmed like the Admin editor.
     *
     * @return array<string, mixed>
     */
    public function invoiceAttributes(): array
    {
        $data = $this->validated();
        $attributes = [];
        foreach (['customer_name', 'customer_email', 'merchant_name', 'merchant_address'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = $this->nullableTrim($data[$key]);
            }
        }
        if (array_key_exists('due_at', $data)) {
            $attributes['due_at'] = filled($data['due_at']) ? $data['due_at'] : null;
        }
        $billing = $data['billing'] ?? null;
        if (is_array($billing)) {
            foreach (self::BILLING_FIELDS as $field) {
                if (array_key_exists($field, $billing)) {
                    $value = $this->nullableTrim($billing[$field]);
                    $attributes['billing_'.$field] = $field === 'country' && $value !== null ? strtoupper($value) : $value;
                }
            }
        }

        return $attributes;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
