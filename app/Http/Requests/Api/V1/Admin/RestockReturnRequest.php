<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

final class RestockReturnRequest extends AdminApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * Return request item id => quantity, the shape ReturnRequestService::restock expects.
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $quantities = [];
        foreach ((array) $this->validated('items') as $item) {
            $quantities[(int) $item['id']] = (int) $item['quantity'];
        }

        return $quantities;
    }
}
