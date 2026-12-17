<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Models\DiscountCode;
use DateTimeInterface;
use InvalidArgumentException;

final class DiscountCodeWriter implements RecordWriter
{
    public function entity(): string
    {
        return 'discount_code';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $code = strtoupper(RecordValues::string($data, 'code', 'Discount code'));
        if (preg_match('/\A[A-Z0-9][A-Z0-9_-]*\z/', $code) !== 1) {
            throw new InvalidArgumentException('Discount code may only contain letters, digits, dashes and underscores.');
        }
        if (DiscountCode::query()->where('code', $code)->exists()) {
            throw new ImportConflict('code', 'A discount code with this code already exists.');
        }
        $type = (string) ($data['type'] ?? '');
        if (! in_array($type, ['percent', 'fixed'], true)) {
            throw new InvalidArgumentException('Discount type is invalid.');
        }
        $value = RecordValues::int($data, 'value', 'Discount value', 0, $type === 'percent' ? 100 : null);

        $discount = DiscountCode::query()->create([
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'currency' => $type === 'fixed'
                ? (RecordValues::optionalString($data, 'currency', 3) !== null ? RecordValues::currency($data, 'currency', 'Discount currency') : $context->baseCurrency)
                : null,
            'starts_at' => RecordValues::date($data, 'starts_at', 'Discount start date'),
            'ends_at' => RecordValues::date($data, 'ends_at', 'Discount end date'),
            'max_uses' => RecordValues::optionalInt($data, 'max_uses', 'Discount usage limit'),
            'max_uses_per_customer' => RecordValues::optionalInt($data, 'max_uses_per_customer', 'Discount customer usage limit'),
            'min_subtotal_amount' => 0,
            'is_active' => RecordValues::bool($data, 'active', true),
        ]);

        return new WrittenRecord(DiscountCode::class, (int) $discount->id);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $discount = DiscountCode::query()->find($modelId);
        if ($discount === null) {
            return;
        }
        if (! RecordValues::unchangedSince($discount, $importedAt) || $discount->redemptions()->exists()) {
            RecordValues::refuse('Discount code '.$discount->code);
        }
        $discount->delete();
    }
}
