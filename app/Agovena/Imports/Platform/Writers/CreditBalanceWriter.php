<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Credits\CustomerCreditLedger;
use App\Agovena\Imports\Platform\SkippedRecord;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Models\CustomerCreditAccount;
use App\Models\CustomerCreditEntry;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * A source balance becomes one credit ledger entry. Agovena keeps a balance in the store's base
 * currency only, so balances in other currencies are skipped and reported.
 */
final class CreditBalanceWriter implements RecordWriter
{
    public const REASON = 'Imported balance';

    public function __construct(private readonly CustomerCreditLedger $ledger) {}

    public function entity(): string
    {
        return 'credit_balance';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $currency = RecordValues::currency($record->data, 'currency', 'Balance currency');
        if ($currency !== $context->baseCurrency) {
            throw new SkippedRecord('credit_currency_skipped');
        }
        $amount = RecordValues::int($record->data, 'amount', 'Balance amount', 1);
        $customer = $context->references->customer($record->data['customer'] ?? null);
        $account = CustomerCreditAccount::query()->where('customer_id', $customer->id)->first();
        if ($account !== null && $account->currency !== $currency) {
            throw new InvalidArgumentException('The customer already has a balance in another currency.');
        }

        $entry = $this->ledger->credit($customer, $amount, self::REASON, meta: ['source' => $context->source]);

        return new WrittenRecord(CustomerCreditEntry::class, (int) $entry->id);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $entry = CustomerCreditEntry::query()->find($modelId);
        if ($entry === null) {
            return;
        }
        $account = CustomerCreditAccount::query()->where('customer_id', $entry->customer_id)->lockForUpdate()->first();
        $isLatest = ! CustomerCreditEntry::query()
            ->where('customer_id', $entry->customer_id)
            ->where('id', '>', $entry->id)
            ->exists();
        if (! $isLatest || $account === null || (int) $account->reserved_amount !== 0
            || (int) $account->balance_amount !== (int) $entry->balance_after) {
            throw new RuntimeException('The imported balance was used or changed after the import, so it cannot be rolled back safely.');
        }

        // Ledger entries refuse deletion through the model; this one is the last entry and its
        // balance is untouched, so removing it restores the account exactly.
        DB::table('customer_credit_entries')->where('id', $entry->id)->delete();
        $remaining = (int) $account->balance_amount - (int) $entry->amount;
        if ($remaining === 0 && ! CustomerCreditEntry::query()->where('customer_id', $entry->customer_id)->exists()) {
            $account->delete();
        } else {
            $account->update(['balance_amount' => $remaining]);
        }
    }
}
